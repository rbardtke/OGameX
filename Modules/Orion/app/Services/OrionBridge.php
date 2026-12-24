<?php

namespace Modules\Orion\Services;

use Illuminate\Support\Facades\Date;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\OrionBooster;
use OGame\Contracts\Orion;
use OGame\Facades\AppUtil;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

/**
 * The Orion contract backed by the Orion services (LithiumService, LithiumConversionService, ControlCentreService,
 * AnomalyService, AnomalyScannerService, AnomalyWaveService, OrionBoosterService). Every method returns what the
 * core code it replaces returned before; gating is copied per method from that code.
 *
 * Stateless: the services are resolved per call, as core resolved them before (none of them is a container
 * singleton; the only Orion state outside the database is LithiumConversionService's static settling switch).
 *
 * Bound by the module's OrionServiceProvider while the Orion module is enabled; otherwise core falls back to
 * NullOrion.
 */
class OrionBridge implements Orion
{
    public function enabled(): bool
    {
        // The module's on/off is Orion's on/off: bound only while the Orion module is enabled.
        return true;
    }

    public function objectConditionsMet(GameObject $object, PlanetService $planet): bool
    {
        // As the Orion branch of ObjectService::objectOrionConditionsMet() did.
        if (!$this->enabled()) {
            return false;
        }

        if (ObjectService::isControlCentreObject($object->machine_name)) {
            $player = $planet->getPlayer();
            if ($player === null) {
                return false;
            }

            return resolve(ControlCentreService::class)->isUnlocked($player->getUser(), $object->machine_name);
        }

        return true;
    }

    public function getFixedConstructionTime(string $machine_name): int|null
    {
        // As PlanetService did: Control Centre levels build (and are torn down) in 1 second (live). Not gated.
        return ObjectService::isControlCentreObject($machine_name) ? OrionConstants::CONTROL_CENTRE_BUILD_TIME_SECONDS : null;
    }

    public function getFacilitiesObjects(): array
    {
        // As FacilitiesController::index() did: the scanner is listed on planets while Orion is enabled.
        return $this->enabled() ? [OrionConstants::IAS_MACHINE_NAME] : [];
    }

    public function settleConversion(PlanetService $planet, float $hours, Resources $add_resources): void
    {
        resolve(LithiumConversionService::class)->settle($planet, $hours, $add_resources);
    }

    public function creditFoodConversion(PlanetService $planet, float $converted): void
    {
        resolve(LithiumConversionService::class)->creditFoodConversion($planet, $converted);
    }

    public function getResourceDrainPerHour(PlanetService $planet): float
    {
        return resolve(LithiumConversionService::class)->getResourceDrainPerHour($planet);
    }

    public function getFoodDrainPerHour(PlanetService $planet): float
    {
        return resolve(LithiumConversionService::class)->getFoodDrainPerHour($planet);
    }

    public function settleAllPlanets(PlayerService $player): void
    {
        resolve(LithiumConversionService::class)->settleAllPlanets($player);
    }

    public function suspendSettling(bool $suspended): void
    {
        LithiumConversionService::suspendSettling($suspended);
    }

    public function creditLithiumIgnoringCap(User $user, int $amount): void
    {
        resolve(LithiumService::class)->creditIgnoringCap($user, $amount);
    }

    public function processDueWavesForUser(int $userId): void
    {
        resolve(AnomalyRewardService::class)->redirectLostDeliveries($userId);
        resolve(AnomalyWaveService::class)->processDueForUser($userId);
    }

    public function getGalaxyAnomalies(int $galaxy, int $system, PlayerService $player): array
    {
        // As GalaxyController::getOrionAnomalies() did.
        if (!$this->enabled()) {
            return [];
        }

        $anomalies = [];
        foreach (resolve(AnomalyService::class)->getInSpaceInSystem($galaxy, $system) as $anomaly) {
            $own = $anomaly->user_id === $player->getId();
            $holds = $anomaly->getHolderId() === $player->getId();
            $coordinates = ['galaxy' => $anomaly->galaxy, 'system' => $anomaly->system, 'position' => $anomaly->position, 'type' => PlanetType::DeepSpace->value];
            $wavesLeft = $anomaly->waveRows()->where('processed', false)->count();
            $anomalies[] = [
                'position' => $anomaly->position,
                'name' => __('t_orion.galaxy_anomaly'),
                'level' => $anomaly->level,
                'title' => $anomaly->getTypeName(),
                'stars' => $anomaly->stars,
                'pvp' => (bool)$anomaly->pvp,
                'waves' => $anomaly->waves,
                'wavesLeft' => $wavesLeft,
                'owner' => User::where('id', $anomaly->user_id)->value('username') ?? '',
                // After a PvP takeover: who holds it now.
                'holder' => $anomaly->holder_user_id !== null ? (User::where('id', $anomaly->holder_user_id)->value('username') ?? '') : null,
                // Listed rewards for the owner (Control Centre and class bonus as the owner has them).
                'rewards' => $own ? $this->formatAnomalyRewards($player, $anomaly) : null,
                'own' => $own,
                // The fleet page on the anomaly with Anomaly Encounter, as Reinforce Mission.
                'sendFleetLink' => $holds ? route('fleet.index', $coordinates + ['mission' => OrionConstants::MISSION_ANOMALY_ENCOUNTER]) : null,
                'sendFleetLabel' => __('t_orion.send_fleet'),
                // PvP: anyone but the holder may attack the fleets holding it.
                'attackLink' => $anomaly->pvp && !$holds ? route('fleet.index', $coordinates + ['mission' => OrionConstants::MISSION_ATTACK]) : null,
                'attackLabel' => __('t_orion.attack_holders'),
            ];
        }

        return $anomalies;
    }

    public function getExtraPlanetFields(PlanetService $planet): int
    {
        if (!$this->enabled() || !$planet->isPlanet() || !resolve(SettingsService::class)->orionIasExtraFields()) {
            return 0;
        }

        return OrionConstants::IAS_EXTRA_PLANET_FIELDS;
    }

    public function canAttackAnomalyAt(PlanetService $planet, Coordinate $target): bool
    {
        return resolve(AnomalyPvpService::class)->canAttack($planet, $target);
    }

    public function getAnomalyIdAt(Coordinate $target): int|null
    {
        if (!$this->enabled()) {
            return null;
        }

        return resolve(AnomalyService::class)->findInSpaceAt($target)?->id;
    }

    public function getAnomalyNameAt(Coordinate $target): string|null
    {
        if (!$this->enabled()) {
            return null;
        }

        return resolve(AnomalyService::class)->findInSpaceAt($target)?->getTypeName();
    }

    /**
     * Whether an attack that arrived at an anomaly waits until the anomaly is settled (the waves and attacks there in
     * the order they arrived), instead of being fought with its owner's other fleets.
     */
    public function settlesAnomalyAttackLater(FleetMission $mission): bool
    {
        return resolve(AnomalyWaveService::class)->settlesAttackLater($mission);
    }

    public function resolveAnomalyAttack(FleetMission $mission): array
    {
        return resolve(AnomalyPvpService::class)->resolveAttack($mission);
    }

    public function getAnomalyLastWaveAt(int $galaxy, int $system, int $position): int|null
    {
        // As FleetController::index() did (its orionEnabled() check included).
        if (!$this->enabled()) {
            return null;
        }

        $now = (int)Date::now()->timestamp;
        $anomaly = Anomaly::where('galaxy', $galaxy)->where('system', $system)
            ->where('position', $position)->whereNull('removed_at')
            ->where('last_wave_at', '>', $now)->orderByDesc('id')->first();

        return $anomaly?->last_wave_at;
    }

    public function getRunningBoosters(int $userId): array
    {
        $now = (int)Date::now()->timestamp;
        $boosters = [];
        foreach (OrionBooster::query()->where('user_id', $userId)->where('expires_at', '>', $now)->get() as $booster) {
            $boosters[] = [
                'item' => $booster->item,
                'activated_at' => $booster->activated_at,
                'expires_at' => $booster->expires_at,
            ];
        }

        return $boosters;
    }

    public function getSimulatorWaves(PlayerService $player): array
    {
        $now = (int)Date::now()->timestamp;
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $player]);
        $waves = [];
        foreach (resolve(AnomalyService::class)->getMissionAnomalies($player->getId()) as $anomaly) {
            // Only the anomalies the player holds: their waves fight the player's fleets.
            if ($anomaly->getHolderId() !== $player->getId()) {
                continue;
            }
            // The player's own Anomaly Encounter fleets on their way out or holding there (not returning).
            $fleet = new UnitCollection();
            $missions = FleetMission::where('anomaly_id', $anomaly->id)->where('user_id', $player->getId())
                ->where('mission_type', OrionConstants::MISSION_ANOMALY_ENCOUNTER)->whereNull('parent_id')
                ->where('processed', 0)->where('canceled', 0)->get();
            foreach ($missions as $mission) {
                $fleet->addCollection($fleetMissionService->getFleetUnits($mission));
            }

            // The waves still to come, as the Missions page lists them (incoming and upcoming).
            foreach ($anomaly->waveRows()->get() as $wave) {
                if ($wave->processed || $wave->arrives_at <= $now || $wave->npc_fleet === null) {
                    continue;
                }
                $waves[] = [
                    'anomaly_id' => $anomaly->id,
                    'wave' => $wave->wave,
                    'waves' => $anomaly->waves,
                    'coordinates' => $anomaly->getCoordinate()->asString(),
                    'arrives_at' => $wave->arrives_at,
                    'units' => array_map('intval', $wave->npc_fleet['units']),
                    'weapon' => (int)$wave->npc_fleet['weapon'],
                    'shield' => (int)$wave->npc_fleet['shield'],
                    'armor' => (int)$wave->npc_fleet['armor'],
                    'fleet' => $fleet->toArray(),
                ];
            }
        }

        return $waves;
    }

    /**
     * Listed anomaly rewards as text for the galaxy tooltip, e.g. "Crystal ≈43,016,882". Was
     * GalaxyController::formatAnomalyRewards().
     */
    private function formatAnomalyRewards(PlayerService $player, Anomaly $anomaly): string
    {
        $scanner = resolve(AnomalyScannerService::class);
        $rewards = $scanner->getShownRewards($player, $anomaly->getPossibleRewards(), (bool)$anomaly->pvp);

        $parts = [];
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            if ($rewards->{$resource}->get() > 0) {
                $parts[] = __('t_orion.' . $resource) . ' ≈' . AppUtil::formatNumber($rewards->{$resource}->get());
            }
        }

        $waveFleets = [];
        foreach ($anomaly->waveRows()->get() as $wave) {
            if ($wave->npc_fleet !== null) {
                $waveFleets[$wave->wave] = $wave->npc_fleet;
            }
        }
        $ships = $scanner->getShownShipRange($player->getId(), $waveFleets, (float)$anomaly->ship_share);
        if ($ships !== null) {
            $parts[] = __('t_orion.random_ships', ['min' => AppUtil::formatNumber($ships['min']), 'max' => AppUtil::formatNumber($ships['max'])]);
        }

        return implode(', ', $parts);
    }
}
