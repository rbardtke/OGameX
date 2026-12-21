<?php

namespace Modules\Orion\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\DarkMatterService;
use OGame\Services\SettingsService;

/**
 * Class LithiumService.
 *
 * Primary service for the account-wide Lithium stock of Orion.
 *
 * Lithium lives on the user (users.lithium), like Dark Matter. It is not part of the planet
 * Resources, because those feed cargo, loot and transport sums, and Lithium cannot be traded or
 * stolen (live). Every balance change locks the user row in a transaction.
 *
 * - credit() respects the storage cap: use it for Lithium made by conversion.
 * - creditIgnoringCap() may push the stock above the cap: use it for rewards and purchases (live:
 *   rewards can exceed the storage).
 * - debit() is for scans and claim costs (slice B).
 *
 * Lock order: callers that already hold planet row locks may call these methods (planet first,
 * then user), which is the order the planet resource update uses as well.
 *
 * @package OGame\Services
 */
class LithiumService
{
    /**
     * LithiumService constructor.
     *
     * @param SettingsService $settingsService
     * @param DarkMatterService $darkMatterService
     */
    public function __construct(private SettingsService $settingsService, private DarkMatterService $darkMatterService)
    {
    }

    /**
     * Lithium per hour of one Interstellar Anomaly Scanner at 100% workload:
     * floor(15.36 × level × 1.1^level × economy speed). Live, exact.
     *
     * @param int $level
     * @return int
     */
    public function getLithiumPerHourAtLevel(int $level): int
    {
        if ($level <= 0) {
            return 0;
        }

        return (int)floor(OrionConstants::LITHIUM_PER_HOUR_FACTOR * $level * (OrionConstants::LITHIUM_PER_HOUR_BASE ** $level) * $this->settingsService->economySpeed());
    }

    /**
     * Lithium per hour of all scanners of a user at 100% workload, whatever their conversion settings.
     * Each scanner is floored on its own, then summed.
     *
     * @param int $userId
     * @return int
     */
    public function getLithiumPerHourOfAllScanners(int $userId): int
    {
        $total = 0;
        foreach ($this->getScannerLevels($userId) as $level) {
            $total += $this->getLithiumPerHourAtLevel($level);
        }

        return $total;
    }

    /**
     * Lithium storage capacity: 168 × Lithium per hour of all scanners at 100% workload. Live.
     *
     * @param int $userId
     * @return int
     */
    public function getStorageCapacity(int $userId): int
    {
        return OrionConstants::LITHIUM_STORAGE_HOURS * $this->getLithiumPerHourOfAllScanners($userId);
    }

    /**
     * Get the current Lithium balance of a user.
     *
     * @param User $user
     * @return int
     */
    public function getBalance(User $user): int
    {
        return (int)$user->lithium;
    }

    /**
     * Check if a user can afford an amount of Lithium.
     *
     * @param User $user
     * @param int $amount
     * @return bool
     */
    public function canAfford(User $user, int $amount): bool
    {
        return $this->getBalance($user) >= $amount;
    }

    /**
     * Credit Lithium up to the storage cap. Returns the amount actually credited, which is less than
     * asked when the storage fills up (and 0 when it is already full).
     *
     * @param User $user
     * @param int $amount
     * @param int|null $capacity Storage capacity when the caller already has it (saves a query).
     * @return int
     * @throws Exception
     */
    public function credit(User $user, int $amount, int|null $capacity = null): int
    {
        if ($amount < 0) {
            throw new Exception('Cannot credit negative amount');
        }

        $capacity ??= $this->getStorageCapacity($user->id);

        /** @var int $credited */
        $credited = DB::transaction(function () use ($user, $amount, $capacity) {
            $lockedUser = $this->lockUser($user);

            $room = max(0, $capacity - (int)$lockedUser->lithium);
            $credited = min($amount, $room);
            if ($credited > 0) {
                $lockedUser->lithium += $credited;
                $lockedUser->save();
            }

            $this->syncBalance($user, (int)$lockedUser->lithium);

            return $credited;
        });

        return $credited;
    }

    /**
     * Credit Lithium without looking at the storage cap (rewards and purchases may exceed it, live).
     *
     * @param User $user
     * @param int $amount
     * @return void
     * @throws Exception
     */
    public function creditIgnoringCap(User $user, int $amount): void
    {
        if ($amount < 0) {
            throw new Exception('Cannot credit negative amount');
        }

        DB::transaction(function () use ($user, $amount) {
            $lockedUser = $this->lockUser($user);

            $lockedUser->lithium += $amount;
            $lockedUser->save();

            $this->syncBalance($user, (int)$lockedUser->lithium);
        });
    }

    /**
     * Debit Lithium from a user.
     *
     * @param User $user
     * @param int $amount
     * @return void
     * @throws Exception When the balance is too low.
     */
    public function debit(User $user, int $amount): void
    {
        if ($amount < 0) {
            throw new Exception('Cannot debit negative amount');
        }

        DB::transaction(function () use ($user, $amount) {
            $lockedUser = $this->lockUser($user);

            if ((int)$lockedUser->lithium < $amount) {
                throw new Exception("Insufficient Lithium. Required: {$amount}, Available: {$lockedUser->lithium}");
            }

            $lockedUser->lithium -= $amount;
            $lockedUser->save();

            $this->syncBalance($user, (int)$lockedUser->lithium);
        });
    }

    /**
     * Buy Lithium with Dark Matter at the universe's rate (orion_lithium_per_dark_matter, about 546 per
     * Dark Matter, players). Bought Lithium may exceed the storage cap (assumed, like rewards). The
     * Dark Matter debit and the Lithium credit happen in one transaction.
     *
     * @param User $user
     * @param int $darkMatter Dark Matter to spend.
     * @return int Lithium bought.
     * @throws Exception When Orion is off, the amount is not positive or the Dark Matter is short.
     */
    public function buyWithDarkMatter(User $user, int $darkMatter): int
    {
        if (!$this->settingsService->orionEnabled()) {
            throw new Exception('Orion is not enabled in this universe.');
        }

        if ($darkMatter <= 0) {
            throw new Exception('Amount of Dark Matter must be positive.');
        }

        $lithium = $darkMatter * $this->settingsService->orionLithiumPerDarkMatter();

        DB::transaction(function () use ($user, $darkMatter, $lithium) {
            $this->darkMatterService->debit(
                $user,
                $darkMatter,
                DarkMatterTransactionType::LITHIUM_PURCHASE->value,
                "Bought {$lithium} Lithium"
            );

            $this->creditIgnoringCap($user, $lithium);
        });

        // The debit used its own user model: refresh the caller's Dark Matter without marking it dirty.
        $user->dark_matter = (int)User::where('id', $user->id)->value('dark_matter');
        $user->syncOriginalAttribute('dark_matter');

        return $lithium;
    }

    /**
     * Interstellar Anomaly Scanner levels of all planets of a user.
     *
     * @param int $userId
     * @return array<int>
     */
    public function getScannerLevels(int $userId): array
    {
        $levels = [];
        foreach (Planet::where('user_id', $userId)->where('destroyed', 0)->pluck(OrionConstants::IAS_MACHINE_NAME) as $level) {
            $levels[] = (int)$level;
        }

        return $levels;
    }

    /**
     * Lock the user row for update and return the fresh model.
     *
     * @param User $user
     * @return User
     * @throws Exception
     */
    private function lockUser(User $user): User
    {
        $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
        if ($lockedUser === null) {
            throw new Exception('User not found.');
        }

        return $lockedUser;
    }

    /**
     * Copy the new balance to the caller's user model without marking it dirty, so a later save of
     * that model does not write a stale value back.
     *
     * @param User $user
     * @param int $balance
     * @return void
     */
    private function syncBalance(User $user, int $balance): void
    {
        $user->lithium = $balance;
        $user->syncOriginalAttribute('lithium');
    }
}
