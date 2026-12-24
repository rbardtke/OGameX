<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\BuildingQueue;
use OGame\Models\ResearchQueue;
use OGame\Models\UnitQueue;
use OGame\Models\User;

/**
 * Class HalvingService.
 *
 * Primary service for all Dark Matter halving operations.
 * Allows players to spend Dark Matter to reduce construction time by 50%.
 *
 * @package OGame\Services
 */
class HalvingService
{
    private const MIN_COST = 750;
    private const MAX_COST_BUILDING = 72000;
    private const MAX_COST_RESEARCH = 108000;
    private const MAX_COST_UNIT = 72000;
    private const COST_PER_30_MINUTES = 750;

    /**
     * HalvingService constructor.
     */
    public function __construct(
        private DarkMatterTransactionService $transactionService
    ) {
    }

    /**
     * Calculate a Dark Matter cost from a time span.
     *
     * Formula: 750 * ROUNDUP(time in hours * 2) DM, i.e. 750 DM per started half hour.
     * With min/max caps applied based on queue type.
     *
     * Halving and completing an already halved building or shipyard order are both priced on the item's full
     * construction time (time_duration).
     *
     * The player's class discount on acceleration is applied last (Collector buildings, Discoverer research, General
     * shipyard: -10%).
     *
     * @param int $remainingTimeSeconds Time in seconds (the item's full construction time)
     * @param string $queueType 'building', 'research', or 'unit'
     * @param User|null $user The paying player (null: no class discount)
     * @return int Cost in Dark Matter
     */
    public function calculateHalvingCost(int $remainingTimeSeconds, string $queueType, User|null $user = null): int
    {
        // 750 DM per started half hour: 750 * ROUNDUP(hours * 2), in whole seconds (no float rounding).
        $startedHalfHours = intdiv(max(0, $remainingTimeSeconds) + 1799, 1800);
        $cost = $startedHalfHours * self::COST_PER_30_MINUTES;

        // Apply minimum cost floor
        $cost = max(self::MIN_COST, $cost);

        // Apply maximum cost cap based on queue type
        $maxCost = match ($queueType) {
            'building' => self::MAX_COST_BUILDING,
            'research' => self::MAX_COST_RESEARCH,
            'unit' => self::MAX_COST_UNIT,
            default => self::MAX_COST_BUILDING,
        };

        $cost = min($cost, $maxCost);

        // Class discount on acceleration (after the caps).
        if ($user !== null) {
            $discount = app(CharacterClassService::class)->getSpeedupDiscount($user, $queueType === 'unit' ? 'shipyard' : $queueType);
            $cost = (int)round($cost * $discount);
        }

        return $cost;
    }

    /**
     * Get current timestamp as integer.
     */
    private function getCurrentTimestamp(): int
    {
        return (int)Date::now()->timestamp;
    }

    /**
     * Get maximum time reduction for a queue type.
     * @param string $queueType 'building', 'research', or 'unit'
     * @return int Maximum reduction in seconds
     */
    private function getMaxReduction(string $queueType): int
    {
        // Max reduction = (max_cost / 750) * 30 minutes * 60 seconds
        return match ($queueType) {
            'building' => 172800, // 48 hours
            'research' => 259200, // 72 hours
            'unit' => 172800,     // 48 hours
            default => 172800,
        };
    }

    /**
     * Calculate new time values after halving.
     *
     * Halving reduces the ORIGINAL construction time by 50%, but capped at max reduction.
     * Cost is calculated from the ORIGINAL (full) construction time (with caps).
     *
     * @param int $timeEnd Current time_end value
     * @param int $timeDuration Original construction time in seconds
     * @param string $queueType 'building', 'research', or 'unit'
     * @return array{remaining_time: int, new_time_end: int, cost: int}
     * @throws Exception If queue item already completed
     */
    public function calculateNewTimeValues(int $timeEnd, int $timeDuration, string $queueType, User|null $user = null): array
    {
        $currentTime = $this->getCurrentTimestamp();
        $remainingTime = $timeEnd - $currentTime;

        if ($remainingTime <= 0) {
            throw new Exception('Queue item already completed');
        }

        // Halving is priced on the full construction time
        $cost = $this->calculateHalvingCost($timeDuration, $queueType, $user);

        // Calculate time reduction: 50% of ORIGINAL construction time, capped at max reduction
        // Use intdiv for exact 50% (no rounding)
        $halfOriginal = intdiv($timeDuration, 2);
        $maxReduction = $this->getMaxReduction($queueType);
        $reduction = min($halfOriginal, $maxReduction, $remainingTime);

        // Calculate new remaining time
        $newRemainingTime = $remainingTime - $reduction;

        // Handle edge case: if new remaining time is <= 0, set to 0 (instant completion)
        if ($newRemainingTime < 0) {
            $newRemainingTime = 0;
        }

        $newTimeEnd = $currentTime + $newRemainingTime;

        return [
            'remaining_time' => $newRemainingTime,
            'new_time_end' => $newTimeEnd,
            'cost' => $cost,
        ];
    }

    /**
     * Halve a building queue item.
     *
     * @param User $user The user performing the halving
     * @param int $queueItemId The building queue item ID
     * @param PlanetService $planet The planet service
     * @return array{success: bool, new_time_end: int, cost: int, new_balance: int, remaining_time: int}
     * @throws Exception If insufficient Dark Matter or invalid queue item
     */
    public function halveBuilding(User $user, int $queueItemId, PlanetService $planet): array
    {
        /** @var array{success: bool, new_time_end: int, cost: int, new_balance: int, remaining_time: int} $result */
        $result = DB::transaction(function () use ($user, $queueItemId, $planet) {
            // Lock user row for Dark Matter balance
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
            if (!$lockedUser) {
                throw new Exception('User not found');
            }

            // Lock and retrieve queue item
            $queueItem = BuildingQueue::where('id', $queueItemId)
                ->where('planet_id', $planet->getPlanetId())
                ->where('processed', 0)
                ->where('canceled', 0)
                ->where('building', 1)
                ->lockForUpdate()
                ->first();

            if (!$queueItem) {
                throw new Exception('Queue item not found or already completed');
            }

            if ($queueItem->dm_halved) {
                throw new Exception('Queue item has already been halved. Use Complete to finish instantly.');
            }

            // Calculate new time values
            // Cost and reduction are based on the original (full) construction time
            $timeValues = $this->calculateNewTimeValues(
                (int)$queueItem->time_end,
                (int)$queueItem->time_duration,
                'building',
                $lockedUser
            );
            $cost = $timeValues['cost'];

            // Check balance
            if ($lockedUser->dark_matter < $cost) {
                throw new Exception("Insufficient Dark Matter. Required: {$cost}, Available: {$lockedUser->dark_matter}");
            }

            // Debit Dark Matter
            $lockedUser->dark_matter -= $cost;
            $lockedUser->save();

            // Record transaction
            $object = ObjectService::getObjectById($queueItem->object_id);
            $description = "Halving building: {$object->title} on planet {$planet->getPlanetName()} (ID: {$planet->getPlanetId()})";
            $this->transactionService->recordTransaction(
                $lockedUser,
                -$cost,
                DarkMatterTransactionType::HALVING->value,
                $description,
                $lockedUser->dark_matter
            );

            // Update queue item time_end
            $queueItem->time_end = $timeValues['new_time_end'];
            $queueItem->dm_halved = 1;
            $queueItem->save();

            return [
                'success' => true,
                'new_time_end' => $timeValues['new_time_end'],
                'cost' => $cost,
                'new_balance' => $lockedUser->dark_matter,
                'remaining_time' => $timeValues['remaining_time'],
            ];
        });

        return $result;
    }

    /**
     * Complete a building queue item instantly using Dark Matter.
     *
     * This is used when the building has already been halved once. Instead of halving
     * again, the queue is completed immediately.
     *
     * @param User $user The user performing the completion
     * @param int $queueItemId The building queue item ID
     * @param PlanetService $planet The planet service
     * @return array{success: bool, cost: int, new_balance: int}
     * @throws Exception If insufficient Dark Matter or invalid queue item
     */
    public function completeBuilding(User $user, int $queueItemId, PlanetService $planet): array
    {
        /** @var array{success: bool, cost: int, new_balance: int} $result */
        $result = DB::transaction(function () use ($user, $queueItemId, $planet) {
            // Lock user row for Dark Matter balance
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
            if (!$lockedUser) {
                throw new Exception('User not found');
            }

            // Lock and retrieve queue item
            $queueItem = BuildingQueue::where('id', $queueItemId)
                ->where('planet_id', $planet->getPlanetId())
                ->where('processed', 0)
                ->where('canceled', 0)
                ->where('building', 1)
                ->lockForUpdate()
                ->first();

            if (!$queueItem) {
                throw new Exception('Queue item not found or already completed');
            }

            if (!$queueItem->dm_halved) {
                throw new Exception('Queue item has not been halved yet. Halve it before completing it.');
            }

            // Calculate cost based on remaining time
            $currentTime = $this->getCurrentTimestamp();
            $remainingTime = (int)$queueItem->time_end - $currentTime;

            if ($remainingTime <= 0) {
                throw new Exception('Queue item already completed');
            }

            // Completing costs the same as halving: priced on the full construction time.
            $cost = $this->calculateHalvingCost((int)$queueItem->time_duration, 'building', $lockedUser);

            // Check balance
            if ($lockedUser->dark_matter < $cost) {
                throw new Exception("Insufficient Dark Matter. Required: {$cost}, Available: {$lockedUser->dark_matter}");
            }

            // Debit Dark Matter
            $lockedUser->dark_matter -= $cost;
            $lockedUser->save();

            // Record transaction
            $object = ObjectService::getObjectById($queueItem->object_id);
            $description = "Completing building: {$object->title} on planet {$planet->getPlanetName()} (ID: {$planet->getPlanetId()})";
            $this->transactionService->recordTransaction(
                $lockedUser,
                -$cost,
                DarkMatterTransactionType::HALVING->value,
                $description,
                $lockedUser->dark_matter
            );

            $originalTimeEnd = (int)$queueItem->time_end;

            // Set time_end to now so the building queue processor grants the level immediately.
            $queueItem->time_end = $currentTime;
            if ((int)$queueItem->time_start > $currentTime) {
                $queueItem->time_start = $currentTime;
            }
            $queueItem->dm_completed = 1;
            $queueItem->save();

            $this->updateFutureBuildingQueueItems($planet->getPlanetId(), $originalTimeEnd, $currentTime);

            return [
                'success' => true,
                'cost' => $cost,
                'new_balance' => $lockedUser->dark_matter,
            ];
        });

        return $result;
    }

    /**
     * Halve a research queue item.
     *
     * @param User $user The user performing the halving
     * @param int $queueItemId The research queue item ID
     * @param PlayerService $player The player service
     * @return array{success: bool, new_time_end: int, cost: int, new_balance: int, remaining_time: int}
     * @throws Exception If insufficient Dark Matter or invalid queue item
     */
    public function halveResearch(User $user, int $queueItemId, PlayerService $player): array
    {
        /** @var array{success: bool, new_time_end: int, cost: int, new_balance: int, remaining_time: int} $result */
        $result = DB::transaction(function () use ($user, $queueItemId, $player) {
            // Lock user row for Dark Matter balance
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
            if (!$lockedUser) {
                throw new Exception('User not found');
            }

            // Lock and retrieve queue item
            $queueItem = ResearchQueue::query()
                ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
                ->where('research_queues.id', $queueItemId)
                ->where('planets.user_id', $lockedUser->id)
                ->where('research_queues.processed', 0)
                ->where('research_queues.canceled', 0)
                ->where('research_queues.building', 1)
                ->select('research_queues.*')
                ->lockForUpdate()
                ->first();

            if (!$queueItem) {
                throw new Exception('Queue item not found or already completed');
            }

            if ($queueItem->dm_halved) {
                throw new Exception('Queue item has already been halved. Use Complete to finish instantly.');
            }

            // Calculate new time values
            // Cost and reduction are based on the original (full) construction time
            $timeValues = $this->calculateNewTimeValues(
                (int)$queueItem->time_end,
                (int)$queueItem->time_duration,
                'research',
                $lockedUser
            );
            $cost = $timeValues['cost'];

            // Check balance
            if ($lockedUser->dark_matter < $cost) {
                throw new Exception("Insufficient Dark Matter. Required: {$cost}, Available: {$lockedUser->dark_matter}");
            }

            // Debit Dark Matter
            $lockedUser->dark_matter -= $cost;
            $lockedUser->save();

            // Record transaction
            $object = ObjectService::getResearchObjectById($queueItem->object_id);
            $planet = $player->planets->getById((int)$queueItem->planet_id);
            $description = "Halving research: {$object->title} on planet {$planet->getPlanetName()} (ID: {$queueItem->planet_id})";
            $this->transactionService->recordTransaction(
                $lockedUser,
                -$cost,
                DarkMatterTransactionType::HALVING->value,
                $description,
                $lockedUser->dark_matter
            );

            // Universe Rewards "Speed Freak": a halving that finishes the research, after it ran at least a minute.
            if ($timeValues['remaining_time'] === 0 && $this->getCurrentTimestamp() - (int)$queueItem->time_start >= UniverseRewardsService::SPEED_FREAK_MIN_SECONDS) {
                resolve(UniverseRewardsService::class)->track($lockedUser->id, 'speed_freak');
            }

            // Update queue item time_end; a research is halved once, then completed
            $queueItemModel = ResearchQueue::find($queueItemId);
            if ($queueItemModel) {
                $queueItemModel->time_end = $timeValues['new_time_end'];
                $queueItemModel->dm_halved = 1;
                $queueItemModel->save();
            }

            return [
                'success' => true,
                'new_time_end' => $timeValues['new_time_end'],
                'cost' => $cost,
                'new_balance' => $lockedUser->dark_matter,
                'remaining_time' => $timeValues['remaining_time'],
            ];
        });

        return $result;
    }

    /**
     * Complete a research queue item instantly using Dark Matter, after it has been halved once. Costs the same as
     * the halving (full research time, class discount).
     *
     * @param User $user The user performing the completion
     * @param int $queueItemId The research queue item ID
     * @param PlayerService $player The player service
     * @return array{success: bool, cost: int, new_balance: int}
     * @throws Exception If insufficient Dark Matter or invalid queue item
     */
    public function completeResearch(User $user, int $queueItemId, PlayerService $player): array
    {
        /** @var array{success: bool, cost: int, new_balance: int} $result */
        $result = DB::transaction(function () use ($user, $queueItemId, $player) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
            if (!$lockedUser) {
                throw new Exception('User not found');
            }

            $queueItem = ResearchQueue::query()
                ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
                ->where('research_queues.id', $queueItemId)
                ->where('planets.user_id', $lockedUser->id)
                ->where('research_queues.processed', 0)
                ->where('research_queues.canceled', 0)
                ->where('research_queues.building', 1)
                ->select('research_queues.*')
                ->lockForUpdate()
                ->first();

            if (!$queueItem) {
                throw new Exception('Queue item not found or already completed');
            }

            if (!$queueItem->dm_halved) {
                throw new Exception('Queue item has not been halved yet. Halve it before completing it.');
            }

            $currentTime = $this->getCurrentTimestamp();
            if ((int)$queueItem->time_end - $currentTime <= 0) {
                throw new Exception('Queue item already completed');
            }

            // Completing costs the same as halving: priced on the full research time.
            $cost = $this->calculateHalvingCost((int)$queueItem->time_duration, 'research', $lockedUser);

            if ($lockedUser->dark_matter < $cost) {
                throw new Exception("Insufficient Dark Matter. Required: {$cost}, Available: {$lockedUser->dark_matter}");
            }

            $lockedUser->dark_matter -= $cost;
            $lockedUser->save();

            $object = ObjectService::getResearchObjectById($queueItem->object_id);
            $planet = $player->planets->getById((int)$queueItem->planet_id);
            $description = "Completing research: {$object->title} on planet {$planet->getPlanetName()} (ID: {$queueItem->planet_id})";
            $this->transactionService->recordTransaction(
                $lockedUser,
                -$cost,
                DarkMatterTransactionType::HALVING->value,
                $description,
                $lockedUser->dark_matter
            );

            // Universe Rewards "Speed Freak": research finished with Dark Matter after it ran at least a minute.
            if ($currentTime - (int)$queueItem->time_start >= UniverseRewardsService::SPEED_FREAK_MIN_SECONDS) {
                resolve(UniverseRewardsService::class)->track($lockedUser->id, 'speed_freak');
            }

            // Set time_end to now so the research queue processor grants the level immediately.
            $queueItemModel = ResearchQueue::find($queueItemId);
            if ($queueItemModel) {
                $queueItemModel->time_end = $currentTime;
                if ((int)$queueItemModel->time_start > $currentTime) {
                    $queueItemModel->time_start = $currentTime;
                }
                $queueItemModel->dm_completed = 1;
                $queueItemModel->save();
            }

            return [
                'success' => true,
                'cost' => $cost,
                'new_balance' => $lockedUser->dark_matter,
            ];
        });

        return $result;
    }

    /**
     * Halve a unit queue item.
     *
     * Halving removes 50% of the original construction time from the remaining time
     * (capped at remaining time) and instantly awards the units that correspond to
     * that removed time. Can only be used once per queue item — after halving the
     * "Finish" button is shown instead.
     *
     * Example: 100 units × 3s = 300s total. If 200s remain when halving:
     * - timeReduction = min(150, 200) = 150s removed
     * - unitsToAward  = floor(150 / 3) = 50 awarded instantly
     * - 50s remaining at the same 3s/unit rate
     *
     * Both time_start and time_end are shifted back by timeReduction so that
     * time_per_unit = (time_end - time_start) / object_amount stays constant and
     * normal queue processing continues without double-counting.
     *
     * @param User $user The user performing the halving
     * @param int $queueItemId The unit queue item ID
     * @param PlanetService $planet The planet service
     * @return array{success: bool, new_time_end: int, cost: int, new_balance: int, remaining_time: int}
     * @throws Exception If insufficient Dark Matter, already halved, or invalid queue item
     */
    public function halveUnit(User $user, int $queueItemId, PlanetService $planet): array
    {
        /** @var array{success: bool, new_time_end: int, cost: int, new_balance: int, remaining_time: int} $result */
        $result = DB::transaction(function () use ($user, $queueItemId, $planet) {
            // Lock and reload the planet: finished units are added to what it has now
            resolve(PlanetLockService::class)->lock($planet);

            // Lock user row for Dark Matter balance
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
            if (!$lockedUser) {
                throw new Exception('User not found');
            }

            // Lock and retrieve queue item
            $queueItem = UnitQueue::where('id', $queueItemId)
                ->where('planet_id', $planet->getPlanetId())
                ->where('processed', 0)
                ->lockForUpdate()
                ->first();

            if (!$queueItem) {
                throw new Exception('Queue item not found or already completed');
            }

            if ($queueItem->dm_halved) {
                throw new Exception('Queue item has already been halved. Use Complete to finish instantly.');
            }

            $currentTime = $this->getCurrentTimestamp();
            $remainingTime = (int)$queueItem->time_end - $currentTime;

            if ($remainingTime <= 0) {
                throw new Exception('Queue item already completed');
            }

            // Only the order being built: shortening one that waits would let the orders behind it start early.
            if ((int)$queueItem->time_start > $currentTime) {
                throw new Exception('Queue item has not started yet');
            }

            // Halving is priced on the order's full construction time
            $cost = $this->calculateHalvingCost((int)$queueItem->time_duration, 'unit', $lockedUser);

            // Check balance
            if ($lockedUser->dark_matter < $cost) {
                throw new Exception("Insufficient Dark Matter. Required: {$cost}, Available: {$lockedUser->dark_matter}");
            }

            // Debit Dark Matter
            $lockedUser->dark_matter -= $cost;
            $lockedUser->save();

            // Record transaction
            $object = ObjectService::getUnitObjectById($queueItem->object_id);
            $description = "Halving unit: {$object->title} on planet {$planet->getPlanetName()} (ID: {$planet->getPlanetId()})";
            $this->transactionService->recordTransaction(
                $lockedUser,
                -$cost,
                DarkMatterTransactionType::HALVING->value,
                $description,
                $lockedUser->dark_matter
            );

            // Time reduction: 50% of original duration, capped at remaining time
            $queueItem->dm_halved = 1;
            $newTimeEnd = $this->shortenUnitItem($queueItem, intdiv((int)$queueItem->time_duration, 2), $planet, $object->machine_name, $currentTime);
            $newRemainingTime = max(0, $newTimeEnd - $currentTime);

            return [
                'success' => true,
                'new_time_end' => $newTimeEnd,
                'cost' => $cost,
                'new_balance' => $lockedUser->dark_matter,
                'remaining_time' => $newRemainingTime,
            ];
        });

        return $result;
    }

    /**
     * Complete a unit queue item instantly using Dark Matter.
     *
     * This is used when the order has already been halved once. Instead of halving
     * again, the queue is completed immediately.
     *
     * @param User $user The user performing the completion
     * @param int $queueItemId The unit queue item ID
     * @param PlanetService $planet The planet service
     * @return array{success: bool, cost: int, new_balance: int}
     * @throws Exception If insufficient Dark Matter or invalid queue item
     */
    public function completeUnit(User $user, int $queueItemId, PlanetService $planet): array
    {
        /** @var array{success: bool, cost: int, new_balance: int} $result */
        $result = DB::transaction(function () use ($user, $queueItemId, $planet) {
            // Lock and reload the planet: finished units are added to what it has now
            resolve(PlanetLockService::class)->lock($planet);

            // Lock user row for Dark Matter balance
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
            if (!$lockedUser) {
                throw new Exception('User not found');
            }

            // Lock and retrieve queue item
            $queueItem = UnitQueue::where('id', $queueItemId)
                ->where('planet_id', $planet->getPlanetId())
                ->where('processed', 0)
                ->lockForUpdate()
                ->first();

            if (!$queueItem) {
                throw new Exception('Queue item not found or already completed');
            }

            // Calculate cost based on remaining time
            $currentTime = $this->getCurrentTimestamp();
            $remainingTime = (int)$queueItem->time_end - $currentTime;

            if ($remainingTime <= 0) {
                throw new Exception('Queue item already completed');
            }

            // Only the order being built: shortening one that waits would let the orders behind it start early.
            if ((int)$queueItem->time_start > $currentTime) {
                throw new Exception('Queue item has not started yet');
            }

            if (!$queueItem->dm_halved) {
                throw new Exception('Queue item has not been halved yet. Halve it before completing it.');
            }

            // Completing costs the same as halving: priced on the full construction time.
            $cost = $this->calculateHalvingCost((int)$queueItem->time_duration, 'unit', $lockedUser);

            // Check balance
            if ($lockedUser->dark_matter < $cost) {
                throw new Exception("Insufficient Dark Matter. Required: {$cost}, Available: {$lockedUser->dark_matter}");
            }

            // Debit Dark Matter
            $lockedUser->dark_matter -= $cost;
            $lockedUser->save();

            // Record transaction
            $object = ObjectService::getUnitObjectById($queueItem->object_id);
            $description = "Completing unit: {$object->title} on planet {$planet->getPlanetName()} (ID: {$planet->getPlanetId()})";
            $this->transactionService->recordTransaction(
                $lockedUser,
                -$cost,
                DarkMatterTransactionType::HALVING->value,
                $description,
                $lockedUser->dark_matter
            );

            // Capture original time_end before overwriting so the update knows which
            // subsequent items were chained to this one.
            $originalTimeEnd = (int)$queueItem->time_end;

            // Universe Rewards "Speed Freak": finished early after running at least a minute.
            if ($currentTime - (int)$queueItem->time_start >= UniverseRewardsService::SPEED_FREAK_MIN_SECONDS) {
                resolve(UniverseRewardsService::class)->track($lockedUser->id, 'speed_freak');
            }

            // Set time_end to now so updateUnitQueue will award all remaining units.
            $queueItem->time_end = $currentTime;
            $queueItem->dm_completed = 1;
            $queueItem->save();

            // Update any other queued items for this planet to advance their time_start and time_end
            // equally as well to prevent gaps in the queue.
            $this->updateFutureQueueItems($planet->getPlanetId(), $originalTimeEnd, $currentTime, (int)$queueItem->shipyard);

            return [
                'success' => true,
                'cost' => $cost,
                'new_balance' => $lockedUser->dark_matter,
            ];
        });

        return $result;
    }

    /**
     * Get halving cost for a building or unit queue item.
     *
     * @param int $queueItemId The queue item ID
     * @param string $queueType 'building' or 'unit'
     * @param PlanetService $context Planet service for context
     * @return int Cost in Dark Matter
     * @throws Exception If queue item not found
     */
    public function getHalvingCostForBuildingOrUnit(int $queueItemId, string $queueType, PlanetService $context): int
    {
        $queueItem = match ($queueType) {
            'building' => BuildingQueue::where('id', $queueItemId)
                ->where('planet_id', $context->getPlanetId())
                ->where('processed', 0)
                ->where('canceled', 0)
                ->where('building', 1)
                ->first(),
            'unit' => UnitQueue::where('id', $queueItemId)
                ->where('planet_id', $context->getPlanetId())
                ->where('processed', 0)
                ->first(),
            default => throw new Exception('Invalid queue type. Must be building or unit'),
        };

        if (!$queueItem) {
            throw new Exception('Queue item not found or already completed');
        }

        // Calculate remaining time
        $currentTime = (int)Date::now()->timestamp;
        $remainingTime = (int)$queueItem->time_end - $currentTime;

        if ($remainingTime <= 0) {
            throw new Exception('Queue item already completed');
        }

        return $this->calculateHalvingCost((int)$queueItem->time_duration, $queueType, $context->getPlayer()?->getUser());
    }

    /**
     * Get halving cost for a research queue item.
     *
     * @param int $queueItemId The queue item ID
     * @param PlayerService $player Player service for context
     * @return int Cost in Dark Matter
     * @throws Exception If queue item not found
     */
    public function getHalvingCostForResearch(int $queueItemId, PlayerService $player): int
    {
        $queueItem = ResearchQueue::query()
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->where('research_queues.id', $queueItemId)
            ->where('planets.user_id', $player->getId())
            ->where('research_queues.processed', 0)
            ->where('research_queues.canceled', 0)
            ->where('research_queues.building', 1)
            ->select('research_queues.*')
            ->first();

        if (!$queueItem) {
            throw new Exception('Queue item not found or already completed');
        }

        // Calculate remaining time
        $currentTime = (int)Date::now()->timestamp;
        $remainingTime = (int)$queueItem->time_end - $currentTime;

        if ($remainingTime <= 0) {
            throw new Exception('Queue item already completed');
        }

        return $this->calculateHalvingCost((int)$queueItem->time_duration, 'research', $player->getUser());
    }

    /**
     * The halving price of a queue item for display (full construction time), without an ownership check: the build
     * queue views show it for the item they render. 0 when the item does not exist.
     *
     * @param string $queueType 'building', 'research' or 'unit'
     * @param int $queueItemId
     * @param User|null $user The paying player (class discount), null for none
     * @return int
     */
    public function halvingCostForQueueItem(string $queueType, int $queueItemId, User|null $user = null): int
    {
        $timeDuration = match ($queueType) {
            'building' => BuildingQueue::whereKey($queueItemId)->value('time_duration'),
            'research' => ResearchQueue::whereKey($queueItemId)->value('time_duration'),
            'unit' => UnitQueue::whereKey($queueItemId)->value('time_duration'),
            default => null,
        };

        return $timeDuration === null ? 0 : $this->calculateHalvingCost((int)$timeDuration, $queueType, $user);
    }

    /**
     * Shorten a unit queue item by up to $reduction seconds (capped at its remaining time): the units built in the
     * removed time are added to the planet at once, the item and the items queued after it move forward. Saves the
     * item; call inside a transaction with the item locked.
     *
     * @return int The item's new time_end.
     */
    public function shortenUnitItem(UnitQueue $queueItem, int $reduction, PlanetService $planet, string $machineName, int $currentTime): int
    {
        $remainingTime = (int)$queueItem->time_end - $currentTime;

        // Calculate time_per_unit from original order values
        $timePerUnit = (int)$queueItem->time_duration / (int)$queueItem->object_amount;
        $timeReduction = max(0, min($reduction, $remainingTime));

        // Units to award instantly: units that correspond to the removed time
        $unitsToAward = (int)floor($timeReduction / $timePerUnit);

        // Award units instantly to the planet
        if ($unitsToAward > 0) {
            $planet->addUnit($machineName, $unitsToAward);
        }

        // Capture original time_end to know which subsequent items are chained to this one
        // and need to be updated as well.
        $originalTimeEnd = (int)$queueItem->time_end;

        // Shift time_start and time_end back equally to preserve time_per_unit rate.
        // Reset time_progress to now so the processing loop does not double-count.
        $queueItem->time_start = (int)$queueItem->time_start - $timeReduction;
        $queueItem->time_end = $originalTimeEnd - $timeReduction;
        $queueItem->object_amount_progress = (int)$queueItem->object_amount_progress + $unitsToAward;
        $queueItem->time_progress = $currentTime;

        $newTimeEnd = (int)$queueItem->time_end;

        // If fully awarded, mark as processed
        if ($queueItem->object_amount_progress >= (int)$queueItem->object_amount) {
            $queueItem->processed = 1;
            $queueItem->time_end = $currentTime;
            $newTimeEnd = $currentTime;
        }

        $queueItem->save();

        // Update any other queued items for this planet to advance their time_start and time_end
        // equally as well to prevent gaps in the queue.
        $this->updateFutureQueueItems($planet->getPlanetId(), $originalTimeEnd, $newTimeEnd, (int)$queueItem->shipyard);

        return $newTimeEnd;
    }

    /**
     * Update future queued items for this planet to advance their time_start and time_end
     * equally based on a issued halving/completing time reduction.
     *
     * @param int $planetId    Planet whose unit queue should be updated
     * @param int $oldTimeEnd  Original time_end of the modified item (before the change)
     * @param int $newTimeEnd  New time_end of the modified item (after the change)
     * @param int $shipyard    The shipyard queue the item is in (each shipyard chains its own orders)
     * @return void
     */
    private function updateFutureQueueItems(int $planetId, int $oldTimeEnd, int $newTimeEnd, int $shipyard = 1): void
    {
        if ($newTimeEnd >= $oldTimeEnd) {
            // Sanity check: time did not decrease, no update necessary.
            return;
        }

        $timeReduction = $oldTimeEnd - $newTimeEnd;

        UnitQueue::where('planet_id', $planetId)
            ->where('shipyard', $shipyard)
            ->where('processed', 0)
            ->where('time_start', '>=', $oldTimeEnd)
            ->update([
                'time_start' => DB::raw("time_start - {$timeReduction}"),
                'time_end'   => DB::raw("time_end - {$timeReduction}"),
            ]);
    }

    /**
     * Update future building queue items for this planet to advance their time_start and time_end
     * equally based on a issued halving/completing time reduction.
     *
     * @param int $planetId    Planet whose building queue should be updated
     * @param int $oldTimeEnd  Original time_end of the modified item (before the change)
     * @param int $newTimeEnd  New time_end of the modified item (after the change)
     * @return void
     */
    public function updateFutureBuildingQueueItems(int $planetId, int $oldTimeEnd, int $newTimeEnd): void
    {
        if ($newTimeEnd >= $oldTimeEnd) {
            return;
        }

        $timeReduction = $oldTimeEnd - $newTimeEnd;

        BuildingQueue::where('planet_id', $planetId)
            ->where('processed', 0)
            ->where('canceled', 0)
            ->where('time_start', '>=', $oldTimeEnd)
            ->update([
                'time_start' => DB::raw("time_start - {$timeReduction}"),
                'time_end'   => DB::raw("time_end - {$timeReduction}"),
            ]);
    }
}
