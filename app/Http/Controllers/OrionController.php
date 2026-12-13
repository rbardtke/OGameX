<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Facades\AppUtil;
use OGame\GameConstants\OrionConstants;
use OGame\Models\Enums\ResourceType;
use OGame\Models\Resources;
use OGame\Services\AnomalyRewardService;
use OGame\Services\AnomalyScannerService;
use OGame\Services\AnomalyService;
use OGame\Services\BuildingQueueService;
use OGame\Services\ControlCentreService;
use OGame\Services\FleetMissionService;
use OGame\Services\LifeformService;
use OGame\Services\LithiumConversionService;
use OGame\Services\LithiumService;
use OGame\Services\ObjectService;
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

        $tab = (string)$request->query('tab', 'overview');
        if (!in_array($tab, ['overview', 'scanner', 'missions'], true)) {
            $tab = 'overview';
        }

        $tabData = match ($tab) {
            'scanner' => $this->getScannerData($player, $fleetMissionService),
            'missions' => $this->getMissionsData($player),
            default => [],
        };

        return view('ingame.orion.index')->with($tabData + [
            'tab' => $tab,
            'lithium' => $this->lithiumService->getBalance($user),
            'lithium_storage' => $this->lithiumService->getStorageCapacity($user->id),
            'lithium_per_hour_full' => $this->lithiumService->getLithiumPerHourOfAllScanners($user->id),
            'conversion_rows' => $this->getConversionRows($player),
            'resource_types' => ResourceType::cases(),
            'max_percent_step' => OrionConstants::CONVERSION_MAX_PERCENT_STEP,
            'dark_matter' => $user->dark_matter,
            'lithium_per_dark_matter' => $this->settingsService->orionLithiumPerDarkMatter(),
            'control_centre_rows' => $this->getControlCentreRows($player),
            'current_planet_is_planet' => $player->planets->current()->isPlanet(),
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
            return redirect()->route('orion.index');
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
            if (($planetSettings['resource'] ?? '') === OrionConstants::CONVERSION_FOOD && resolve(LifeformService::class)->isEnabled()) {
                $this->conversionService->configureFood($planet, $percent, $active);
                continue;
            }

            $resource = ResourceType::tryFrom((string)($planetSettings['resource'] ?? '')) ?? $planet->getLithiumConversionResource();
            $this->conversionService->configure($planet, $resource, $percent, $active);
        }

        return redirect()->route('orion.index')->with('status', __('t_orion.conversion_saved'));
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
            return redirect()->route('orion.index')->with('error', $e->getMessage());
        }

        return redirect()->route('orion.index')->with('status', __('t_orion.lithium_bought', ['amount' => AppUtil::formatNumber($bought)]));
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
            return redirect()->route('orion.index')->with('error', __('t_ingame.buildings.vacation_mode_error'));
        }

        try {
            $object = ObjectService::getObjectById((int)$request->input('technologyId'));
            if (!ObjectService::isControlCentreObject($object->machine_name)) {
                throw new Exception('Not a Control Centre building.');
            }

            $queue->add($player->planets->current(), $object->id);
        } catch (Exception $e) {
            return redirect()->route('orion.index')->with('error', $e->getMessage());
        }

        return redirect()->route('orion.index')->with('status', __('t_ingame.buildings.building_started'));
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

        $offers = [];
        foreach ($this->scannerService->getOffers($user->id) as $offer) {
            $from = $offer->planet_id !== null && $player->planets->planetExistsAndOwnedByPlayer($offer->planet_id)
                ? $player->planets->getById($offer->planet_id)
                : $current;
            $offers[] = [
                'offer' => $offer,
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
        $current = $player->planets->current();

        $missions = [];
        foreach ($this->anomalyService->getActiveAnomalies($user->id) as $anomaly) {
            $waves = $anomaly->waveRows()->get();
            $next = $waves->first(fn ($wave) => !$wave->processed && $wave->arrives_at > $now);
            $collectable = $this->rewardService->getCollectableWaves($anomaly);
            $earned = new Resources(0, 0, 0, 0);
            foreach ($collectable as $wave) {
                $earned->add($wave->getRewards());
            }

            $missions[] = [
                'anomaly' => $anomaly,
                'waves' => $waves,
                'next_wave' => $next,
                'in_space' => $anomaly->isInSpace($now),
                'collectable_count' => $collectable->count(),
                'earned' => $earned,
                'receiving' => $this->rewardService->getReceivingPlanet($player, $anomaly),
                'holding_hours_default' => max(0, min(OrionAnomalyController::MAX_HOLDING_HOURS, (int)ceil(($anomaly->last_wave_at - $now) / 3600))),
            ];
        }

        $ships = [];
        foreach (ObjectService::getShipObjects() as $ship) {
            $amount = $current->getObjectAmount($ship->machine_name);
            if ($amount > 0) {
                $ships[] = ['machine_name' => $ship->machine_name, 'title' => $ship->title, 'amount' => $amount];
            }
        }

        return [
            'missions' => $missions,
            'now' => $now,
            'mission_slots_used' => count($missions),
            'mission_slots_max' => $this->scannerService->getMissionSlotsMax($user),
            'current_ships' => $ships,
            'max_holding_hours' => OrionAnomalyController::MAX_HOLDING_HOURS,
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
            $rows[] = [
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
            $rows[] = [
                'id' => $object->id,
                'title' => $object->title,
                'description' => $object->description,
                'level' => $planet->getObjectLevel($machineName),
                'summed_level' => $summed[$machineName] ?? 0,
                'unlock_level' => $unlockLevel,
                'unlocked' => $this->controlCentreService->isUnlocked($player->getUser(), $machineName),
                'can_build' => $planet->isPlanet() && ObjectService::objectRequirementsMet($machineName, $planet),
                'price' => ObjectService::getObjectPrice($machineName, $planet),
            ];
        }

        return $rows;
    }
}
