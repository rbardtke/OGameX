<?php

namespace Modules\Lifeform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Lifeform\Services\DiscoveryService;
use OGame\Exceptions\PlayerMessage;
use OGame\Http\Controllers\OGameController;
use OGame\Models\Planet\Coordinate;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use RuntimeException;

/**
 * Discovery missions sent from the galaxy view (the DNA icon of a position and the system's Discoveries button).
 */
class DiscoveryController extends OGameController
{
    /**
     * Send an Exploration Ship to one position (the DNA icon of the galaxy view).
     */
    public function discover(Request $request, PlayerService $player, DiscoveryService $discovery): JsonResponse
    {
        $target = new Coordinate((int)$request->input('galaxy'), (int)$request->input('system'), (int)$request->input('position'));
        $from = $player->planets->current();
        try {
            $discovery->send($player, $from, $target);
            $success = true;
            $message = __('t_ingame.galaxy.discovery_success');
        } catch (RuntimeException $e) {
            $success = false;
            $message = PlayerMessage::from($e);
        }

        return response()->json([
            'response' => [
                'success' => $success,
                'message' => $message,
                'coordinates' => ['galaxy' => $target->galaxy, 'system' => $target->system, 'position' => $target->position],
                'discovery' => $this->discoveryInfo($player, $discovery, $from, $target),
            ],
            'newAjaxToken' => csrf_token(),
        ]);
    }

    /**
     * Send Exploration Ships to every possible position of a system.
     */
    public function discoverSystem(Request $request, PlayerService $player, DiscoveryService $discovery): JsonResponse
    {
        $galaxy = (int)$request->input('galaxy');
        $system = (int)$request->input('system');
        $from = $player->planets->current();
        $sent = $discovery->unlocked($player) ? $discovery->sendSystem($player, $from, $galaxy, $system) : [];

        return response()->json([
            'response' => [
                'success' => $sent !== [],
                'message' => $sent !== [] ? __('t_ingame.galaxy.discovery_success') : __('t_ingame.galaxy.discovery_unavailable'),
                'shipsSent' => count($sent),
                'sentToCoordinates' => array_map(fn (int $p): array => ['galaxy' => $galaxy, 'system' => $system, 'position' => $p], $sent),
                'discovery' => $this->discoveryInfo($player, $discovery, $from, new Coordinate($galaxy, $system, 1)),
            ],
            'newAjaxToken' => csrf_token(),
        ]);
    }

    /**
     * @return array{canSendDiscovery: true|string, discoveryCount: string, galaxyHeader: array{LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT: string}}
     */
    private function discoveryInfo(PlayerService $player, DiscoveryService $discovery, PlanetService $from, Coordinate $target): array
    {
        $user = $player->getUser()->fresh() ?? $player->getUser();
        $allowance = $discovery->allowance($user);
        // Whether another position could still be explored (the target itself is then on cooldown).
        $canSend = match (true) {
            $allowance['used'] >= $allowance['total'] => (string)__('t_ingame.galaxy.discovery_none_left'),
            $player->getFleetSlotsInUse() >= $player->getFleetSlotsMax() => (string)__('t_ingame.galaxy.discovery_fleet_slots'),
            default => true,
        };

        return [
            'canSendDiscovery' => $canSend,
            'discoveryCount' => $discovery->counter($user),
            'galaxyHeader' => ['LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT' => __('t_ingame.galaxy.discoveries') . ': ' . $allowance['used'] . '/' . $allowance['total']],
        ];
    }
}
