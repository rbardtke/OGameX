<?php

namespace OGame\Services;

use OGame\Contracts\Orion;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\Models\Resources;
use OGame\Models\User;

/**
 * Orion when no Orion provider binds the real implementation: every method returns its neutral value (Orion off,
 * Orion objects not buildable, no conversion, no anomalies, no boosters, no-op hooks). Core's fallback binding for
 * the Orion contract.
 *
 * @package OGame\Services
 */
class NullOrion implements Orion
{
    public function enabled(): bool
    {
        return false;
    }

    public function objectConditionsMet(GameObject $object, PlanetService $planet): bool
    {
        return false;
    }

    public function getFixedConstructionTime(string $machine_name): int|null
    {
        return null;
    }

    public function settleConversion(PlanetService $planet, float $hours, Resources $add_resources): void
    {
    }

    public function creditFoodConversion(PlanetService $planet, float $converted): void
    {
    }

    public function getResourceDrainPerHour(PlanetService $planet): float
    {
        return 0.0;
    }

    public function getFoodDrainPerHour(PlanetService $planet): float
    {
        return 0.0;
    }

    public function settleAllPlanets(PlayerService $player): void
    {
    }

    public function suspendSettling(bool $suspended): void
    {
    }

    public function creditLithiumIgnoringCap(User $user, int $amount): void
    {
    }

    public function processDueWavesForUser(int $userId): void
    {
    }

    public function processDueWaves(int $anomalyId): void
    {
    }

    public function getGalaxyAnomalies(int $galaxy, int $system, PlayerService $player): array
    {
        return [];
    }

    public function getAnomalyLastWaveAt(int $galaxy, int $system, int $position): int|null
    {
        return null;
    }

    public function activateBooster(int $userId, string $item, int $days): bool
    {
        return false;
    }

    public function getRunningBoosters(int $userId): array
    {
        return [];
    }
}
