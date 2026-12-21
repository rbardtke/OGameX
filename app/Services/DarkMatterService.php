<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\User;

/**
 * Class DarkMatterService.
 *
 * Primary service for all Dark Matter operations.
 *
 * @package OGame\Services
 */
class DarkMatterService
{
    /**
     * DarkMatterService constructor.
     *
     * @param DarkMatterTransactionService $transactionService
     * @param SettingsService $settingsService
     */
    public function __construct(
        private DarkMatterTransactionService $transactionService,
        private SettingsService $settingsService
    ) {
    }

    /**
     * Credit Dark Matter to a user.
     *
     * @param User $user
     * @param int $amount
     * @param string $type Transaction type from DarkMatterTransactionType enum
     * @param string $description
     * @return void
     * @throws Exception
     */
    public function credit(User $user, int $amount, string $type, string $description): void
    {
        if ($amount < 0) {
            throw new Exception('Cannot credit negative amount');
        }

        DB::transaction(function () use ($user, $amount, $type, $description) {
            // Lock the user row for update
            $user = User::where('id', $user->id)->lockForUpdate()->first();
            if ($user === null) {
                throw new Exception('User not found.');
            }

            // Update balance
            $user->dark_matter += $amount;
            $user->save();

            // Record transaction
            $this->transactionService->recordTransaction(
                $user,
                $amount,
                $type,
                $description,
                $user->dark_matter
            );
        });
    }

    /**
     * Debit Dark Matter from a user.
     *
     * @param User $user
     * @param int $amount
     * @param string $type Transaction type from DarkMatterTransactionType enum
     * @param string $description
     * @return void
     * @throws Exception
     */
    public function debit(User $user, int $amount, string $type, string $description): void
    {
        if ($amount < 0) {
            throw new Exception('Cannot debit negative amount');
        }

        DB::transaction(function () use ($user, $amount, $type, $description) {
            // Lock the user row for update
            $user = User::where('id', $user->id)->lockForUpdate()->first();
            if ($user === null) {
                throw new Exception('User not found.');
            }

            // Check balance
            if ($user->dark_matter < $amount) {
                throw new Exception("Insufficient Dark Matter. Required: {$amount}, Available: {$user->dark_matter}");
            }

            // Update balance
            $user->dark_matter -= $amount;
            $user->save();

            // Record transaction (negative amount for debit)
            $this->transactionService->recordTransaction(
                $user,
                -$amount,
                $type,
                $description,
                $user->dark_matter
            );
        });
    }

    /**
     * Get current Dark Matter balance for a user.
     *
     * @param User $user
     * @return int
     */
    public function getBalance(User $user): int
    {
        return $user->dark_matter;
    }

    /**
     * Check if user can afford an amount.
     *
     * @param User $user
     * @param int $amount
     * @return bool
     */
    public function canAfford(User $user, int $amount): bool
    {
        return $user->dark_matter >= $amount;
    }

    /**
     * Process periodic regeneration for a user.
     *
     * @param User $user
     * @return void
     */
    public function processRegeneration(User $user): void
    {
        // Check if regeneration is enabled
        $regenEnabled = (bool)$this->settingsService->get('dark_matter_regen_enabled', 0);
        if (!$regenEnabled) {
            return;
        }

        $regenPeriod = (int)$this->settingsService->get('dark_matter_regen_period', 604800);
        $regenAmount = (int)$this->settingsService->get('dark_matter_regen_amount', 150000);

        DB::transaction(function () use ($user, $regenPeriod, $regenAmount) {
            // Lock the user row for update
            $user = User::where('id', $user->id)->lockForUpdate()->first();
            if ($user === null) {
                throw new Exception('User not found.');
            }

            // Check if regeneration is due
            if ($user->dark_matter_last_regen === null) {
                // First time regeneration
                $user->dark_matter += $regenAmount;
                $user->dark_matter_last_regen = now();
                $user->save();

                // Record transaction
                $this->transactionService->recordTransaction(
                    $user,
                    $regenAmount,
                    DarkMatterTransactionType::REGENERATION->value,
                    'Periodic Dark Matter regeneration',
                    $user->dark_matter
                );
                return;
            }

            $timeSinceLastRegen = $user->dark_matter_last_regen->diffInSeconds(now());

            if ($timeSinceLastRegen >= $regenPeriod) {
                $user->dark_matter += $regenAmount;
                $user->dark_matter_last_regen = now();
                $user->save();

                // Record transaction
                $this->transactionService->recordTransaction(
                    $user,
                    $regenAmount,
                    DarkMatterTransactionType::REGENERATION->value,
                    'Periodic Dark Matter regeneration',
                    $user->dark_matter
                );
            }
        });
    }

    /**
     * Process regeneration for all eligible users.
     *
     * @return void
     */
    public function processAllRegeneration(): void
    {
        // Check if regeneration is enabled
        $regenEnabled = (bool)$this->settingsService->get('dark_matter_regen_enabled', 0);
        if (!$regenEnabled) {
            return;
        }

        $regenPeriod = (int)$this->settingsService->get('dark_matter_regen_period', 604800);

        // Get users who need regeneration
        $users = User::where(function ($query) use ($regenPeriod) {
            $query->whereNull('dark_matter_last_regen')
                ->orWhere('dark_matter_last_regen', '<=', now()->subSeconds($regenPeriod));
        })->get();

        foreach ($users as $user) {
            try {
                $this->processRegeneration($user);
            } catch (Exception $e) {
                // Log error but continue processing other users
                logger()->error("Failed to process regeneration for user {$user->id}: {$e->getMessage()}");
            }
        }
    }

    /**
     * Dark Matter packages of an expedition find by find size: [min, max].
     * small 300–400, medium 500–700, large 1,000–1,800. Confidence: wiki-unverified for the split;
     * the overall range "mostly 300 to 1,800" is GF (expedition guide). Class, Pathfinder and
     * fleet size have no effect (GF).
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const EXPEDITION_DARK_MATTER_PACKAGES = [
        'normal' => [300, 400],
        'rare' => [500, 700],
        'exceptional' => [1000, 1800],
    ];

    /**
     * Calculate the Dark Matter of an expedition find.
     *
     * @param string $findSize The rolled find size: 'normal', 'rare' or 'exceptional'.
     * @return int
     */
    public function calculateExpeditionReward(string $findSize): int
    {
        $multiplier = (float)$this->settingsService->get('expedition_dark_matter_multiplier', '1.0');

        $range = self::EXPEDITION_DARK_MATTER_PACKAGES[$findSize] ?? self::EXPEDITION_DARK_MATTER_PACKAGES['normal'];
        /** @var int $min */
        $min = $range[0];
        /** @var int $max */
        $max = $range[1];

        return (int)(random_int($min, $max) * $multiplier);
    }

    /**
     * Calculate speed-up cost based on remaining time.
     * Formula: ceil((remaining_time_in_hours / 2) * (1 / universe_speed))
     * Minimum cost: 1 DM
     *
     * @param int $remainingSeconds
     * @param float $universeSpeed
     * @return int
     */
    public function calculateSpeedupCost(int $remainingSeconds, float $universeSpeed): int
    {
        $remainingHours = $remainingSeconds / 3600;
        $cost = ceil(($remainingHours / 2) * (1 / $universeSpeed));

        return max(1, (int)$cost);
    }
}
