<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use OGame\Facades\AppUtil;
use OGame\GameConstants\OrionConstants;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Anomaly;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Resources;
use OGame\Services\AnomalyRewardService;
use OGame\Services\AnomalyScannerService;
use OGame\Services\AnomalyService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Actions of the Scanner and Missions tabs of the Interstellar Anomaly Scanner page (Orion): scan,
 * investigate, buy slots, send a fleet to an anomaly, collect rewards and remove an anomaly.
 */
class OrionAnomalyController extends OGameController
{
    /**
     * Fleet speeds the Send fleet form accepts (10% to 100%), like the fleet dispatch.
     *
     * @var array<int>
     */
    private const array SPEEDS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

    /**
     * Longest holding time the Send fleet form accepts, in hours (like ACS Defend).
     */
    public const int MAX_HOLDING_HOURS = 32;

    public function __construct(
        private SettingsService $settingsService,
        private AnomalyScannerService $scannerService,
        private AnomalyService $anomalyService,
        private AnomalyRewardService $rewardService
    ) {
    }

    /**
     * Scan from the current planet or moon.
     */
    public function scan(Request $request, PlayerService $player): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        try {
            $offers = $this->scannerService->scan($player, $player->planets->current(), (int)$request->input('level'), (int)$request->input('range'));
        } catch (Throwable $e) {
            return $this->back('scanner')->with('error', $e->getMessage());
        }

        return $this->back('scanner')->with('status', __('t_orion.scan_done', ['count' => $offers->count()]));
    }

    /**
     * "Investigate" an offer: the anomaly appears in space.
     */
    public function investigate(Request $request, PlayerService $player): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        try {
            $this->anomalyService->investigate($player, (int)$request->input('offer_id'), $player->planets->current());
        } catch (Throwable $e) {
            return $this->back('scanner')->with('error', $e->getMessage());
        }

        return $this->back('missions')->with('status', __('t_orion.investigate_done'));
    }

    /**
     * Buy one more scan result or mission slot with resources of the current planet or moon.
     */
    public function buySlot(Request $request, PlayerService $player): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        try {
            $this->scannerService->buySlot($player, $player->planets->current(), (string)$request->input('kind'));
        } catch (Throwable $e) {
            return $this->back('scanner')->with('error', $e->getMessage());
        }

        return $this->back('scanner')->with('status', __('t_orion.slot_bought'));
    }

    /**
     * "Send fleet": an Anomaly Encounter (mission 14) from the current planet or moon to an own anomaly.
     */
    public function sendFleet(Request $request, PlayerService $player, FleetMissionService $fleetMissionService): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        $anomaly = Anomaly::where('id', (int)$request->input('anomaly_id'))->where('user_id', $player->getId())->first();
        if ($anomaly === null) {
            return $this->back('missions')->with('error', __('t_orion.anomaly_not_found'));
        }

        $speed = (int)$request->input('speed', 10);
        $holdingHours = (int)$request->input('holding_hours', 0);
        if (!in_array($speed, self::SPEEDS, true) || $holdingHours < 0 || $holdingHours > self::MAX_HOLDING_HOURS) {
            return $this->back('missions')->with('error', __('t_orion.send_fleet_invalid'));
        }

        $planet = $player->planets->current();
        $units = new UnitCollection();
        $ships = $request->input('ships', []);
        if (is_array($ships)) {
            foreach (ObjectService::getShipObjects() as $ship) {
                $amount = (int)($ships[$ship->machine_name] ?? 0);
                if ($amount > 0) {
                    $units->addUnit($ship, min($amount, $planet->getObjectAmount($ship->machine_name)));
                }
            }
        }
        if ($units->getAmount() === 0) {
            return $this->back('missions')->with('error', __('t_orion.send_fleet_no_ships'));
        }

        try {
            $fleetMissionService->createNewFromPlanet(
                $planet,
                $anomaly->getCoordinate(),
                PlanetType::DeepSpace,
                OrionConstants::MISSION_ANOMALY_ENCOUNTER,
                $units,
                new Resources(0, 0, 0, 0),
                $speed,
                $holdingHours
            );
        } catch (Exception $e) {
            return $this->back('missions')->with('error', $e->getMessage());
        }

        return $this->back('missions')->with('status', __('t_orion.send_fleet_done'));
    }

    /**
     * "Collect Rewards": the next waves of an anomaly, in wave order.
     */
    public function collect(Request $request, PlayerService $player): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        try {
            $transport = $this->rewardService->collect($player, (int)$request->input('anomaly_id'), (int)$request->input('waves'));
        } catch (Throwable $e) {
            return $this->back('missions')->with('error', $e->getMessage());
        }

        return $this->back('missions')->with('status', __('t_orion.collect_done', [
            'time' => AppUtil::formatTimeDuration($transport->time_arrival - $transport->time_departure),
        ]));
    }

    /**
     * "Remove" an anomaly.
     */
    public function remove(Request $request, PlayerService $player): RedirectResponse
    {
        if (!$this->settingsService->orionEnabled()) {
            return redirect()->route('overview.index');
        }

        try {
            $this->anomalyService->remove($player, (int)$request->input('anomaly_id'));
        } catch (Throwable $e) {
            return $this->back('missions')->with('error', $e->getMessage());
        }

        return $this->back('missions')->with('status', __('t_orion.remove_done'));
    }

    private function back(string $tab): RedirectResponse
    {
        return redirect()->route('orion.index', ['tab' => $tab]);
    }
}
