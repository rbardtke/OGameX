<?php

namespace OGame\GameMissions;

use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\Facades\AppUtil;
use OGame\GameConstants\OrionConstants;
use OGame\GameMessages\AnomalyRewardArrived;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameMissions\Models\MissionPossibleStatus;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Anomaly;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use RuntimeException;

/**
 * Mission 20 "Anomaly Reward Delivery" (Orion, live id and name): the NPC transport that brings
 * collected anomaly rewards home. It starts at deep space [g:s:16] of the receiving body's system,
 * is shown as Large Cargos (ceil(resources / 25,000)) and takes about 20 minutes (live). The rewards
 * are credited on arrival with the "Anomaly reward arrived" message (live).
 *
 * It is created by AnomalyRewardService, never sent by a player: it cannot be dispatched or recalled,
 * takes no fleet slot, and its Large Cargos are NPC ships that do not join the receiving planet.
 */
class AnomalyRewardDeliveryMission extends GameMission
{
    protected static string $name = 'Anomaly Reward Delivery';
    protected static int $typeId = OrionConstants::MISSION_ANOMALY_REWARD_DELIVERY;
    protected static bool $hasReturnMission = false;
    protected static FleetSpeedType $fleetSpeedType = FleetSpeedType::peaceful;
    protected static FleetMissionStatus $friendlyStatus = FleetMissionStatus::Friendly;

    /**
     * Players cannot send this mission.
     */
    public function isMissionPossible(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units): MissionPossibleStatus
    {
        return new MissionPossibleStatus(false);
    }

    /**
     * @inheritdoc
     */
    protected function processArrival(FleetMission $mission): void
    {
        if ($mission->planet_id_to === null) {
            throw new RuntimeException('Anomaly Reward Delivery has no target planet.');
        }
        $destination = $this->planetServiceFactory->make($mission->planet_id_to, true);
        if ($destination === null) {
            throw new RuntimeException('Anomaly Reward Delivery target planet does not exist.');
        }
        $player = $destination->getPlayer();
        if ($player === null) {
            throw new RuntimeException('Anomaly Reward Delivery target planet has no owner.');
        }

        // The resources and the reward ships arrive; the Large Cargos are the NPC transport. That reward
        // ships come home with the transport is assumed.
        $resources = $this->fleetMissionService->getResources($mission);
        if ($resources->any()) {
            $destination->addResources($resources);
        }
        $ships = new UnitCollection();
        foreach ($mission->anomaly_reward_ships ?? [] as $machineName => $amount) {
            if ($amount > 0) {
                $ships->addUnit(ObjectService::getUnitObjectByMachineName($machineName), (int)$amount);
            }
        }
        if ($ships->getAmount() > 0) {
            $destination->addUnits($ships);
        }

        $anomaly = $mission->anomaly_id !== null ? Anomaly::find($mission->anomaly_id) : null;
        $anomalyCoordinates = $anomaly !== null
            ? $anomaly->getCoordinate()->asString()
            : $mission->galaxy_from . ':' . $mission->system_from . ':' . $mission->position_from;

        $this->messageService->sendSystemMessageToPlayer($player, AnomalyRewardArrived::class, [
            'anomaly' => '[coordinates]' . $anomalyCoordinates . '[/coordinates]',
            'planet' => '[planet]' . $mission->planet_id_to . '[/planet]',
            'metal' => (string)(int)$mission->metal,
            'crystal' => (string)(int)$mission->crystal,
            'deuterium' => (string)(int)$mission->deuterium,
            'ships' => $this->formatRewardShips($ships),
        ]);

        $mission->processed = 1;
        $mission->save();
    }

    /**
     * One "Ship: amount" line per reward ship type, after the resource lines; empty without ships.
     */
    private function formatRewardShips(UnitCollection $ships): string
    {
        $lines = '';
        foreach ($ships->units as $entry) {
            $lines .= "\n" . $entry->unitObject->title . ': ' . AppUtil::formatNumber($entry->amount);
        }

        return $lines;
    }

    /**
     * The transport has no return trip.
     */
    protected function processReturn(FleetMission $mission): void
    {
        $mission->processed = 1;
        $mission->save();
    }
}
