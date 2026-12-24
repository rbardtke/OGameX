<?php

namespace OGame\Services;

use OGame\Contracts\Orion;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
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

    public function getFacilitiesObjects(): array
    {
        return [];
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

    public function getGalaxyAnomalies(int $galaxy, int $system, PlayerService $player): array
    {
        return [];
    }

    public function getAnomalyLastWaveAt(int $galaxy, int $system, int $position): int|null
    {
        return null;
    }

    public function getExtraPlanetFields(PlanetService $planet): int
    {
        return 0;
    }

    public function canAttackAnomalyAt(PlanetService $planet, Coordinate $target): bool
    {
        return false;
    }

    public function getAnomalyIdAt(Coordinate $target): int|null
    {
        return null;
    }

    public function getAnomalyNameAt(Coordinate $target): string|null
    {
        return null;
    }

    public function settlesAnomalyAttackLater(FleetMission $mission): bool
    {
        return false;
    }

    public function resolveAnomalyAttack(FleetMission $mission): array
    {
        $owner = resolve(PlayerServiceFactory::class)->make($mission->user_id, true);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $owner]);

        return ['units' => $fleetMissionService->getFleetUnits($mission), 'cargo' => $fleetMissionService->getResources($mission)];
    }

    public function getRunningBoosters(int $userId): array
    {
        return [];
    }

    public function getSimulatorWaves(PlayerService $player): array
    {
        return [];
    }
}
