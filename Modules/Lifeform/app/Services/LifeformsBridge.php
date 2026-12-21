<?php

namespace Modules\Lifeform\Services;

use Illuminate\Support\Facades\Date;
use Modules\Lifeform\GameConstants\DiscoveryConstants;
use Modules\Lifeform\GameObjects\LifeformResearchObjects;
use Modules\Lifeform\Models\LifeformQueue;
use OGame\Contracts\Lifeforms;
use OGame\Contracts\Orion;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Facades\AppUtil;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\Planet\Coordinate;
use OGame\Models\ProductionIndex;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\UnitQueueService;

/**
 * The Lifeforms contract backed by the lifeform services (LifeformService, LifeformPopulationService,
 * LifeformQueueService, DiscoveryService, ArtefactShopService). Every method returns what the core call it replaces
 * returned before; gating is copied per method from the code it replaces.
 *
 * Stateless: the services are resolved per call, as core resolved them before (none of them is a container
 * singleton; their caches live on PlanetService / PlayerService).
 *
 * Bound by the Lifeform module's service provider while the module is enabled (core falls back to NullLifeforms).
 */
class LifeformsBridge implements Lifeforms
{
    public function enabled(): bool
    {
        // The Lifeform module binds this bridge only while it is enabled: lifeforms are on whenever it is bound.
        return true;
    }

    public function getSpecies(PlanetService $planet): LifeformSpecies
    {
        return $this->lifeforms()->getSpecies($planet);
    }

    public function getBuildingLevel(PlanetService $planet, int $object_id, bool $active_only = true): int
    {
        return $this->lifeforms()->getBuildingLevel($planet, $object_id, $active_only);
    }

    public function getResearchLevel(PlanetService $planet, int $object_id, bool $active_only = true): int
    {
        return $this->lifeforms()->getResearchLevel($planet, $object_id, $active_only);
    }

    public function getResearchSlot(PlanetService $planet, int $slot): array
    {
        $species = $this->lifeforms()->getSpecies($planet);
        if ($species === LifeformSpecies::None) {
            return ['research_id' => 0, 'level' => 0, 'unlocked' => false];
        }
        $researchId = $this->lifeforms()->getSlotPick($planet, $species, $slot);
        $population = $this->population();

        return [
            'research_id' => $researchId,
            'level' => $researchId > 0 ? $this->lifeforms()->getResearchLevel($planet, $researchId) : 0,
            'unlocked' => $population->isSlotPopulated($population->getTierPopulations($planet), $slot),
        ];
    }

    public function getClassEnhancement(PlayerService $player): float
    {
        return $this->lifeforms()->getClassEnhancement($player);
    }

    public function getExpeditionSpeedBonus(PlayerService $player): float
    {
        return $this->lifeforms()->getExpeditionSpeedBonus($player);
    }

    public function sumResearchEffect(PlayerService $player, LifeformEffectType $type, int|null $target = null, bool $cap_each = false): float
    {
        return $this->lifeforms()->sumResearchEffect($player, $type, $target, $cap_each);
    }

    public function sumBuildingEffect(PlanetService $planet, LifeformEffectType $type, int|null $target = null, bool $cap_each = false): float
    {
        return $this->lifeforms()->sumBuildingEffect($planet, $type, $target, $cap_each);
    }

    public function getShipFuelReduction(PlayerService $player, int $ship_id): float
    {
        // As FuelPropertyService::getLifeformFuelCutPercent() did (before its * 100).
        $cut = $this->lifeforms()->sumResearchEffect($player, LifeformEffectType::ShipFuelReduction, $ship_id);

        return min($cut, LifeformResearchObjects::FUEL_REDUCTION_MAX);
    }

    public function getCostReduction(PlanetService $planet, int $object_id): float
    {
        return $this->lifeforms()->getCostReduction($planet, $object_id);
    }

    public function getBuildingTimeReduction(PlayerService $player, int $building_id): float
    {
        return $this->lifeforms()->getBuildingTimeReduction($player, $building_id);
    }

    public function getResearchTimeReduction(PlayerService $player, int $research_id): float
    {
        return $this->lifeforms()->getResearchTimeReduction($player, $research_id);
    }

    public function getShipTimeReduction(PlanetService $planet): float
    {
        return $this->lifeforms()->getShipTimeReduction($planet);
    }

    public function getPlanetBuildingEnergyConsumption(PlanetService $planet): int
    {
        return $this->lifeforms()->getPlanetBuildingEnergyConsumption($planet);
    }

    public function getEnergyConsumptionReduction(PlanetService $planet): float
    {
        return $this->lifeforms()->getEnergyConsumptionReduction($planet);
    }

    /**
     * @return array{buildings: float, research: float}
     */
    public function getPlayerPointsCost(PlayerService $player): array
    {
        return $this->lifeforms()->getPlayerPointsCost($player);
    }

    public function getDiscoveryPoints(PlayerService $player): int
    {
        return (int)$player->getUser()->lifeform_discoveries;
    }

    public function processQueues(PlanetService $planet): void
    {
        resolve(LifeformQueueService::class)->processFinished($planet);
    }

    public function settlePopulation(PlanetService $planet, float $hours): float
    {
        // As PlanetService's accrual step gated it.
        if (!$this->lifeforms()->isEnabled() || !$planet->isPlanet()) {
            return 0.0;
        }

        return $this->population()->settle($planet, $hours, resolve(Orion::class)->getFoodDrainPerHour($planet));
    }

    public function refundFood(PlanetService $planet, float $food): void
    {
        $planet->setLifeformPopulationAndFood($planet->getLifeformPopulation(), ($planet->getLifeformFood() ?? 0.0) + $food, false, false);
    }

    public function forgetPlayerCaches(PlayerService $player): void
    {
        $player->forgetLifeformResearchWeights();
    }

    public function getPopulation(PlanetService $planet): float
    {
        return $this->population()->getPopulation($planet);
    }

    public function getFood(PlanetService $planet): float
    {
        return $this->population()->getFood($planet);
    }

    public function getFoodStorage(PlanetService $planet): float
    {
        return $this->population()->getFoodStorage($planet);
    }

    public function getLivingSpace(PlanetService $planet): float
    {
        return $this->population()->getLivingSpace($planet);
    }

    public function getFoodProductionPerHour(PlanetService $planet): float
    {
        return $this->population()->getFoodProductionPerHour($planet);
    }

    public function getFoodPerLifeformPerHour(PlanetService $planet): float
    {
        return $this->population()->getFoodPerLifeformPerHour($planet);
    }

    public function grantXp(PlayerService $player, PlanetService $preferred, int $xp): LifeformSpecies
    {
        // As AnomalyRewardDeliveryMission did: the receiving body's species, else the first planet with one.
        if ($xp <= 0) {
            return LifeformSpecies::None;
        }
        $lifeforms = $this->lifeforms();
        $species = $lifeforms->getSpecies($preferred);
        if ($species === LifeformSpecies::None) {
            foreach ($player->planets->allPlanets() as $planet) {
                $species = $lifeforms->getSpecies($planet);
                if ($species !== LifeformSpecies::None) {
                    break;
                }
            }
        }
        if ($species !== LifeformSpecies::None) {
            $lifeforms->addXp($player, $species, $xp);
        }

        return $species;
    }

    public function grantArtefacts(int $user_id, int $amount): int
    {
        return resolve(ArtefactShopService::class)->addArtefacts($user_id, $amount);
    }

    public function artefactShopActive(): bool
    {
        return resolve(ArtefactShopService::class)->isActive();
    }

    public function reduceQueueTime(PlanetService $planet, LifeformQueueKind $kind, int $seconds, int $now): bool
    {
        // As ItemActivationService::reduceTime() did for the "(Lifeforms)" KRAKEN / NEWTRON items.
        $item = LifeformQueue::query()->where('planet_id', $planet->getPlanetId())
            ->where('kind', $kind->value)
            ->where('processed', 0)->where('canceled', 0)->where('building', 1)->where('time_end', '>', $now)->lockForUpdate()->first();
        if ($item === null) {
            return false;
        }
        $item->time_end = max($now, (int)$item->time_end - $seconds);
        $item->save();

        return true;
    }

    public function mechaShipyardSlots(PlanetService $planet): int
    {
        // As UnitQueueService::mechaShipyardSlots() did (planet getters, not gated).
        if ($planet->getLifeformSpecies() !== LifeformSpecies::Mechas) {
            return 0;
        }
        $level = $planet->getLifeformLevel(UnitQueueService::ASSEMBLY_CENTRE);

        return $level < 20 ? 0 : 1 + intdiv($level - 20, 2);
    }

    public function discoveryUnlocked(PlayerService $player): bool
    {
        return resolve(DiscoveryService::class)->unlocked($player);
    }

    public function discoveryCounter(User $user): string
    {
        return resolve(DiscoveryService::class)->counter($user);
    }

    /**
     * @return array{used: int, total: int}
     */
    public function discoveryAllowance(User $user, int|null $now = null): array
    {
        return resolve(DiscoveryService::class)->allowance($user, $now);
    }

    /**
     * @param array<int, int> $positions
     * @return array<int, array{missionType: int, canSend: true|string, link: string, discoveryCount: string}>
     */
    public function galaxyDiscoveryMissions(PlayerService $player, PlanetService $from, int $galaxy, int $system, array $positions): array
    {
        // As GalaxyController::getGalaxyArray() added them to every row.
        $discovery = resolve(DiscoveryService::class);
        $counter = $discovery->counter($player->getUser());
        $missions = [];
        foreach ($positions as $position) {
            $missions[$position] = [
                'missionType' => DiscoveryConstants::MISSION_TYPE,
                'canSend' => $discovery->status($player, $from, new Coordinate($galaxy, $system, $position)),
                'link' => route('galaxy.discover'),
                'discoveryCount' => $counter,
            ];
        }

        return $missions;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getResourceBar(PlanetService $planet): array|null
    {
        // As IngameMainComposer built $resources['lifeform'].
        if (!$planet->isPlanet() || $planet->getLifeformSpecies() === LifeformSpecies::None) {
            return null;
        }

        $populationService = $this->population();
        $population = $populationService->getPopulation($planet);
        $made = $populationService->getFoodProductionPerHour($planet) / 3600;
        $eaten = $population * $populationService->getFoodPerLifeformPerHour($planet) / 3600;
        $converted = resolve(Orion::class)->getFoodDrainPerHour($planet) / 3600;
        $food = $populationService->getFood($planet);
        $net = $made - $eaten - $converted;
        $satisfied = min($population, $populationService->getCapableToFeed($planet));
        $livingSpace = $populationService->getLivingSpace($planet);
        $foodStorage = $populationService->getFoodStorage($planet);

        return [
            'population' => $population,
            'population_formatted' => AppUtil::formatNumber(floor($population)),
            'population_short' => AppUtil::formatNumberResourceBar($population),
            // Red at the living space, orange from 90%, like a resource store.
            'population_class' => AppUtil::storageClass($population, $livingSpace),
            // Per second, for the resource bar's ticker (the server's settle step, one second at a time).
            'ticker' => [
                'living_space' => $livingSpace,
                'growth' => $populationService->getGrowthPerHour($planet) / 3600,
                'capable_to_feed' => $populationService->getCapableToFeed($planet),
                'food_per_lifeform' => $populationService->getFoodPerLifeformPerHour($planet) / 3600,
                'food_production' => $made,
                'food_conversion' => $converted,
                'food_storage' => $foodStorage,
            ],
            'living_space' => AppUtil::formatNumber(floor($populationService->getLivingSpace($planet))),
            'satisfied' => AppUtil::formatNumber(floor($satisfied)),
            'hungry' => AppUtil::formatNumber(floor(max(0.0, $population - $satisfied))),
            'growth' => number_format($populationService->getGrowthPerHour($planet) / 3600, 3, '.', ','),
            'food' => $food,
            'food_formatted' => AppUtil::formatNumber(floor($food)),
            'food_short' => AppUtil::formatNumberResourceBar($food),
            'food_class' => AppUtil::storageClass($food, $foodStorage),
            'food_storage' => AppUtil::formatNumber(floor($populationService->getFoodStorage($planet))),
            'food_production' => number_format($made, 3, '.', ','),
            'food_consumption' => number_format(max(0.0, $eaten - $made), 3, '.', ','),
            'food_conversion' => number_format($converted, 3, '.', ','),
            // Time until the stock runs out, or null when it does not shrink.
            'food_runs_out' => $net < 0 && $food > 0 ? AppUtil::formatTimeDuration((int)floor($food / -$net)) : null,
        ];
    }

    /**
     * @return array<int, array{title: string, level: int, remaining: int}|null>|null
     */
    public function getOverviewBoxes(PlanetService $planet): array|null
    {
        // As OverviewController built $lifeformBoxes.
        $lifeformService = $this->lifeforms();
        if (!$lifeformService->isEnabled() || !$lifeformService->canHaveLifeform($planet)) {
            return null;
        }

        $lifeformQueueService = resolve(LifeformQueueService::class);
        $boxes = [];
        foreach ([LifeformQueueKind::Building, LifeformQueueKind::Research] as $kind) {
            $item = $lifeformQueueService->getCurrentItem($planet, $kind);
            $boxes[$kind->value] = $item === null ? null : [
                'title' => ObjectService::getLifeformObjectById($item->object_id)->title,
                'level' => $item->object_level_target,
                'remaining' => max(0, $item->time_end - (int)Date::now()->timestamp),
            ];
        }

        return $boxes;
    }

    /**
     * @return array<int, array{title: string, level: int, production: Resources}>
     */
    public function getProductionRows(PlanetService $planet, ProductionIndex $total, float $consumption_factor): array
    {
        // As ResourcesController::getLifeformRows() built them.
        $lifeformService = $this->lifeforms();
        if (!$lifeformService->isEnabled()) {
            return [];
        }

        $species = $lifeformService->getSpecies($planet);
        if ($species === LifeformSpecies::None) {
            return [];
        }

        $types = [
            'metal' => LifeformEffectType::MetalProduction,
            'crystal' => LifeformEffectType::CrystalProduction,
            'deuterium' => LifeformEffectType::DeuteriumProduction,
            'energy' => LifeformEffectType::EnergyProduction,
        ];

        $totalShares = [];
        foreach ($types as $resource => $type) {
            $totalShares[$resource] = $lifeformService->sumBuildingEffect($planet, $type);
        }

        $rows = [];
        for ($index = 3; $index <= LifeformSpecies::BUILDING_COUNT; $index++) {
            $object = ObjectService::getLifeformBuildingObjectById($species->buildingId($index));
            $level = $lifeformService->getBuildingLevel($planet, $object->id);

            $production = new Resources();
            foreach ($types as $resource => $type) {
                $share = $lifeformService->getBuildingEffect($planet, $object->id, $type);
                if ($share > 0 && $totalShares[$resource] > 0) {
                    // Each building's part of the summed lifeform buildings row, floored for display.
                    $production->{$resource}->set(floor($total->lifeform_buildings->{$resource}->get() * $share / $totalShares[$resource]));
                }
            }

            $energy_use = $lifeformService->getBuildingEnergyConsumption($planet, $object) ?? 0;
            if ($energy_use > 0) {
                $production->energy->set(-floor($energy_use * $consumption_factor));
            }

            $rows[] = [
                'title' => $object->title,
                'level' => $level,
                'production' => $production,
            ];
        }

        return $rows;
    }

    /**
     * @return LifeformService
     */
    private function lifeforms(): LifeformService
    {
        return resolve(LifeformService::class);
    }

    /**
     * @return LifeformPopulationService
     */
    private function population(): LifeformPopulationService
    {
        return resolve(LifeformPopulationService::class);
    }
}
