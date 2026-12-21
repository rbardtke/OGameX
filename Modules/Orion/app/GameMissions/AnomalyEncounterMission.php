<?php

namespace Modules\Orion\GameMissions;

use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveService;
use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameMissions\Models\MissionPossibleStatus;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Services\DirectiveService;
use OGame\Services\PlanetService;
use RuntimeException;

/**
 * Mission 14 "Anomaly Encounter" (Orion, live id and name): a fleet flies to an anomaly (a deep space
 * target, type 4, at a normal position), holds it until the anomaly's last wave and comes back.
 *
 * - Only the owner of the anomaly can send fleets to it (PvE; the "first to arrive" rule and co-op
 *   are not implemented).
 * - Like ACS Defend, time_arrival includes the holding time: the fleet is Inbound until
 *   time_arrival - time_holding, Holding until time_arrival, then Returning (live states).
 * - There is no holding time to choose (live): the fleet holds until the anomaly's last wave and then
 *   returns by itself. The wave schedule is fixed when the anomaly appears, so the hold is set when the
 *   fleet is sent. A holding time sent with the dispatch is ignored, and the hold costs no fuel
 *   (assumed: live shows no holding time for this mission).
 * - The fleet can be recalled at any time (live); the waves it held so far are settled first.
 * - The waves themselves are settled by AnomalyWaveService. On combat types any ship may hold; each
 *   wave fights the holding fleets (AnomalyBattleService) and their losses are permanent.
 */
class AnomalyEncounterMission extends GameMission
{
    protected static string $name = 'Anomaly Encounter';
    protected static int $typeId = OrionConstants::MISSION_ANOMALY_ENCOUNTER;
    protected static bool $hasReturnMission = true;
    // Assumed: the holding fleet speed, like ACS Defend.
    protected static FleetSpeedType $fleetSpeedType = FleetSpeedType::holding;
    protected static FleetMissionStatus $friendlyStatus = FleetMissionStatus::Friendly;
    protected static bool $allowsEmptyTarget = true;
    protected static bool $holdingIncludedInArrival = true;
    protected static bool $holdsUntilTargetEnds = true;

    /**
     * @inheritdoc
     */
    public function isMissionPossible(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units): MissionPossibleStatus
    {
        $parentCheck = parent::isMissionPossible($planet, $targetCoordinate, $targetType, $units);
        if (!$parentCheck->possible) {
            return $parentCheck;
        }

        if (!$this->settings->orionEnabled() || $targetType !== PlanetType::DeepSpace) {
            return new MissionPossibleStatus(false);
        }

        $anomaly = $this->findTargetAnomaly($planet, $targetCoordinate);
        if ($anomaly === null) {
            return new MissionPossibleStatus(false);
        }

        return new MissionPossibleStatus(true);
    }

    /**
     * The fleet holds until the anomaly's last wave, whatever holding time was sent.
     */
    protected function getHoldingSeconds(int $holdingHours, int $physicalArrival, Coordinate $targetCoordinate, PlanetService $planet): int
    {
        $anomaly = $this->findTargetAnomaly($planet, $targetCoordinate);
        if ($anomaly === null) {
            return 0;
        }

        return max(0, $anomaly->last_wave_at - $physicalArrival);
    }

    /**
     * Link the mission to the anomaly it flies to.
     */
    protected function prepareMission(FleetMission $mission, PlanetService $planet, Coordinate $targetCoordinate): void
    {
        $anomaly = $this->findTargetAnomaly($planet, $targetCoordinate);
        $mission->anomaly_id = $anomaly?->id;

        // Directives: a fleet sent on an Orion mission (on PvP: joining a PvP mission).
        resolve(DirectiveService::class)->recordEvent($mission->user_id, 'orion_send');
        if ($anomaly?->pvp) {
            resolve(DirectiveService::class)->recordEvent($mission->user_id, 'orion_pvp');
        }
    }

    /**
     * Recall: the waves the fleet held so far are settled first, before the recall changes its holding time,
     * because a wave is decided by the fleets holding at its arrival.
     */
    public function cancel(FleetMission $mission): void
    {
        if ($mission->anomaly_id !== null) {
            resolve(AnomalyWaveService::class)->processDueWaves($mission->anomaly_id);
            $mission->refresh();
        }

        parent::cancel($mission);
    }

    /**
     * @inheritdoc
     */
    protected function processArrival(FleetMission $mission): void
    {
        // The waves this fleet held decide what comes back (a combat wave destroys ships), so they are
        // settled first. They are settled outside this lock (on the owner's requests before the fleets,
        // and by the scheduler); until then the fleet waits, which avoids locking the anomaly here.
        if ($mission->anomaly_id !== null && AnomalyWave::where('anomaly_id', $mission->anomaly_id)
            ->where('processed', false)
            ->where('arrives_at', '<=', $mission->time_arrival)
            ->exists()) {
            return;
        }
        // So are PvP attacks on the holders that arrived before the hold ended.
        if ($mission->anomaly_id !== null && resolve(AnomalyWaveService::class)->pendingAttacks($mission->anomaly_id)
            ->where('time_arrival', '<=', $mission->time_arrival)
            ->exists()) {
            return;
        }

        // Called when the holding time is over: the fleet returns with what it took along.
        $this->startReturn($mission, $this->fleetMissionService->getResources($mission), $this->fleetMissionService->getFleetUnits($mission));

        $mission->processed = 1;
        $mission->save();
    }

    /**
     * @inheritdoc
     */
    protected function processReturn(FleetMission $mission): void
    {
        if ($mission->planet_id_to === null) {
            throw new RuntimeException('Anomaly Encounter return mission has no target planet.');
        }
        $destination = $this->planetServiceFactory->make($mission->planet_id_to, true);
        if ($destination === null) {
            throw new RuntimeException('Anomaly Encounter return mission target planet does not exist.');
        }
        $player = $destination->getPlayer();
        if ($player === null) {
            throw new RuntimeException('Anomaly Encounter return mission target planet has no owner.');
        }

        $destination->addUnits($this->fleetMissionService->getFleetUnits($mission));

        $resources = $this->fleetMissionService->getResources($mission);
        if ($resources->any()) {
            $destination->addResources($resources);
        }

        $this->sendFleetReturnMessage($mission, $player);

        $mission->processed = 1;
        $mission->save();
    }

    /**
     * The anomaly in space at the target that the sender holds (their own, or one taken over on PvP), if any.
     */
    private function findTargetAnomaly(PlanetService $planet, Coordinate $targetCoordinate): Anomaly|null
    {
        $userId = $planet->getPlayer()?->getId();
        if ($userId === null) {
            return null;
        }

        // Not removed and its last wave not passed.
        $anomaly = resolve(AnomalyService::class)->findHeldInSpaceAt($userId, $targetCoordinate);

        return $anomaly;
    }
}
