<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use OGame\Facades\AppUtil;
use OGame\Services\AnomalyRewardService;
use OGame\Services\AnomalyScannerService;
use OGame\Services\AnomalyService;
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
     * Longest holding time at an anomaly, in hours (like ACS Defend): the fleet page offers 0 to this.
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
