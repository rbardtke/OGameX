<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\LifeformResearchObjects;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Http\Controllers\Abstracts\AbstractBuildingsController;
use OGame\Models\{
    ProductionIndex,
    Resources,
};
use OGame\Services\AllianceClassService;
use OGame\Services\BuildingQueueService;
use OGame\Services\CharacterClassService;
use OGame\Services\LifeformService;
use OGame\Services\LithiumConversionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;

class ResourcesController extends AbstractBuildingsController
{
    /**
     * ResearchController constructor.
     */
    public function __construct(BuildingQueueService $queue)
    {
        $this->route_view_index = 'resources.index';
        parent::__construct($queue);
    }

    /**
     * Shows the resources index page
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     * @throws Exception
     */
    public function index(Request $request, PlayerService $player): View
    {
        $this->setBodyId('resources');
        $this->planet = $player->planets->current();

        // Prepare custom properties.
        // Header filename objects are the building IDs that make up the header filename
        // to be used in the background image of the page header.
        if ($this->planet->isPlanet()) {
            $this->header_filename_objects = [1, 2, 3, 4, 12, 212];
        } elseif ($this->planet->isMoon()) {
            $this->header_filename_objects = [41, 42, 43];
        }

        $resourceObjects = ['metal_mine', 'crystal_mine', 'deuterium_synthesizer', 'solar_plant', 'fusion_plant', 'solar_satellite', 'metal_store', 'crystal_store', 'deuterium_store'];
        if ($this->planet->isPlanet()) {
            array_splice($resourceObjects, 6, 0, ['crawler']);
        }
        $this->objects = [0 => $resourceObjects];

        // Parse shipyard queue because the resources page shows both the
        // building queue (handled by parent) but also the shipyard queue.
        $unitQueue = resolve(UnitQueueService::class);
        $unit_full_queue = $unitQueue->retrieveQueue($this->planet);
        $unit_build_active = $unit_full_queue->getCurrentlyBuildingFromQueue();
        $unit_build_queue = $unit_full_queue->getQueuedFromQueue();

        // Get total time of all items in unit queue.
        $unit_queue_time_end = $unitQueue->retrieveQueueTimeEnd($this->planet);
        $unit_queue_time_countdown = 0;
        if ($unit_queue_time_end > 0) {
            $unit_queue_time_countdown = $unit_queue_time_end - (int)Date::now()->timestamp;
        }

        // Append unit queue data to the default view output handled by parent.
        return view('ingame.resources.index')->with(
            parent::indexPageParams($request, $player) + [
                'unit_build_active' => $unit_build_active,
                'unit_build_queue' => $unit_build_queue,
                'unit_queue_time_countdown' => $unit_queue_time_countdown,
            ]
        );
    }

    /**
     * Handles the resources page AJAX requests.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     * @throws Exception
     */
    public function ajax(Request $request, PlayerService $player): JsonResponse
    {
        return $this->ajaxHandler($request, $player);
    }

    /**
     * Resources settings page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     * @throws Exception
     */
    public function settings(Request $request, PlayerService $player): View
    {
        $this->setBodyId('resourceSettings');
        $this->planet = $player->planets->current();

        $building_resource_rows = [];
        $building_energy_rows = [];
        $unit_energy_rows = [];

        // The Disruption Chamber cuts the planet's whole energy consumption; live OGame shows every consumer's
        // row after the cut (mines, crawlers, lifeform buildings).
        $lifeformService = app(LifeformService::class);
        $consumption_factor = 1 - $lifeformService->getEnergyConsumptionReduction($this->planet);

        $productionindex_total = new ProductionIndex();
        $productionindex_total->total->add($this->planet->getPlanetBasicIncome());

        // Buildings that provide resource income
        // Get all buildings that have production values.
        foreach (ObjectService::getGameObjectsWithProduction() as $building) {
            $level = $this->planet->getObjectLevel($building->machine_name);
            $productionindex = $this->planet->getObjectProductionIndex($building, $level);

            // Add the production index, but crawler energy needs special handling
            // because it should only be counted once (not per mine)
            $productionindex_total->add($productionindex);

            // A building's own row shows its base production only (position bonus included); plasma, officers,
            // class and lifeform bonuses have their own rows, as in live OGame. Consumption is shown after the
            // Disruption Chamber's cut.
            $production_without_class = new Resources();
            $production_without_class->add($productionindex->mine);
            $production_without_class->add($productionindex->planet_slot);
            if ($production_without_class->energy->get() < 0) {
                $production_without_class->energy->set($production_without_class->energy->get() * $consumption_factor);
            }

            // Truncate the values for display, as live OGame shows them.
            foreach (['metal', 'crystal', 'deuterium', 'energy'] as $resource) {
                $value = $production_without_class->{$resource}->get();
                $production_without_class->{$resource}->set($value < 0 ? ceil($value) : floor($value));
            }

            $percentage = $this->planet->getBuildingPercent($building->machine_name);

            if ($production_without_class->energy->get() < 0) {
                // Building consumes energy (resource building)
                $building_resource_rows[] = [
                    'id' => $building->id,
                    'title' => $building->title,
                    'level' => $level,
                    'production' => $production_without_class,
                    'actual_energy_use' => floor($production_without_class->energy->get() * $this->planet->getResourceProductionFactorExact()),
                    'percentage' => $percentage,
                ];
            } else {
                // Building produces energy (energy building); units (Solar Satellite) are listed after the
                // lifeform buildings, as in live OGame.
                $row = [
                    'id' => $building->id,
                    'type' => $building->type,
                    'title' => $building->title,
                    'level' => $level,
                    'production' => $production_without_class,
                    'percentage' => $percentage,
                ];
                if ($building->type === GameObjectType::Ship || $building->type === GameObjectType::Defense) {
                    $unit_energy_rows[] = $row;
                } else {
                    $building_energy_rows[] = $row;
                }
            }
        }

        // Add crawler energy consumption separately (only once, not per mine)
        // Get metal mine object to access the crawler energy calculation
        $metalMine = ObjectService::getGameObjectsWithProductionByMachineName('metal_mine');
        $settingsService = app(SettingsService::class);
        $metalMine->production->planetService = $this->planet;
        $metalMine->production->playerService = $player;
        $metalMine->production->characterClassService = app(CharacterClassService::class);
        $metalMine->production->universe_speed = $settingsService->economySpeed();
        $crawlerEnergy = $metalMine->production->getCrawlerEnergyConsumption();
        $productionindex_total->crawler->energy->set(ceil($crawlerEnergy * $consumption_factor));

        $lifeform_rows = $this->getLifeformRows($lifeformService, $productionindex_total, $consumption_factor);

        // Orion: what the scanner's Lithium conversion drains from the chosen resource per hour. Shown as its own
        // row only; the totals below are the planet's production, the conversion is settled on top of it.
        $conversion = new Resources();
        $conversionService = app(LithiumConversionService::class);
        $drain = $conversionService->getResourceDrainPerHour($this->planet);
        if ($drain > 0) {
            $conversion->{$this->planet->getLithiumConversionResource()->value}->set(-floor($drain));
        }

        $production_factor = $this->planet->getResourceProductionFactor();

        // Totals are the planet's stored per-hour values (the same ones resources accrue with).
        $productionindex_total->total->metal->set(floor($this->planet->getMetalProductionPerHour()));
        $productionindex_total->total->crystal->set(floor($this->planet->getCrystalProductionPerHour()));
        $productionindex_total->total->deuterium->set(floor($this->planet->getDeuteriumProductionPerHour()));
        $productionindex_total->total->energy->set($this->planet->energy()->get());
        $energy_production_total = $this->planet->energyProduction()->get();

        // Get crawler information
        $crawler_count = $this->planet->getObjectAmount('crawler');
        $max_crawlers = $metalMine->production->getMaxUsableCrawlers();
        $crawler_percentage = $this->planet->getBuildingPercent('crawler');

        // Get max crawler overload percentage (Collector: 150%, Others: 100%)
        $characterClassService = app(CharacterClassService::class);
        $max_crawler_overload = $characterClassService->getMaxCrawlerOverload($player->getUser());

        return view('ingame.resources.settings')->with([
            'currentPlayer' => $player,
            'basic_income' => $this->planet->getPlanetBasicIncome(),
            'planet_name' => $this->planet->getPlanetName(),
            'building_resource_rows' => $building_resource_rows,
            'building_energy_rows' => $building_energy_rows,
            'unit_energy_rows' => $unit_energy_rows,
            'lifeform_rows' => $lifeform_rows,
            'show_lifeform_tech_bonus' => $lifeformService->isEnabled(),
            'show_conversion' => $settingsService->orionEnabled(),
            'alliance_class' => app(AllianceClassService::class)->getAllianceClass($player->getUser()),
            'conversion' => $conversion,
            'energy_production_total' => $energy_production_total,
            'production_total' => $productionindex_total,
            'production_factor' => $production_factor,
            'metal' => $this->planet->metal()->get(),
            'metal_storage' => $this->planet->metalStorage()->get(),
            'metal_storage_formatted' => $this->planet->metalStorage()->getFormatted(),
            'crystal' => $this->planet->crystal()->get(),
            'crystal_storage' => $this->planet->crystalStorage()->get(),
            'crystal_storage_formatted' => $this->planet->crystalStorage()->getFormatted(),
            'deuterium' => $this->planet->deuterium()->get(),
            'deuterium_storage' => $this->planet->deuteriumStorage()->get(),
            'deuterium_storage_formatted' => $this->planet->deuteriumStorage()->getFormatted(),
            'plasma_technology_level' => $player->getResearchLevel('plasma_technology'),
            'crawler_count' => $crawler_count,
            'max_crawlers' => $max_crawlers,
            'crawler_percentage' => $crawler_percentage,
            'max_crawler_overload' => $max_crawler_overload,
            'officers' => [
                'commanding_staff' => $player->hasCommandingStaff(),
                'engineer'  => $player->hasEngineer(),
                'geologist' => $player->hasGeologist(),
            ]
        ]);
    }

    /**
     * All Lifeform Player Bonuses page (button on the resource settings page): XP bonus per species, the global
     * lifeform tech bonuses with their per-planet breakdown, ship and defence bonuses, cost and time reductions,
     * class enhancements and other bonuses, as live OGame lists them.
     *
     * @param PlayerService $player
     * @return View
     */
    public function lifeformBonuses(PlayerService $player): View
    {
        $lifeformService = app(LifeformService::class);
        if (!$lifeformService->isEnabled()) {
            abort(404);
        }

        $this->setBodyId('lfbonuses');
        $planet = $player->planets->current();

        $xp = [];
        foreach (LifeformSpecies::playable() as $species) {
            $xp[] = [
                'species' => $species,
                'level' => $lifeformService->getXpLevel($player, $species),
                'bonus' => $lifeformService->xpFactor($player, $species),
            ];
        }

        $breakdown = fn (LifeformEffectType $type, int|null $target = null) => $lifeformService->getResearchEffectBreakdown($player, $type, $target);

        $resources = [
            ['label' => __('t_lifeforms.bonuses.metal'), 'data' => $breakdown(LifeformEffectType::MetalProduction)],
            ['label' => __('t_lifeforms.bonuses.crystal'), 'data' => $breakdown(LifeformEffectType::CrystalProduction)],
            ['label' => __('t_lifeforms.bonuses.deuterium'), 'data' => $breakdown(LifeformEffectType::DeuteriumProduction)],
            // No lifeform research raises storage in OGameX's data.
            ['label' => __('t_lifeforms.bonuses.storage'), 'data' => ['total' => 0.0, 'planets' => []]],
        ];
        $expedition = [
            ['label' => __('t_lifeforms.bonuses.expedition_dark_matter'), 'data' => $breakdown(LifeformEffectType::ExpeditionDarkMatter)],
            ['label' => __('t_lifeforms.bonuses.expedition_resources'), 'data' => $breakdown(LifeformEffectType::ExpeditionResources)],
            ['label' => __('t_lifeforms.bonuses.expedition_ships'), 'data' => $breakdown(LifeformEffectType::ExpeditionShips)],
        ];

        // Ships in live order; columns structural integrity, shield, weapon, speed, cargo, fuel.
        $statTypes = [LifeformEffectType::ShipArmour, LifeformEffectType::ShipShield, LifeformEffectType::ShipWeapon, LifeformEffectType::ShipSpeed, LifeformEffectType::ShipCargo];
        $ships = [];
        foreach ([204, 205, 206, 207, 215, 211, 213, 214, 218, 219, 202, 203, 208, 209, 210] as $shipId) {
            $values = [];
            // Totals summed per planet, as live shows them (Large Cargo 163.79%, not 163.8%).
            foreach ($statTypes as $type) {
                $values[] = $breakdown($type, $shipId)['total'];
            }
            $values[] = min(LifeformResearchObjects::FUEL_REDUCTION_MAX, $breakdown(LifeformEffectType::ShipFuelReduction, $shipId)['total']);
            $ship = ObjectService::getObjectById($shipId);
            $ships[] = ['title' => $ship->title, 'class_name' => $ship->class_name, 'values' => $values];
        }
        $defenses = [];
        foreach ([401, 402, 403, 404, 405, 406, 407, 408] as $defenseId) {
            $values = [];
            foreach ([LifeformEffectType::ShipArmour, LifeformEffectType::ShipShield, LifeformEffectType::ShipWeapon] as $type) {
                $values[] = $breakdown($type, $defenseId)['total'];
            }
            $defense = ObjectService::getObjectById($defenseId);
            $defenses[] = ['title' => $defense->title, 'class_name' => $defense->class_name, 'values' => $values];
        }

        // Cost and time reduction of the classic research, in live order, then lifeform research.
        $reductions = [];
        foreach ([114, 113, 120, 121, 122, 115, 117, 118, 106, 108, 124, 123, 199, 109, 110, 111] as $researchId) {
            $research = ObjectService::getObjectById($researchId);
            $reductions[] = [
                'title' => $research->title,
                'class_name' => $research->class_name,
                'cost' => $lifeformService->getCostReduction($planet, $researchId),
                // Live shows a cost cap only where a research sets one (Improved Stellarator: plasma, 50%).
                'cost_max' => $this->getEffectCap(LifeformEffectType::CostReduction, $researchId),
                'time' => $lifeformService->getResearchTimeReduction($player, $researchId),
                'time_max' => LifeformService::TIME_REDUCTION_MAX,
            ];
        }
        // Lifeform research: the account-wide research part only (live shows 39.88% like the classic research; the
        // planet's own research building cut is not part of this page).
        $reductions[] = [
            'title' => __('t_lifeforms.page.development'),
            'class_name' => null,
            'cost' => 0.0,
            'cost_max' => null,
            'time' => $lifeformService->getResearchTimeReduction($player, LifeformSpecies::Humans->researchId(1)),
            'time_max' => LifeformService::TIME_REDUCTION_MAX,
        ];

        $classes = [];
        foreach (CharacterClass::cases() as $class) {
            $classes[] = ['class' => $class, 'data' => $breakdown(LifeformEffectType::ClassEnhancement, $class->value)];
        }

        $misc = [
            ['label' => __('t_lifeforms.bonuses.exploration_speed'), 'data' => $breakdown(LifeformEffectType::ExplorationFlightSpeed)],
        ];

        return view('ingame.resources.lifeformbonuses', [
            'xp' => $xp,
            'resourceBonuses' => $resources,
            'expeditionBonuses' => $expedition,
            'ships' => $ships,
            'fuelMax' => LifeformResearchObjects::FUEL_REDUCTION_MAX,
            'defenses' => $defenses,
            'reductions' => $reductions,
            'classes' => $classes,
            'misc' => $misc,
        ]);
    }

    /**
     * The cap of a lifeform research effect for a target, if one is set (e.g. Improved Stellarator's plasma cost
     * reduction, 50%).
     *
     * @param LifeformEffectType $type
     * @param int $target
     * @return float|null
     */
    private function getEffectCap(LifeformEffectType $type, int $target): float|null
    {
        foreach (ObjectService::getLifeformResearchObjects() as $object) {
            foreach ($object->getEffects($type) as $effect) {
                if ($effect->targets !== [] && in_array($target, $effect->targets, true) && $effect->max !== null) {
                    return $effect->max;
                }
            }
        }

        return null;
    }

    /**
     * Rows of the lifeform buildings of the planet's active species, as live OGame lists them on this page: each
     * building's own production bonus (its share of the lifeform buildings row), its energy production
     * (Disruption Chamber, High-Performance Transformer) or its energy use after the Disruption Chamber's cut.
     * The population and food buildings (slots 1 and 2) are not listed. Empty when lifeforms are off or the
     * planet has no species.
     *
     * @param LifeformService $lifeformService
     * @param ProductionIndex $productionindex_total
     * @param float $consumption_factor 1 - the planet's energy consumption reduction.
     * @return array<int, array{title: string, level: int, production: Resources}>
     */
    private function getLifeformRows(LifeformService $lifeformService, ProductionIndex $productionindex_total, float $consumption_factor): array
    {
        if (!$lifeformService->isEnabled()) {
            return [];
        }

        $species = $lifeformService->getSpecies($this->planet);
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
            $totalShares[$resource] = $lifeformService->sumBuildingEffect($this->planet, $type);
        }

        $rows = [];
        for ($index = 3; $index <= LifeformSpecies::BUILDING_COUNT; $index++) {
            $object = ObjectService::getLifeformBuildingObjectById($species->buildingId($index));
            $level = $lifeformService->getBuildingLevel($this->planet, $object->id);

            $production = new Resources();
            foreach ($types as $resource => $type) {
                $share = $lifeformService->getBuildingEffect($this->planet, $object->id, $type);
                if ($share > 0 && $totalShares[$resource] > 0) {
                    // Each building's part of the summed lifeform buildings row, floored for display.
                    $production->{$resource}->set(floor($productionindex_total->lifeform_buildings->{$resource}->get() * $share / $totalShares[$resource]));
                }
            }

            $energy_use = $lifeformService->getBuildingEnergyConsumption($this->planet, $object) ?? 0;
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
     * Resources settings page.
     *
     * @param Request $request
     * @param PlayerService $player
     *
     * @return RedirectResponse
     * @throws Exception
     */
    public function settingsUpdate(Request $request, PlayerService $player): RedirectResponse
    {
        $this->planet = $player->planets->current();

        foreach ($request->input() as $key => $value) {
            if (stristr($key, 'last')) {
                $object_id = (int)str_replace('last', '', $key);
                // Update percentage (in increments of 10)
                $this->planet->setBuildingPercent($object_id, (int)$value);
            }
        }

        // @TODO: add resource recalculation method here when this value will be
        // cached.
        return redirect()->route('resources.settings');
    }
}
