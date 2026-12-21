<?php

namespace OGame\Services;

use OGame\Contracts\Lifeforms;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\ProductionIndex;
use OGame\Models\Resources;
use OGame\Models\User;

/**
 * Lifeforms when the Lifeform module is disabled or absent: every method returns its neutral value (no bonuses, no species, no
 * population, empty lists, no UI data, no-op hooks, refused actions). Core's fallback binding for the Lifeforms
 * contract.
 *
 * @package OGame\Services
 */
class NullLifeforms implements Lifeforms
{
    public function enabled(): bool
    {
        return false;
    }

    public function getSpecies(PlanetService $planet): LifeformSpecies
    {
        return LifeformSpecies::None;
    }

    public function getBuildingLevel(PlanetService $planet, int $object_id, bool $active_only = true): int
    {
        return 0;
    }

    public function getResearchLevel(PlanetService $planet, int $object_id, bool $active_only = true): int
    {
        return 0;
    }

    public function getResearchSlot(PlanetService $planet, int $slot): array
    {
        return ['research_id' => 0, 'level' => 0, 'unlocked' => false];
    }

    public function getClassEnhancement(PlayerService $player): float
    {
        return 0.0;
    }

    public function getExpeditionSpeedBonus(PlayerService $player): float
    {
        return 0.0;
    }

    public function sumResearchEffect(PlayerService $player, LifeformEffectType $type, int|null $target = null, bool $cap_each = false): float
    {
        return 0.0;
    }

    public function sumBuildingEffect(PlanetService $planet, LifeformEffectType $type, int|null $target = null, bool $cap_each = false): float
    {
        return 0.0;
    }

    public function getShipFuelReduction(PlayerService $player, int $ship_id): float
    {
        return 0.0;
    }

    public function getCostReduction(PlanetService $planet, int $object_id): float
    {
        return 0.0;
    }

    public function getBuildingTimeReduction(PlayerService $player, int $building_id): float
    {
        return 0.0;
    }

    public function getResearchTimeReduction(PlayerService $player, int $research_id): float
    {
        return 0.0;
    }

    public function getShipTimeReduction(PlanetService $planet): float
    {
        return 0.0;
    }

    public function getPlanetBuildingEnergyConsumption(PlanetService $planet): int
    {
        return 0;
    }

    public function getEnergyConsumptionReduction(PlanetService $planet): float
    {
        return 0.0;
    }

    /**
     * @return array{buildings: float, research: float}
     */
    public function getPlayerPointsCost(PlayerService $player): array
    {
        return ['buildings' => 0.0, 'research' => 0.0];
    }

    public function getDiscoveryPoints(PlayerService $player): int
    {
        return 0;
    }

    public function processQueues(PlanetService $planet): void
    {
    }

    public function settlePopulation(PlanetService $planet, float $hours): float
    {
        return 0.0;
    }

    public function refundFood(PlanetService $planet, float $food): void
    {
    }

    public function forgetPlayerCaches(PlayerService $player): void
    {
    }

    public function getPopulation(PlanetService $planet): float
    {
        return 0.0;
    }

    public function getFood(PlanetService $planet): float
    {
        return 0.0;
    }

    public function getFoodStorage(PlanetService $planet): float
    {
        return 0.0;
    }

    public function getLivingSpace(PlanetService $planet): float
    {
        return 0.0;
    }

    public function getFoodProductionPerHour(PlanetService $planet): float
    {
        return 0.0;
    }

    public function getFoodPerLifeformPerHour(PlanetService $planet): float
    {
        return 0.0;
    }

    public function grantXp(PlayerService $player, PlanetService $preferred, int $xp): LifeformSpecies
    {
        return LifeformSpecies::None;
    }

    public function grantArtefacts(int $user_id, int $amount): int
    {
        return 0;
    }

    public function artefactShopActive(): bool
    {
        return false;
    }

    public function reduceQueueTime(PlanetService $planet, LifeformQueueKind $kind, int $seconds, int $now): bool
    {
        return false;
    }

    public function mechaShipyardSlots(PlanetService $planet): int
    {
        return 0;
    }

    public function discoveryUnlocked(PlayerService $player): bool
    {
        return false;
    }

    public function discoveryCounter(User $user): string
    {
        return '';
    }

    /**
     * @return array{used: int, total: int}
     */
    public function discoveryAllowance(User $user, int|null $now = null): array
    {
        return ['used' => 0, 'total' => 0];
    }

    /**
     * @param array<int, int> $positions
     * @return array<int, array{missionType: int, canSend: true|string, link: string, discoveryCount: string}>
     */
    public function galaxyDiscoveryMissions(PlayerService $player, PlanetService $from, int $galaxy, int $system, array $positions): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getResourceBar(PlanetService $planet): array|null
    {
        return null;
    }

    /**
     * @return array<int, array{title: string, level: int, remaining: int}|null>|null
     */
    public function getOverviewBoxes(PlanetService $planet): array|null
    {
        return null;
    }

    /**
     * @return array<int, array{title: string, level: int, production: Resources}>
     */
    public function getProductionRows(PlanetService $planet, ProductionIndex $total, float $consumption_factor): array
    {
        return [];
    }
}
