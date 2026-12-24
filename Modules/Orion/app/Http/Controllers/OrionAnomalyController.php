<?php

namespace Modules\Orion\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Orion\Services\AnomalyRewardService;
use Modules\Orion\Services\AnomalyScannerService;
use Modules\Orion\Services\AnomalyService;
use OGame\Exceptions\PlayerMessage;
use OGame\Facades\AppUtil;
use OGame\Http\Controllers\OGameController;
use OGame\Services\DirectiveService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Actions of the Scanner and Missions tabs of the Interstellar Anomaly Scanner page (Orion): scan,
 * investigate, buy slots, send a fleet to an anomaly, collect rewards and remove an anomaly.
 */
class OrionAnomalyController extends OGameController
{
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
            // Directives: a scan, and one that found missions.
            resolve(DirectiveService::class)->recordEvent($player->getId(), 'orion_scan');
            if ($offers->count() > 0) {
                resolve(DirectiveService::class)->recordEvent($player->getId(), 'orion_discover');
            }
        } catch (Throwable $e) {
            return $this->back('scanner')->with('error', PlayerMessage::from($e));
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
            return $this->back('scanner')->with('error', PlayerMessage::from($e));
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
            return $this->back('scanner')->with('error', PlayerMessage::from($e));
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
            // Directives: a mission reward collected.
            resolve(DirectiveService::class)->recordEvent($player->getId(), 'orion_collect');
        } catch (Throwable $e) {
            return $this->back('missions')->with('error', PlayerMessage::from($e));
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
            return $this->back('missions')->with('error', PlayerMessage::from($e));
        }

        return $this->back('missions')->with('status', __('t_orion.remove_done'));
    }

    private function back(string $tab): RedirectResponse
    {
        return redirect()->route('orion.index', ['tab' => $tab]);
    }
}
