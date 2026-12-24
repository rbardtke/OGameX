<?php

namespace Modules\Orion\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Services\AnomalyRewardService;
use Modules\Orion\Services\AnomalyScannerService;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveService;
use Modules\Orion\Services\ControlCentreService;
use Modules\Orion\Services\LithiumConversionService;
use Modules\Orion\Services\LithiumService;
use OGame\Contracts\Lifeforms;
use OGame\Exceptions\PlayerMessage;
use OGame\Facades\AppUtil;
use OGame\Http\Controllers\FacilitiesController;
use OGame\Http\Controllers\OGameController;
use OGame\Models\Enums\ResourceType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\BuildingQueueService;
use OGame\Services\DirectiveService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * The Interstellar Anomaly Scanner page (Orion): Lithium stock and storage, the conversion of each
 * planet, buying Lithium with Dark Matter and the Control Centre of the current planet (overview tab),
 * the scanner and its offers (Scanner tab) and the anomaly missions (Missions tab).
 *
 * Every action is only available when Orion is enabled in the universe.
 */
class OrionController extends OGameController
{
    /**
     * OrionController constructor.
     */
    public function __construct(
        private SettingsService $settingsService,
        private LithiumService $lithiumService,
        private LithiumConversionService $conversionService,
        private ControlCentreService $controlCentreService,
        private AnomalyScannerService $scannerService,
        private AnomalyService $anomalyService,
        private AnomalyRewardService $rewardService
    ) {
    }

    /**
     * Shows the Interstellar Anomaly Scanner page.
     *
     * @throws Throwable
     */
    public function index(Request $request, PlayerService $player, FleetMissionService $fleetMissionService): View|RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        $this->setBodyId('resourceSettings');

        // Conversion is settled lazily per planet: bring every scanner up to date first.
        $this->conversionService->settleAllPlanets($player);

        $user = $player->getUser();

        // Tabs as on live: Missions | Lithium Production | Scanner | Control Centre ('overview' was the old
        // combined first tab).
        $tab = $request->query('tab');
        if ($tab === 'overview') {
            $tab = 'production';
        }
        if (!in_array($tab, ['missions', 'production', 'scanner', 'controlcentre'], true)) {
            $tab = 'missions';
        }
        // Directives: the IAS page and its tabs opened.
        $directives = resolve(DirectiveService::class);
        $directives->recordEvent($player->getId(), 'orion_open');
        $directives->recordEvent($player->getId(), 'orion_tab', $tab);

        $tabData = match ($tab) {
            'scanner' => $this->getScannerData($player, $fleetMissionService),
            'production' => $this->getProductionData($player),
            'controlcentre' => $this->getControlCentreData($player),
            default => $this->getMissionsData($player),
        };

        return view('orion::index')->with($tabData + [
            'tab' => $tab,
            'lithium' => $this->lithiumService->getBalance($user),
            'lithium_storage' => $this->lithiumService->getStorageCapacity($user->id),
            // Lithium the scanners make per hour now (converting planets only), for the ticking counter.
            'lithium_per_hour_now' => $this->getLithiumPerHourNow($player),
            'lithium_per_hour_full' => $this->lithiumService->getLithiumPerHourOfAllScanners($user->id),
            'resource_types' => ResourceType::cases(),
            'max_percent_step' => OrionConstants::CONVERSION_MAX_PERCENT_STEP,
            'dark_matter' => $user->dark_matter,
            'lithium_per_dark_matter' => $this->settingsService->orionLithiumPerDarkMatter(),
            'current_planet_is_planet' => $player->planets->current()->isPlanet(),
            'mission_slots_used' => $this->anomalyService->getActiveAnomalies($user->id)->count(),
            'mission_slots_max' => $this->scannerService->getMissionSlotsMax($user),
            'current_planet_name' => $player->planets->current()->getPlanetName(),
        ]);
    }

    /**
     * Saves the conversion settings of the player's planets.
     *
     * @throws Throwable
     */
    public function updateConversion(Request $request, PlayerService $player): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        $settings = $request->input('conversion', []);
        if (!is_array($settings)) {
            return redirect()->route('orion.index', ['tab' => 'production']);
        }

        foreach ($settings as $planetId => $planetSettings) {
            if (!is_array($planetSettings) || !$player->planets->planetExistsAndOwnedByPlayer((int)$planetId)) {
                continue;
            }

            $planet = $player->planets->getById((int)$planetId);
            if (!$planet->isPlanet() || $planet->getObjectLevel(OrionConstants::IAS_MACHINE_NAME) < 1) {
                continue;
            }

            $percent = max(0, min(OrionConstants::CONVERSION_MAX_PERCENT_STEP, (int)($planetSettings['percent'] ?? 0)));
            $active = !empty($planetSettings['active']);

            // Lifeform food (100 per Lithium) only with lifeforms on.
            if (($planetSettings['resource'] ?? '') === OrionConstants::CONVERSION_FOOD && resolve(Lifeforms::class)->enabled()) {
                $this->conversionService->configureFood($planet, $percent, $active);
                continue;
            }

            $resource = $planetSettings['resource'] ?? null;
            $resource = (is_string($resource) ? ResourceType::tryFrom($resource) : null) ?? $planet->getLithiumConversionResource();
            $this->conversionService->configure($planet, $resource, $percent, $active);
            if ($active && $percent > 0) {
                // Directives: a Lithium conversion started.
                resolve(DirectiveService::class)->recordEvent($player->getId(), 'lithium_conversion');
            }
        }

        return redirect()->route('orion.index', ['tab' => 'production'])->with('status', __('t_orion.conversion_saved'));
    }

    /**
     * Buys Lithium with Dark Matter.
     */
    public function buyLithium(Request $request, PlayerService $player): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        try {
            $bought = $this->lithiumService->buyWithDarkMatter($player->getUser(), (int)$request->input('dark_matter', 0));
        } catch (Exception $e) {
            return redirect()->route('orion.index', ['tab' => 'production'])->with('error', PlayerMessage::from($e));
        }

        return redirect()->route('orion.index', ['tab' => 'production'])->with('status', __('t_orion.lithium_bought', ['amount' => AppUtil::formatNumber($bought)]));
    }

    /**
     * Queues the next level of a Control Centre building on the current planet.
     */
    public function buildControlCentre(Request $request, PlayerService $player, BuildingQueueService $queue): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        if ($player->isInVacationMode()) {
            return redirect()->route('orion.index', ['tab' => 'controlcentre'])->with('error', __('t_ingame.buildings.vacation_mode_error'));
        }

        try {
            $object = ObjectService::getObjectById((int)$request->input('technologyId'));
            if (!ObjectService::isControlCentreObject($object->machine_name)) {
                throw new Exception('Not a Control Centre building.');
            }

            if ((int)$request->input('levels', 1) === OrionConstants::CONTROL_CENTRE_MULTI_BUILD_LEVELS) {
                $this->controlCentreService->buildLevels($player->planets->current(), $object->id, OrionConstants::CONTROL_CENTRE_MULTI_BUILD_LEVELS);
            } else {
                $queue->add($player->planets->current(), $object->id);
            }
        } catch (Exception $e) {
            return redirect()->route('orion.index', ['tab' => 'controlcentre'])->with('error', PlayerMessage::from($e));
        }

        return redirect()->route('orion.index', ['tab' => 'controlcentre'])->with('status', __('t_ingame.buildings.building_started'));
    }

    /**
     * Details panel of a Control Centre building (the standard technology details), opened by a click on its tile.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     * @throws Exception
     */
    public function controlCentreAjax(Request $request, PlayerService $player): JsonResponse
    {
        $object = ObjectService::getObjectById((int)$request->input('technology'));
        if (!$this->settingsService->orionEnabled() || !ObjectService::isControlCentreObject($object->machine_name)) {
            return response()->json(['status' => 'failure', 'errors' => ['errorCode' => 0, 'errorMessage' => 'Not a Control Centre building.']]);
        }

        return resolve(FacilitiesController::class)->ajax($request, $player);
    }

    /**
     * Upgrade of a Control Centre building from its details panel (the "Improve" button).
     *
     * @param Request $request
     * @param PlayerService $player
     * @param BuildingQueueService $queue
     * @return JsonResponse
     */
    public function controlCentreBuildRequest(Request $request, PlayerService $player, BuildingQueueService $queue): JsonResponse
    {
        $fail = fn (string $message): JsonResponse => response()->json([
            'status' => 'failure',
            'errors' => [['message' => $message]],
            'newAjaxToken' => csrf_token(),
        ]);
        if (!$this->settingsService->orionEnabled()) {
            return $fail('Orion is not enabled.');
        }
        if ($player->isInVacationMode()) {
            return $fail(__('t_ingame.buildings.vacation_mode_error'));
        }

        try {
            $object = ObjectService::getObjectById((int)$request->input('technologyId'));
            if (!ObjectService::isControlCentreObject($object->machine_name) || (int)$request->input('mode', 1) !== 1) {
                throw new Exception('Not a Control Centre building.');
            }
            $queue->add($player->planets->current(), $object->id);
        } catch (Exception $e) {
            return $fail(PlayerMessage::from($e));
        }

        return response()->json([
            'status' => 'success',
            'message' => __('t_ingame.buildings.building_started'),
        ]);
    }

    /**
     * Data of the Scanner tab.
     *
     * @return array<string, mixed>
     */
    private function getScannerData(PlayerService $player, FleetMissionService $fleetMissionService): array
    {
        $user = $player->getUser();
        $highest = $this->scannerService->getHighestLevel($user->id);
        $lithiumPerHour = $this->lithiumService->getLithiumPerHourOfAllScanners($user->id);
        $current = $player->planets->current();

        $showMsu = $this->settingsService->orionShowMsuPerLithium();
        $offers = [];
        foreach ($this->scannerService->getOffers($user->id) as $offer) {
            $from = $offer->planet_id !== null && $player->planets->planetExistsAndOwnedByPlayer($offer->planet_id)
                ? $player->planets->getById($offer->planet_id)
                : $current;
            // Listed rewards as the player has them now: Control Centre and class bonus included.
            $rewards = $this->scannerService->getShownRewards($player, new Resources($offer->reward_metal, $offer->reward_crystal, $offer->reward_deuterium, 0), (bool)$offer->pvp);
            $offers[] = [
                'offer' => $offer,
                'rewards' => $rewards,
                'msu_per_lithium' => $showMsu ? $this->scannerService->getMsuPerLithium($user->id, $rewards, $offer->wave_fleets ?? [], (float)$offer->ship_share, (int)$offer->claim_cost) : null,
                // Combat offers: "Random Ships a – b" for the player now (Recovery Centre included).
                'ships' => $this->scannerService->getShownShipRange($user->id, $offer->wave_fleets ?? [], (float)$offer->ship_share),
                'lifeform' => $this->scannerService->getShownLifeformRewards($user->id, $offer->type, $offer->level, $offer->stars, $offer->waves, $offer->wave_fleets ?? []),
                'combat' => OrionConstants::OFFER_TYPES[$offer->type]['combat'] ?? false,
                'distance' => $fleetMissionService->calculateFleetMissionDistance($from, $offer->getCoordinate()),
                'from' => $from->getPlanetName() . ' [' . $from->getPlanetCoordinates()->asString() . ']',
            ];
        }

        $slotKinds = [];
        foreach (['mission_slot', 'scan_result'] as $kind) {
            $slotKinds[$kind] = [
                'price' => $this->scannerService->getSlotPrice($kind),
                'can_buy' => $this->scannerService->canBuySlot($user, $kind),
            ];
        }

        return [
            'highest_level' => $highest,
            'scan_cost_highest' => $this->scannerService->getScanCost($lithiumPerHour, $highest, $highest),
            'scan_cost_per_level' => $highest > 0 ? $lithiumPerHour / (2 * $highest) : 0,
            'scan_ranges' => OrionConstants::SCAN_RANGES,
            'scan_results' => $this->scannerService->getScanResultsCount($user),
            'mission_slots_used' => $this->anomalyService->getActiveAnomalies($user->id)->count(),
            'mission_slots_max' => $this->scannerService->getMissionSlotsMax($user),
            'slot_kinds' => $slotKinds,
            'offers' => $offers,
            // From and To of the scan range around the current planet (live shows them; wraps like the galaxy).
            'scan_galaxy' => $current->getPlanetCoordinates()->galaxy,
            'scan_system' => $current->getPlanetCoordinates()->system,
            'number_of_systems' => $this->settingsService->numberOfSystems(),
        ];
    }

    /**
     * Data of the Missions tab.
     *
     * @return array<string, mixed>
     */
    private function getMissionsData(PlayerService $player): array
    {
        $user = $player->getUser();
        $now = (int)Date::now()->timestamp;

        $missions = [];
        foreach ($this->anomalyService->getMissionAnomalies($user->id) as $anomaly) {
            $waves = $anomaly->waveRows()->get();
            $next = $waves->first(fn ($wave) => !$wave->processed && $wave->arrives_at > $now);
            $collectable = $this->rewardService->getCollectableWaves($anomaly, $user->id);
            $holds = $anomaly->getHolderId() === $user->id;

            // PvP: attacks on the holder's fleets show here only (live: no red alarm).
            $attacks = [];
            if ($holds) {
                foreach (resolve(AnomalyWaveService::class)->pendingAttacks($anomaly->id)->where('time_arrival', '>', $now)->orderBy('time_arrival')->get() as $attack) {
                    $attacks[] = [
                        'arrival' => $attack->time_arrival,
                        'attacker' => User::where('id', $attack->user_id)->value('username') ?? '',
                        'origin' => (new Coordinate($attack->galaxy_from, $attack->system_from, $attack->position_from))->asString(),
                    ];
                }
            }
            $earned = new Resources(0, 0, 0, 0);
            foreach ($collectable as $wave) {
                $earned->add($wave->getRewards());
            }

            // The player's fleets for this mission (outbound and returning), soonest first.
            $fleets = [];
            $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
            // The player's own Anomaly Encounter fleets (out, holding, home): not the reward transport (an NPC fleet).
            $anomalyFleets = FleetMission::where('anomaly_id', $anomaly->id)->where('user_id', $player->getId())
                ->where('mission_type', OrionConstants::MISSION_ANOMALY_ENCOUNTER)
                ->where('processed', 0)->where('canceled', 0)->orderBy('time_arrival')->get();
            foreach ($anomalyFleets as $fleet) {
                $origin = $fleet->planet_id_from !== null && $player->planets->planetExistsAndOwnedByPlayer($fleet->planet_id_from)
                    ? $player->planets->getById($fleet->planet_id_from)
                    : null;
                $fleets[] = [
                    'id' => $fleet->id,
                    'arrival' => $fleet->time_arrival,
                    'departure' => $fleet->time_departure,
                    // Outbound fleets hold after arriving: time_arrival includes the holding time.
                    'physical_arrival' => $fleet->parent_id === null ? $fleet->time_arrival - (int)$fleet->time_holding : $fleet->time_arrival,
                    'returning' => $fleet->parent_id !== null,
                    'mission_type' => $fleet->mission_type,
                    'origin' => $origin,
                    'ships' => $fleetMissionService->getFleetUnits($fleet)->getAmount(),
                    'units' => $fleetMissionService->getFleetUnits($fleet),
                ];
            }

            // The strip's left node: where the player's fleet comes from (else where the anomaly was scanned).
            $originPlanet = null;
            foreach ($fleets as $fleet) {
                if ($fleet['origin'] !== null) {
                    $originPlanet = $fleet['origin'];
                    break;
                }
            }
            if ($originPlanet === null && $anomaly->planet_id !== null && $player->planets->planetExistsAndOwnedByPlayer($anomaly->planet_id)) {
                $originPlanet = $player->planets->getById($anomaly->planet_id);
            }
            $outbound = array_values(array_filter($fleets, fn (array $fleet) => !$fleet['returning'] && $fleet['arrival'] > $now));

            $collected = new Resources(0, 0, 0, 0);
            $waveFleets = [];
            foreach ($waves as $wave) {
                if ($wave->collected) {
                    $collected->add($wave->getRewards());
                }
                if ($wave->npc_fleet !== null) {
                    $waveFleets[$wave->wave] = $wave->npc_fleet;
                }
            }

            $rewards = $this->scannerService->getShownRewards($player, $anomaly->getPossibleRewards(), (bool)$anomaly->pvp);
            $missions[] = [
                'anomaly' => $anomaly,
                'rewards' => $rewards,
                'msu_per_lithium' => $this->settingsService->orionShowMsuPerLithium() ? $this->scannerService->getMsuPerLithium($user->id, $rewards, $waveFleets, (float)$anomaly->ship_share, (int)$anomaly->claim_cost) : null,
                'ships' => $this->scannerService->getShownShipRange($user->id, $waveFleets, (float)$anomaly->ship_share),
                'lifeform' => $this->scannerService->getShownLifeformRewards($user->id, $anomaly->type, $anomaly->level, $anomaly->stars, $anomaly->waves, $waveFleets),
                'combat' => $anomaly->isCombat(),
                'waves' => $waves,
                'next_wave' => $next,
                'upcoming_waves' => $waves->filter(fn ($wave) => !$wave->processed && $wave->arrives_at > $now && $wave->id !== $next?->id)->values(),
                'in_space' => $anomaly->isInSpace($now),
                'collectable_count' => $collectable->count(),
                'collectable' => $collectable,
                // PvP: whether the player holds the anomaly (may send fleets to it), and who does if not.
                'holds' => $holds,
                'holder_name' => $holds ? null : (User::where('id', $anomaly->getHolderId())->value('username') ?? ''),
                'attacks' => $attacks,
                'earned' => $earned,
                'collected' => $collected,
                'fleets' => $fleets,
                'origin_planet' => $originPlanet,
                'fleet_arrival' => $outbound[0]['arrival'] ?? null,
                'receiving' => $this->rewardService->getReceivingPlanet($player, $anomaly),
            ];
        }

        return [
            'missions' => $missions,
            'now' => $now,
        ];
    }

    /**
     * Lithium credited per hour by the planets that convert now, with an active Lithium Production item.
     */
    private function getLithiumPerHourNow(PlayerService $player): float
    {
        $total = 0.0;
        foreach ($player->planets->allPlanets() as $planet) {
            if ($this->conversionService->isConverting($planet)) {
                $total += $this->conversionService->getCreditedLithiumPerHour($planet);
            }
        }

        return $total;
    }

    /**
     * Data of the Lithium Production tab: the current planet's conversion (editor row) and every planet's.
     *
     * @return array<string, mixed>
     */
    private function getProductionData(PlayerService $player): array
    {
        $rows = $this->getConversionRows($player);
        $currentId = $player->planets->current()->getPlanetId();
        $current = null;
        foreach ($rows as $row) {
            if ($row['planet_id'] === $currentId) {
                $current = $row;
            }
        }

        return [
            'conversion_rows' => $rows,
            'conversion_current' => $current,
            'conversion_total' => array_sum(array_map(fn (array $row) => floor($row['lithium_per_hour']), $rows)),
            'resource_types' => ResourceType::cases(),
            'food_enabled' => resolve(Lifeforms::class)->enabled(),
        ];
    }

    /**
     * Data of the Control Centre tab: bonus totals with each planet's part, the current planet's buildings and
     * its building queue.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    private function getControlCentreData(PlayerService $player): array
    {
        // Overview rows: building => [label key, bonus per level].
        $bonuses = [
            'metal_recycling_unit' => ['cc_metal', OrionConstants::METAL_RECYCLING_UNIT_BONUS_PER_LEVEL],
            'crystal_finishing_station' => ['cc_crystal', OrionConstants::CRYSTAL_FINISHING_STATION_BONUS_PER_LEVEL],
            'high_pressure_deuterium_tanks' => ['cc_deuterium', OrionConstants::HIGH_PRESSURE_DEUTERIUM_TANKS_BONUS_PER_LEVEL],
            'lithium_electrolysis_lab' => ['cc_lithium', OrionConstants::CONTROL_CENTRE_DEFAULT_BONUS_PER_LEVEL],
            'intergalactic_recovery_centre' => ['cc_ships', OrionConstants::CONTROL_CENTRE_DEFAULT_BONUS_PER_LEVEL],
            'anomaly_analysis_centre' => ['cc_xp_artefacts', OrionConstants::CONTROL_CENTRE_DEFAULT_BONUS_PER_LEVEL],
            'catalytic_convertor' => ['cc_transformation_costs', OrionConstants::CATALYTIC_CONVERTOR_FEE_CUT_PER_LEVEL],
        ];

        $overview = [];
        foreach ($bonuses as $machineName => [$labelKey, $perLevel]) {
            $planets = [];
            $total = 0;
            foreach ($player->planets->allPlanets() as $planet) {
                $level = $planet->getObjectLevel($machineName);
                if ($level <= 0) {
                    continue;
                }
                $total += $level;
                $planets[] = [
                    'name' => $planet->getPlanetName(),
                    'coordinates' => $planet->getPlanetCoordinates()->asString(),
                    'value' => $level * $perLevel,
                ];
            }
            $overview[] = ['label' => __('t_orion.' . $labelKey), 'total' => $total * $perLevel, 'planets' => $planets];
        }

        $planet = $player->planets->current();
        $queue = resolve(BuildingQueueService::class)->retrieveQueue($planet);

        return [
            'control_centre_overview' => $overview,
            'control_centre_rows' => $this->getControlCentreRows($player),
            'build_active' => $queue->getCurrentlyBuildingFromQueue(),
            'build_queue' => $queue->getQueuedFromQueue(),
        ];
    }

    /**
     * One row per planet with a scanner.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getConversionRows(PlayerService $player): array
    {
        $rows = [];
        foreach ($player->planets->allPlanets() as $planet) {
            $level = $planet->getObjectLevel(OrionConstants::IAS_MACHINE_NAME);
            if ($level < 1) {
                continue;
            }

            $converting = $this->conversionService->isConverting($planet);
            $isFood = $planet->isLithiumConversionFood();
            $drain = $isFood ? $this->conversionService->getFoodDrainPerHour($planet) : $this->conversionService->getResourceDrainPerHour($planet);
            $rows[] = [
                'is_food' => $isFood,
                'converting' => $converting,
                'resource_label' => $isFood ? __('t_ingame.resource_settings.food') : __('t_ingame.resource_settings.' . $planet->getLithiumConversionResource()->value),
                'duration' => $converting ? $this->getConversionDuration($planet, $drain) : null,
                'planet_id' => $planet->getPlanetId(),
                'name' => $planet->getPlanetName(),
                'coordinates' => $planet->getPlanetCoordinates()->asString(),
                'level' => $level,
                'lithium_per_hour_full' => $this->lithiumService->getLithiumPerHourAtLevel($level),
                'lithium_per_hour' => $converting ? $this->conversionService->getLithiumPerHour($planet) : 0,
                'drain_per_hour' => $planet->isLithiumConversionFood() ? $this->conversionService->getFoodDrainPerHour($planet) : $this->conversionService->getResourceDrainPerHour($planet),
                'resource' => $planet->isLithiumConversionFood() ? OrionConstants::CONVERSION_FOOD : $planet->getLithiumConversionResource(),
                'percent' => $planet->getLithiumConversionPercent(),
                'active' => $planet->isLithiumConversionActive(),
            ];
        }

        return $rows;
    }

    /**
     * Seconds until the converted resource runs out at the current rates, or null when it does not run out
     * ("Endless": production covers the conversion).
     *
     * @param PlanetService $planet
     * @param float $drainPerHour
     * @return int|null
     */
    private function getConversionDuration(PlanetService $planet, float $drainPerHour): int|null
    {
        if ($planet->isLithiumConversionFood()) {
            $lifeforms = resolve(Lifeforms::class);
            $stock = $lifeforms->getFood($planet);
            $net = $lifeforms->getFoodProductionPerHour($planet)
                - $lifeforms->getPopulation($planet) * $lifeforms->getFoodPerLifeformPerHour($planet)
                - $drainPerHour;
        } else {
            $resource = $planet->getLithiumConversionResource();
            $stock = match ($resource) {
                ResourceType::Metal => $planet->metal()->get(),
                ResourceType::Crystal => $planet->crystal()->get(),
                ResourceType::Deuterium => $planet->deuterium()->get(),
            };
            $production = match ($resource) {
                ResourceType::Metal => $planet->getMetalProductionPerHour(),
                ResourceType::Crystal => $planet->getCrystalProductionPerHour(),
                ResourceType::Deuterium => $planet->getDeuteriumProductionPerHour(),
            };
            $net = $production - $drainPerHour;
        }

        return $net >= 0 ? null : (int)floor($stock / -$net * 3600);
    }

    /**
     * One row per Control Centre building, for the current planet.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws Exception
     */
    private function getControlCentreRows(PlayerService $player): array
    {
        $planet = $player->planets->current();
        $summed = $this->controlCentreService->getSummedLevels($player->getId());

        $rows = [];
        foreach (OrionConstants::CONTROL_CENTRE_UNLOCK_MISSION_LEVEL as $machineName => $unlockLevel) {
            $object = ObjectService::getObjectByMachineName($machineName);
            $price = ObjectService::getObjectPrice($machineName, $planet);
            $rows[] = [
                'id' => $object->id,
                'title' => $object->title,
                'description' => $object->description,
                'level' => $planet->getObjectLevel($machineName),
                'summed_level' => $summed[$machineName] ?? 0,
                'unlock_level' => $unlockLevel,
                'unlocked' => $this->controlCentreService->isUnlocked($player->getUser(), $machineName),
                'can_build' => $planet->isPlanet() && ObjectService::objectRequirementsMet($machineName, $planet),
                'affordable' => $planet->hasResources($price),
                'multi_affordable' => $planet->hasResources($price),
                'price' => $price,
            ];
        }

        return $rows;
    }
}
