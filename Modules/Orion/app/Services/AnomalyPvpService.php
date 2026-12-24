<?php

namespace Modules\Orion\Services;

use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;

/**
 * Attacks on PvP anomalies.
 *
 * Live: on a PvP anomaly anyone may attack the fleets holding it; an attacker who destroys them all takes over the
 * anomaly's remaining waves, and an attack on a holding fleet shows only in the scanner tab, with no red alarm.
 *
 * How the takeover works here (the user's call, 2026-12-21): the attacking fleet flies home as after any attack;
 * the attacker then holds the anomaly and may send Anomaly Encounter fleets to it, and its remaining waves pay the
 * attacker. Waves already won stay with the player who won them, who collects (and pays the Lithium for) them.
 *
 * Assumed (not seen on live): an attack that finds no fleet holding fights nothing and changes nothing; the previous
 * holder's fleets still on their way turn back when they arrive; an attack on an anomaly gives no honour points.
 */
class AnomalyPvpService
{
    public function __construct(
        private AnomalyService $anomalyService,
        private AnomalyWaveService $waveService,
        private AnomalyBattleService $battleService,
        private PlayerServiceFactory $playerServiceFactory,
        private SettingsService $settings
    ) {
    }

    /**
     * Whether a fleet from $planet may attack the anomaly at $target: Orion is on, the anomaly is PvP and in
     * space, and someone else holds it.
     */
    public function canAttack(PlanetService $planet, Coordinate $target): bool
    {
        $playerId = $planet->getPlayer()?->getId();
        if ($playerId === null || !$this->settings->orionEnabled()) {
            return false;
        }

        $anomaly = $this->anomalyService->findInSpaceAt($target);

        return $anomaly !== null && $anomaly->pvp && $anomaly->getHolderId() !== $playerId;
    }

    /**
     * Resolve an Attack mission on an anomaly when it arrives.
     *
     * @return array{units: UnitCollection, cargo: Resources}
     */
    public function resolveAttack(FleetMission $attack): array
    {
        $owner = $this->playerServiceFactory->make($attack->user_id, true);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $owner]);
        $unchanged = ['units' => $fleetMissionService->getFleetUnits($attack), 'cargo' => $fleetMissionService->getResources($attack)];
        // Removed, deleted or impossible to settle: the fleet flies home. Read without a lock, because the caller may
        // already hold planets, which come after the anomaly.
        $settling = $this->waveService->isSettling($attack);
        if (!$settling && !$this->waveService->isSettledHere($attack->anomaly_id)) {
            return $unchanged;
        }

        /** @var array{units: UnitCollection, cargo: Resources} $outcome */
        $outcome = DB::transaction(function () use ($attack, $unchanged, $settling) {
            $anomaly = Anomaly::where('id', $attack->anomaly_id)->lockForUpdate()->first();
            if ($anomaly === null || $anomaly->removed_at !== null || $attack->time_arrival > $anomaly->last_wave_at) {
                return $unchanged;
            }

            // What happened at the anomaly before the attack arrived (waves, earlier attacks) is settled first;
            // processDueWaves() already did that when it is what processes this attack.
            if (!$settling) {
                $this->waveService->processDueWaves($anomaly->id, $attack);
                $this->waveService->reload($anomaly);
            }
            if (!$anomaly->pvp || $anomaly->getHolderId() === $attack->user_id) {
                return $unchanged;
            }

            $holders = $this->waveService->getHoldingFleets($anomaly, $attack->time_arrival)
                ->filter(fn (FleetMission $fleet): bool => $this->hasShips($fleet))
                ->values();
            if ($holders->isEmpty()) {
                return $unchanged;
            }

            $fight = $this->battleService->fightAttack($anomaly, $attack, $holders);

            // All holding fleets destroyed and the attacker still there: the attacker takes the anomaly over.
            if ($fight['result']->defenderUnitsResult->getAmount() === 0 && $fight['units']->getAmount() > 0) {
                $this->takeOver($anomaly, $attack->user_id, $attack->time_arrival);
            }

            return ['units' => $fight['units'], 'cargo' => $fight['cargo']];
        });

        return $outcome;
    }

    /**
     * The attacker holds the anomaly from now on. The previous holder's fleets still flying there turn back when
     * they arrive (assumed). The caller holds the anomaly row lock.
     */
    private function takeOver(Anomaly $anomaly, int $attackerId, int $time): void
    {
        $previous = $anomaly->getHolderId();
        $anomaly->holder_user_id = $attackerId === $anomaly->user_id ? null : $attackerId;
        $anomaly->save();

        $missions = FleetMission::where('anomaly_id', $anomaly->id)
            ->where('mission_type', OrionConstants::MISSION_ANOMALY_ENCOUNTER)
            ->where('user_id', $previous)
            ->whereNull('parent_id')
            ->where('processed', 0)
            ->where('canceled', 0)
            ->where('time_arrival', '>', $time)
            ->lockForUpdate()
            ->get();
        foreach ($missions as $mission) {
            $physicalArrival = $mission->time_arrival - (int)($mission->time_holding ?? 0);
            $newArrival = max($physicalArrival, $time);
            $mission->time_holding = $newArrival - $physicalArrival;
            $mission->time_arrival = $newArrival;
            $mission->save();
        }
    }

    private function hasShips(FleetMission $fleet): bool
    {
        $owner = $this->playerServiceFactory->make($fleet->user_id, true);

        return resolve(FleetMissionService::class, ['player' => $owner])->getFleetUnits($fleet)->getAmount() > 0;
    }
}
