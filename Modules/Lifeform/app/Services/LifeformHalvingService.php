<?php

namespace Modules\Lifeform\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Lifeform\Models\LifeformQueue;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Enums\LifeformQueueKind;
use OGame\Models\User;
use OGame\Services\DarkMatterTransactionService;
use OGame\Services\HalvingService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\UniverseRewardsService;

/**
 * Dark Matter acceleration of lifeform buildings and research, as for regular buildings and research: halve once
 * (half of the full construction time, capped), then complete; both priced on the full construction time with the
 * halving formula and the class discount (Collector buildings, Discoverer research).
 */
class LifeformHalvingService
{
    public function __construct(private HalvingService $halvingService, private DarkMatterTransactionService $transactionService)
    {
    }

    /**
     * The halving queue type of a lifeform queue kind (price caps and class discount).
     *
     * @param LifeformQueueKind $kind
     * @return string
     */
    public static function queueType(LifeformQueueKind $kind): string
    {
        return $kind === LifeformQueueKind::Research ? 'research' : 'building';
    }

    /**
     * Price of halving or completing a lifeform queue item (both cost the same).
     *
     * @param LifeformQueue $item
     * @param User|null $user The paying player (class discount), null for none
     * @return int
     */
    public function price(LifeformQueue $item, User|null $user): int
    {
        return $this->halvingService->calculateHalvingCost((int)$item->time_duration, self::queueType($item->kind), $user);
    }

    /**
     * Halve the lifeform queue item in progress (once).
     *
     * @param User $user
     * @param int $queueId
     * @param PlanetService $planet
     * @return array{cost: int, new_balance: int, remaining_time: int}
     * @throws Exception
     */
    public function halve(User $user, int $queueId, PlanetService $planet): array
    {
        /** @var array{cost: int, new_balance: int, remaining_time: int} $result */
        $result = DB::transaction(function () use ($user, $queueId, $planet) {
            [$lockedUser, $item] = $this->lock($user, $queueId, $planet);

            if ($item->dm_halved) {
                throw new Exception('Queue item has already been halved. Use Complete to finish instantly.');
            }

            $type = self::queueType($item->kind);
            $timeValues = $this->halvingService->calculateNewTimeValues((int)$item->time_end, (int)$item->time_duration, $type, $lockedUser);
            $cost = $timeValues['cost'];

            $this->charge($lockedUser, $cost, 'Halving', $item, $planet);

            // Universe Rewards "Speed Freak": a halving that finishes a research, after it ran at least a minute.
            if ($item->kind === LifeformQueueKind::Research && $timeValues['remaining_time'] === 0) {
                $this->trackSpeedFreak($lockedUser, $item);
            }

            // The next item of the queue starts when this one ends (LifeformQueueService::processFinished()).
            $item->time_end = $timeValues['new_time_end'];
            $item->dm_halved = 1;
            $item->save();

            return ['cost' => $cost, 'new_balance' => (int)$lockedUser->dark_matter, 'remaining_time' => $timeValues['remaining_time']];
        });

        return $result;
    }

    /**
     * Complete the lifeform queue item in progress at once (after it has been halved).
     *
     * @param User $user
     * @param int $queueId
     * @param PlanetService $planet
     * @return array{cost: int, new_balance: int}
     * @throws Exception
     */
    public function complete(User $user, int $queueId, PlanetService $planet): array
    {
        /** @var array{cost: int, new_balance: int} $result */
        $result = DB::transaction(function () use ($user, $queueId, $planet) {
            [$lockedUser, $item] = $this->lock($user, $queueId, $planet);

            if (!$item->dm_halved) {
                throw new Exception('Queue item has not been halved yet. Halve it before completing it.');
            }

            $cost = $this->price($item, $lockedUser);
            $this->charge($lockedUser, $cost, 'Completing', $item, $planet);

            if ($item->kind === LifeformQueueKind::Research) {
                $this->trackSpeedFreak($lockedUser, $item);
            }

            // Ends now: the queue processor grants the level and starts the next item.
            $now = (int)Date::now()->timestamp;
            $item->time_end = $now;
            if ((int)$item->time_start > $now) {
                $item->time_start = $now;
            }
            $item->dm_completed = 1;
            $item->save();

            return ['cost' => $cost, 'new_balance' => (int)$lockedUser->dark_matter];
        });

        return $result;
    }

    /**
     * Lock the player and the in-progress queue item of the planet.
     *
     * @param User $user
     * @param int $queueId
     * @param PlanetService $planet
     * @return array{0: User, 1: LifeformQueue}
     * @throws Exception
     */
    private function lock(User $user, int $queueId, PlanetService $planet): array
    {
        $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
        if ($lockedUser === null) {
            throw new Exception('User not found');
        }

        $item = LifeformQueue::where('id', $queueId)
            ->where('planet_id', $planet->getPlanetId())
            ->where('building', 1)
            ->where('processed', 0)
            ->where('canceled', 0)
            ->lockForUpdate()
            ->first();
        if ($item === null) {
            throw new Exception('Queue item not found or already completed');
        }
        if ((int)$item->time_end <= (int)Date::now()->timestamp) {
            throw new Exception('Queue item already completed');
        }

        return [$lockedUser, $item];
    }

    /**
     * Debit the Dark Matter and record the transaction.
     *
     * @param User $user
     * @param int $cost
     * @param string $action
     * @param LifeformQueue $item
     * @param PlanetService $planet
     * @return void
     * @throws Exception
     */
    private function charge(User $user, int $cost, string $action, LifeformQueue $item, PlanetService $planet): void
    {
        if ($user->dark_matter < $cost) {
            throw new Exception("Insufficient Dark Matter. Required: {$cost}, Available: {$user->dark_matter}");
        }

        $user->dark_matter -= $cost;
        $user->save();

        $title = ObjectService::getLifeformObjectById($item->object_id)->title;
        $this->transactionService->recordTransaction(
            $user,
            -$cost,
            DarkMatterTransactionType::HALVING->value,
            "{$action} lifeform " . ($item->kind === LifeformQueueKind::Research ? 'research' : 'building') . ": {$title} on planet {$planet->getPlanetName()} (ID: {$planet->getPlanetId()})",
            $user->dark_matter
        );
    }

    /**
     * Universe Rewards "Speed Freak": research finished with Dark Matter after it ran at least a minute.
     *
     * @param User $user
     * @param LifeformQueue $item
     * @return void
     */
    private function trackSpeedFreak(User $user, LifeformQueue $item): void
    {
        if ((int)Date::now()->timestamp - (int)$item->time_start >= UniverseRewardsService::SPEED_FREAK_MIN_SECONDS) {
            resolve(UniverseRewardsService::class)->track($user->id, 'speed_freak');
        }
    }
}
