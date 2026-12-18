<?php

namespace OGame\Http\Controllers;

use Cache;
use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Enums\LifeformQueueKind;
use OGame\Facades\AppUtil;
use OGame\GameConstants\ItemConstants;
use OGame\Models\Highscore;
use OGame\Models\OrionBooster;
use OGame\Models\User;
use OGame\Services\BuildingQueueService;
use OGame\Services\FleetMissionService;
use OGame\Services\HighscoreService;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use OGame\Services\LifeformQueueService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\UnitQueueService;
use OGame\Services\WreckFieldService;

class OverviewController extends OGameController
{
    /**
     * Shows the overview index page
     *
     * @param PlayerService $player
     * @param BuildingQueueService $building_queue
     * @param ResearchQueueService $research_queue
     * @param UnitQueueService $unit_queue
     * @return View
     * @throws Exception
     */
    public function index(PlayerService $player, BuildingQueueService $building_queue, ResearchQueueService $research_queue, UnitQueueService $unit_queue, WreckFieldService $wreckFieldService, PlanetMoveService $planetMoveService, FleetMissionService $fleetMissionService): View
    {
        $this->setBodyId('overview');

        $planet = $player->planets->current();

        // Parse building queue for this planet
        $build_full_queue = $building_queue->retrieveQueue($planet);
        $build_active = $build_full_queue->getCurrentlyBuildingFromQueue();
        $build_queue = $build_full_queue->getQueuedFromQueue();

        // Parse research queue for this planet
        $researchQueueService = $research_queue;
        $research_full_queue = $research_queue->retrieveQueue($planet);
        $research_active = $research_full_queue->getCurrentlyBuildingFromQueue();
        $research_queue = $research_full_queue->getQueuedFromQueue();

        // Parse ship queue for this planet.
        $ship_full_queue = $unit_queue->retrieveQueue($planet);
        $ship_active = $ship_full_queue->getCurrentlyBuildingFromQueue();
        $ship_queue = $ship_full_queue->getQueuedFromQueue();

        // Get total time of all items in queue
        $ship_queue_time_end = $unit_queue->retrieveQueueTimeEnd($planet);
        $ship_queue_time_countdown = 0;
        if ($ship_queue_time_end > 0) {
            $ship_queue_time_countdown = $ship_queue_time_end - (int)Date::now()->timestamp;
        }

        $planet = $player->planets->current();

        // Check for wreck field on current planet - show icon for active, blocked, or repairing wreck fields
        $wreckField = $wreckFieldService->getWreckFieldForCurrentPlanet($planet);
        $showWreckFieldIcon = false;
        if ($wreckField && !$wreckField['is_completed']) {
            // Show icon if active, repairing, or blocked
            $showWreckFieldIcon = true;
        }

        // Check if this planet has a moon or a planet on the same coordinates.
        // The other_planet is used for rendering the switch link to the other planet.
        $has_moon = $planet->hasMoon();
        $has_planet = $planet->hasPlanet();
        $other_planet = null;
        if ($has_moon) {
            $other_planet = $planet->moon();
        } elseif ($has_planet) {
            $other_planet = $planet->planet();
        }

        $highscoreService = resolve(HighscoreService::class);

        $user_rank = Cache::remember(sprintf('player-rank-%d', $player->getId()), now()->addMinutes(5), function () use ($highscoreService, $player) {
            return $highscoreService->getHighscorePlayerRank($player);
        });

        $max_ranks = Cache::remember('highscore-player-count', now()->addMinutes(5), function () {
            return Highscore::query()->validRanks()->count();
        });

        $user_score =  Cache::remember(sprintf('player-score-%d', $player->getId()), now()->addMinutes(5), function () use ($player) {
            return AppUtil::formatNumber(Highscore::where('player_id', $player->getId())->first()->general ?? 0);
        });

        // Get active planet move for countdown display.
        $activeMove = $planetMoveService->getActiveMoveForPlanet($planet);
        $planetMoveCountdown = $activeMove !== null ? max(0, $activeMove->time_arrive - time()) : 0;
        $planetMoveTarget = $activeMove !== null ? $activeMove->target_galaxy . ':' . $activeMove->target_system . ':' . $activeMove->target_position : '';
        $planetMoveBlockers = $activeMove !== null
            ? $planetMoveService->getBlockingReasons($planet, $building_queue, $researchQueueService, $unit_queue, $fleetMissionService)
            : [];

        $planetMoveCooldown = $activeMove === null
            ? $planetMoveService->getCooldownSecondsForPlanet($planet)
            : 0;

        // Lifeform building and research boxes (only when lifeforms are enabled, planets only).
        $lifeformBoxes = null;
        $lifeformService = resolve(LifeformService::class);
        if ($lifeformService->isEnabled() && $lifeformService->canHaveLifeform($planet)) {
            $lifeformQueueService = resolve(LifeformQueueService::class);
            $lifeformBoxes = [];
            foreach ([LifeformQueueKind::Building, LifeformQueueKind::Research] as $kind) {
                $item = $lifeformQueueService->getCurrentItem($planet, $kind);
                $lifeformBoxes[$kind->value] = $item === null ? null : [
                    'title' => ObjectService::getLifeformObjectById($item->object_id)->title,
                    'level' => $item->object_level_target,
                    'remaining' => max(0, $item->time_end - (int)Date::now()->timestamp),
                ];
            }
        }

        return view('ingame.overview.index')->with([
            'active_items' => $this->activeItems($player, $planet->getPlanetId()),
            'lifeform_boxes' => $lifeformBoxes,
            'header_filename' => $planet->isMoon() ? 'moon/' . $planet->getPlanetImageType() : $planet->getPlanetBiomeType(),
            'planet_name' => $planet->getPlanetName(),
            'planet_diameter' => $planet->getPlanetDiameter(),
            'planet_temp_min' => $planet->getPlanetTempMin(),
            'planet_temp_max' => $planet->getPlanetTempMax(),
            'planet_coordinates' => $planet->getPlanetCoordinates()->asString(),
            'planet_galaxy' => $planet->getPlanetCoordinates()->galaxy,
            'planet_system' => $planet->getPlanetCoordinates()->system,
            'planet_position' => $planet->getPlanetCoordinates()->position,
            'user_points' => $user_score,
            'user_rank' => $user_rank,
            'max_rank' => $max_ranks,
            'user_honor_points' => AppUtil::formatNumber((int)User::whereKey($player->getId())->value('honour_points')),
            'build_active' => $build_active,
            'building_count' => $player->planets->current()->getBuildingCount(),
            'max_building_count' => $player->planets->current()->getPlanetFieldMax(),
            'build_queue' => $build_queue,
            'research_active' => $research_active,
            'research_queue' => $research_queue,
            'ship_active' => $ship_active,
            'ship_queue' => $ship_queue,
            'ship_queue_time_countdown' => $ship_queue_time_countdown,
            'has_moon' => $has_moon,
            'has_planet' => $has_planet,
            'other_planet' => $other_planet,
            'wreck_field' => $wreckField,
            'show_wreck_field_icon' => $showWreckFieldIcon,
            'planet_move' => $activeMove,
            'planet_move_countdown' => $planetMoveCountdown,
            'planet_move_target' => $planetMoveTarget,
            'planet_move_blockers' => $planetMoveBlockers,
            'planet_move_cooldown' => $planetMoveCooldown,
        ]);
    }

    /**
     * The items running for this planet and the account, for the buff bar: picture, rarity, tooltip and the share of
     * their time already used.
     *
     * @return array<int, array{image: string, rarity: string, tooltip: string, used: int}>
     */
    private function activeItems(PlayerService $player, int $planetId): array
    {
        $items = resolve(ItemService::class);
        $now = (int)Date::now()->timestamp;
        $rows = [];
        $add = function (string $ref, int $activatedAt, int $expiresAt) use (&$rows, $items, $now): void {
            if (!$items->exists($ref)) {
                return;
            }
            $item = $items->get($ref);
            $total = max(1, $expiresAt - $activatedAt);
            $rows[] = [
                'image' => $items->pictures($ref)[0],
                'rarity' => $item['rarity'],
                'tooltip' => $item['title'] . '|' . e($item['description']) . '<br /><br />'
                    . e((string)__('t_items.activation.time_left', ['time' => AppUtil::formatTimeDuration(max(0, $expiresAt - $now))])),
                'used' => (int)min(100, max(0, round(($now - $activatedAt) * 100 / $total))),
            ];
        };
        foreach (resolve(ItemActivationService::class)->running($player->getId()) as $activation) {
            if ($activation->planet_id === null || $activation->planet_id === $planetId) {
                $add($activation->item_ref, $activation->activated_at, (int)$activation->expires_at);
            }
        }
        foreach (OrionBooster::query()->where('user_id', $player->getId())->where('expires_at', '>', $now)->get() as $booster) {
            $days = intdiv($booster->expires_at - $booster->activated_at, 86400);
            $refs = array_keys(array_filter(ItemConstants::ITEMS, fn (array $item): bool => $item['type'] === $booster->item));
            $match = array_values(array_filter($refs, fn (string $ref): bool => intdiv((int)ItemConstants::ITEMS[$ref]['duration'], 86400) === $days));
            $ref = $match[0] ?? $refs[0] ?? null;
            if ($ref !== null) {
                $add($ref, $booster->activated_at, $booster->expires_at);
            }
        }

        return $rows;
    }
}
