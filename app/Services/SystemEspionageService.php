<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use RuntimeException;

/**
 * System espionage (Warriors alliance class, live item text): sends the chosen number of espionage probes to every
 * matching target of a system. Options as live describes them: which celestial bodies, the time since the last
 * espionage and the player's activity. Fleet slots and probes limit how many go out.
 */
class SystemEspionageService
{
    public function __construct(
        private FleetMissionService $fleetMissionService,
        private PlayerServiceFactory $playerServiceFactory,
    ) {
    }

    /**
     * Send probes; returns the coordinates sent to (galaxy, system, position, type).
     *
     * @param array{probes: int, bodies: string, hours: int, activity: string} $options bodies: planets, moons or both;
     *        hours: skip targets spied on within that many hours (0: none); activity: all, active or inactive.
     * @return array<int, array{galaxy: int, system: int, position: int, type: int}>
     */
    public function send(PlayerService $player, PlanetService $from, int $galaxy, int $system, array $options): array
    {
        if (!app(AllianceClassService::class)->isWarrior($player->getUser())) {
            throw new RuntimeException(__('t_ingame.galaxy.system_espionage_warriors'));
        }
        $probes = max(1, $options['probes']);
        $types = match ($options['bodies']) {
            'moons' => [PlanetType::Moon->value],
            'both' => [PlanetType::Planet->value, PlanetType::Moon->value],
            default => [PlanetType::Planet->value],
        };
        $since = $options['hours'] > 0 ? (int)Date::now()->timestamp - $options['hours'] * 3600 : null;

        $targets = Planet::query()->where('galaxy', $galaxy)->where('system', $system)->whereIn('planet_type', $types)
            ->where('user_id', '!=', $player->getId())->whereNotNull('user_id')->orderBy('planet')->orderBy('planet_type')->get();
        $sent = [];
        foreach ($targets as $target) {
            if ($player->getFleetSlotsInUse() >= $player->getFleetSlotsMax() || $from->getObjectAmount('espionage_probe') < $probes) {
                break;
            }
            $owner = $this->playerServiceFactory->make((int)$target->user_id, true);
            if ($owner->isAdminInGamePlay() || !$this->activityMatches($owner, $options['activity'])) {
                continue;
            }
            if ($since !== null && FleetMission::query()->where('user_id', $player->getId())->where('mission_type', 6)
                ->where('galaxy_to', $galaxy)->where('system_to', $system)->where('position_to', $target->planet)
                ->where('type_to', $target->planet_type)->where('time_departure', '>', $since)->exists()) {
                continue;
            }
            $units = new UnitCollection();
            $units->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), $probes);
            try {
                $this->fleetMissionService->createNewFromPlanet($from, new Coordinate($galaxy, $system, (int)$target->planet), PlanetType::from((int)$target->planet_type), 6, $units, new Resources(0, 0, 0, 0), 10);
                $sent[] = ['galaxy' => $galaxy, 'system' => $system, 'position' => (int)$target->planet, 'type' => (int)$target->planet_type];
            } catch (Exception) {
                // Not possible for this target (vacation, newbie protection, ...): try the next.
            }
        }

        return $sent;
    }

    private function activityMatches(PlayerService $owner, string $activity): bool
    {
        return match ($activity) {
            'inactive' => $owner->isInactive(),
            'active' => !$owner->isInactive(),
            default => true,
        };
    }
}
