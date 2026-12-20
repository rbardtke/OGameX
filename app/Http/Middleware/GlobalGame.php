<?php

namespace OGame\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OGame\Contracts\Orion;
use OGame\Factories\PlanetServiceFactory;
use OGame\Services\BuildingQueueService;
use OGame\Services\DarkMatterService;
use OGame\Services\FleetMissionService;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use OGame\Services\UniverseRewardsService;
use Throwable;

class GlobalGame
{
    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     * @throws Throwable
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (Auth::check()) {
            $user = $request->user();
            if ($user === null) {
                return $next($request);
            }

            // Load current player and make it available as a request singleton via PlayerService.
            $player = resolve(PlayerService::class, ['player_id' => $user->id]);

            /** @var PlayerService $player */
            app()->instance(PlayerService::class, $player);

            // Check if current planet change querystring parameter exists, if so, change current planet.
            if (!empty($request->query('cp'))) {
                $player->setCurrentPlanetId((int)$request->query('cp'));
            }

            // Update player.
            $player->update();

            // Universe Rewards "Log in": once per event day and session.
            $rewards = resolve(UniverseRewardsService::class);
            if ($rewards->isActive() && $request->hasSession()) {
                $mark = $rewards->config()['event_id'] . '-' . $rewards->day();
                if ($request->session()->get('universe_rewards_login') !== $mark) {
                    $rewards->track($player->getId(), 'login');
                    $request->session()->put('universe_rewards_login', $mark);
                }
            }

            // Update current planet of player.
            // TODO: due to how planet update locking works, in the "load player" call above
            // the player object and all of its planets are loaded for the first time. Then here
            // in the update call we retrieve the current planet again to ensure we have the latest data.
            // This update mechanism could be improved by calling it directly in the place when the player and
            // planet objects are loaded for the first time. This would save one select call to the database.
            // So it's not a big deal, but it's a small performance improvement that could be done.
            $player->planets->current()->update();

            // Orion: settle the player's anomaly waves that are due. This runs before the fleet missions,
            // because a wave is decided by the fleets holding the anomaly at its arrival time.
            resolve(Orion::class)->processDueWavesForUser($player->getId());

            // Update all fleet missions of player that are associated with any of the player's planets.
            $player->updateFleetMissions();

            // Process any due planet moves.
            $planetMoveService = resolve(PlanetMoveService::class);
            $planetMoveService->processDueMoves(
                resolve(PlanetServiceFactory::class),
                resolve(DarkMatterService::class),
                resolve(SettingsService::class),
                resolve(BuildingQueueService::class),
                resolve(ResearchQueueService::class),
                resolve(UnitQueueService::class),
                resolve(FleetMissionService::class),
            );

            // Share planet_move_in_progress for all views.
            $activeMove = $planetMoveService->getActiveMoveForPlanet($player->planets->current());
            view()->share('planet_move_in_progress', $activeMove !== null);
        }

        return $next($request);
    }
}
