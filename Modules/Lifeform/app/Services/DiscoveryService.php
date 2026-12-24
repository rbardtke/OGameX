<?php

namespace Modules\Lifeform\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Lifeform\GameConstants\DiscoveryConstants;
use OGame\GameConstants\UniverseConstants;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\PlanetLifeformLevel;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\DirectiveService;
use OGame\Services\FleetMissionService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;

/**
 * Sending lifeform discovery missions (see DiscoveryConstants).
 */
class DiscoveryService
{
    public function __construct(
        private FleetMissionService $fleetMissionService,
        private SettingsService $settingsService,
    ) {
    }

    /**
     * Whether the player has researched Intergalactic Envoys on any planet.
     */
    public function unlocked(PlayerService $player): bool
    {
        return PlanetLifeformLevel::query()->whereIn('planet_id', $player->planets->allIds())
            ->where('object_id', DiscoveryConstants::ENVOYS_ID)->where('level', '>', 0)->exists();
    }

    /**
     * Missions available in total (50 a day since the account was created) and sent.
     *
     * @return array{used: int, total: int}
     */
    public function allowance(User $user, int|null $now = null): array
    {
        $now ??= (int)Date::now()->timestamp;
        $created = $user->created_at === null ? $now : (int)$user->created_at->timestamp;
        $days = intdiv(max(0, $now - $created), 86400) + 1;

        return ['used' => (int)$user->discovery_missions_sent, 'total' => $days * DiscoveryConstants::MISSIONS_PER_DAY];
    }

    /**
     * The counter as the galaxy view shows it: "(used/total)".
     */
    public function counter(User $user): string
    {
        $allowance = $this->allowance($user);

        return '(' . $allowance['used'] . '/' . $allowance['total'] . ')';
    }

    /**
     * Whether a mission can go to a position (true) or why not.
     */
    public function status(PlayerService $player, PlanetService $from, Coordinate $target, int|null $now = null): true|string
    {
        $now ??= (int)Date::now()->timestamp;
        if (!$this->unlocked($player)) {
            return __('t_ingame.galaxy.discovery_locked');
        }
        if ($player->isInVacationMode()) {
            return __('You cannot send missions while in vacation mode!');
        }
        if ($target->position < 1 || $target->position > 15
            || $target->galaxy < UniverseConstants::MIN_GALAXY || $target->galaxy > $this->settingsService->numberOfGalaxies()
            || $target->system < UniverseConstants::MIN_SYSTEM || $target->system > $this->settingsService->numberOfSystems()) {
            return __('t_ingame.galaxy.discovery_unavailable');
        }
        $recent = FleetMission::query()->where('user_id', $player->getId())->where('mission_type', DiscoveryConstants::MISSION_TYPE)
            ->whereNull('parent_id')->where('galaxy_to', $target->galaxy)->where('system_to', $target->system)->where('position_to', $target->position)
            ->where('time_departure', '>', $now - DiscoveryConstants::POSITION_COOLDOWN)->orderByDesc('time_departure')->first();
        if ($recent !== null) {
            return (int)$recent->time_arrival > $now ? __('t_ingame.galaxy.discovery_underway') : __('t_ingame.galaxy.discovery_cooldown');
        }
        $allowance = $this->allowance($player->getUser(), $now);
        if ($allowance['used'] >= $allowance['total'] && resolve(ArtefactShopService::class)->bonusMissionsLeft($player->getUser(), $now) === 0) {
            return __('t_ingame.galaxy.discovery_none_left');
        }
        if ($player->getFleetSlotsInUse() >= $player->getFleetSlotsMax()) {
            return __('t_ingame.galaxy.discovery_fleet_slots');
        }
        if (!$from->hasResources($this->cost())) {
            return __('t_ingame.galaxy.discovery_resources');
        }

        return true;
    }

    /**
     * Send an Exploration Ship from a planet or moon to a position.
     */
    public function send(PlayerService $player, PlanetService $from, Coordinate $target, int|null $now = null): FleetMission
    {
        $now ??= (int)Date::now()->timestamp;
        $targetPlanet = Planet::query()->where('galaxy', $target->galaxy)->where('system', $target->system)->where('planet', $target->position)
            ->where('planet_type', PlanetType::Planet->value)->first();

        return DB::transaction(function () use ($player, $from, $target, $targetPlanet, $now): FleetMission {
            // Planets are locked before the player, as everywhere else: the one that pays, and the target, which saving
            // the mission locks as well (foreign key).
            Planet::query()->whereIn('id', array_filter([$from->getPlanetId(), $targetPlanet?->id]))->orderBy('id')->lockForUpdate()->get(['id']);
            $user = User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
            $from->reloadPlanet(true);
            // Checked with the player locked: another mission can have taken the position or the last fleet slot.
            $status = $this->status($player, $from, $target, $now);
            if ($status !== true) {
                throw new RuntimeException($status);
            }
            // During an Artefact Shop event the bonus missions are used first.
            $shop = resolve(ArtefactShopService::class);
            $bonus = $shop->bonusMissionsLeft($user, $now) > 0;
            $allowance = $this->allowance($user, $now);
            if (!$bonus && $allowance['used'] >= $allowance['total']) {
                throw new RuntimeException(__('t_ingame.galaxy.discovery_none_left'));
            }
            if (!$from->deductResourcesAtomic($this->cost())) {
                throw new RuntimeException(__('t_ingame.galaxy.discovery_resources'));
            }
            if ($bonus) {
                $shop->useBonusMission($user);
            } else {
                $user->discovery_missions_sent = (int)$user->discovery_missions_sent + 1;
            }
            $user->save();

            $mission = new FleetMission();
            $mission->user_id = $player->getId();
            $mission->mission_type = DiscoveryConstants::MISSION_TYPE;
            $mission->planet_id_from = $from->getPlanetId();
            $mission->type_from = $from->getPlanetType()->value;
            $mission->galaxy_from = $from->getPlanetCoordinates()->galaxy;
            $mission->system_from = $from->getPlanetCoordinates()->system;
            $mission->position_from = $from->getPlanetCoordinates()->position;
            $mission->planet_id_to = $targetPlanet?->id;
            $mission->type_to = PlanetType::Planet->value;
            $mission->galaxy_to = $target->galaxy;
            $mission->system_to = $target->system;
            $mission->position_to = $target->position;
            $mission->time_departure = $now;
            $mission->time_arrival = $now + $this->duration($player, $from, $target);
            $mission->discovery_bonus = $bonus;
            $mission->save();

            // Directives: a discovery mission sent.
            resolve(DirectiveService::class)->recordEvent($player->getId(), 'discovery_start');

            return $mission;
        });
    }

    /**
     * Send Exploration Ships to every position of a system that can take one; returns the positions sent to.
     *
     * @return array<int, int>
     */
    public function sendSystem(PlayerService $player, PlanetService $from, int $galaxy, int $system): array
    {
        $sent = [];
        for ($position = 1; $position <= 15; $position++) {
            $target = new Coordinate($galaxy, $system, $position);
            if ($this->status($player, $from, $target) !== true) {
                continue;
            }
            try {
                $this->send($player, $from, $target);
                $sent[] = $position;
            } catch (RuntimeException) {
                break;
            }
        }

        return $sent;
    }

    /**
     * One-way flight time: the usual fleet formula at 10,000 + 2,000 per Impulse Drive level, shortened by
     * Intergalactic Envoys.
     */
    public function duration(PlayerService $player, PlanetService $from, Coordinate $target): int
    {
        $speed = DiscoveryConstants::BASE_SPEED + DiscoveryConstants::SPEED_PER_IMPULSE_LEVEL * $player->getResearchLevel('impulse_drive');
        $distance = $this->fleetMissionService->calculateFleetMissionDistance($from, $target);
        $seconds = (3500 * sqrt($distance * 10 / $speed) + 10) / max(1, $this->settingsService->fleetSpeedPeaceful());
        $bonus = min(0.9, resolve(LifeformService::class)->sumResearchEffect($player, LifeformEffectType::ExplorationFlightSpeed));

        return max(1, (int)round($seconds * (1 - $bonus)));
    }

    private function cost(): Resources
    {
        return new Resources(DiscoveryConstants::COST['metal'], DiscoveryConstants::COST['crystal'], DiscoveryConstants::COST['deuterium'], 0);
    }
}
