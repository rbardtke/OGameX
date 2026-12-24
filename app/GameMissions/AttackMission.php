<?php

namespace OGame\GameMissions;

use OGame\Contracts\Lifeforms;
use OGame\Contracts\Orion;
use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\GameMessages\BattleReport as BattleReportMessage;
use OGame\GameMessages\DebrisFieldHarvest;
use OGame\GameMessages\FleetLostContact;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameMissions\BattleEngine\BattleEngine;
use OGame\GameMissions\BattleEngine\Models\BattleResult;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameMissions\BattleEngine\Services\LootService;
use OGame\GameMissions\Models\MissionPossibleStatus;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\DebrisFieldService;
use OGame\Services\DirectiveService;
use OGame\Services\HonourService;
use OGame\Services\MilitaryStatisticsService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\UniverseRewardsService;
use OGame\Services\WreckFieldService;
use RuntimeException;
use Throwable;

class AttackMission extends GameMission
{
    protected static string $name = 'Attack';
    protected static int $typeId = 1;
    protected static bool $hasReturnMission = true;
    protected static bool $blockedByServerAttackBlock = true;
    protected static FleetSpeedType $fleetSpeedType = FleetSpeedType::war;
    protected static FleetMissionStatus $friendlyStatus = FleetMissionStatus::Hostile;

    /**
     * @inheritdoc
     */
    public function isMissionPossible(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units): MissionPossibleStatus
    {
        $parentCheck = parent::isMissionPossible($planet, $targetCoordinate, $targetType, $units);
        if (!$parentCheck->possible) {
            return $parentCheck;
        }

        // Deep space: the fleets holding a PvP anomaly (Orion) can be attacked.
        if ($targetType === PlanetType::DeepSpace) {
            return new MissionPossibleStatus(resolve(Orion::class)->canAttackAnomalyAt($planet, $targetCoordinate));
        }

        // Attack mission is only possible for planets and moons.
        if (!in_array($targetType, [PlanetType::Planet, PlanetType::Moon])) {
            return new MissionPossibleStatus(false);
        }

        // If target planet does not exist, the mission is not possible.
        $targetPlanet = $this->planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetType);
        if ($targetPlanet === null) {
            return new MissionPossibleStatus(false);
        }

        // Destroyed moons cannot be attacked; destroyed planets can.
        if ($destroyedCheck = $this->checkDestroyedTarget($targetPlanet, $targetType, true)) {
            return $destroyedCheck;
        }

        // If planet belongs to current player, the mission is not possible.
        if ($ownPlanetCheck = $this->checkOwnPlanet($planet, $targetPlanet)) {
            return $ownPlanetCheck;
        }

        // If target player is in vacation mode, the mission is not possible.
        if ($vacationCheck = $this->checkTargetVacationMode($targetPlanet)) {
            return $vacationCheck;
        }

        // Planets of admins and Legor's planet (Arakis at 1:1:2) cannot be attacked
        if ($adminCheck = $this->checkAdminProtection($targetPlanet, __('This planet belongs to an administrator and cannot be attacked.'))) {
            return $adminCheck;
        }

        // If all checks pass, the mission is possible.
        return new MissionPossibleStatus(true);
    }

    /**
     * @inheritdoc
     */
    protected function allowsEmptyTargetFor(FleetMission $mission): bool
    {
        // An attack on the fleets holding an anomaly (Orion) has no target planet.
        return $mission->type_to === PlanetType::DeepSpace->value || parent::allowsEmptyTargetFor($mission);
    }

    /**
     * @inheritdoc
     */
    protected function prepareMission(FleetMission $mission, PlanetService $planet, Coordinate $targetCoordinate): void
    {
        // An attack on an anomaly (Orion) records which anomaly it flies to.
        if ($mission->type_to === PlanetType::DeepSpace->value) {
            $mission->anomaly_id = resolve(Orion::class)->getAnomalyIdAt($targetCoordinate);
            // Directives: attacking a PvP anomaly's holders joins a PvP Orion mission (assumed).
            resolve(DirectiveService::class)->recordEvent($mission->user_id, 'orion_pvp');
        }
    }

    /**
     * @inheritdoc
     * @throws Throwable
     */
    protected function processArrival(FleetMission $mission): void
    {
        // An attack on the fleets holding an anomaly (Orion): Orion fights it; the survivors fly home. There are no
        // joint attacks there, so a fleet of a union (from before unions were refused there) is settled alone.
        if ($mission->type_to === PlanetType::DeepSpace->value) {
            // Until Orion settles the anomaly the fleet waits, as an Anomaly Encounter fleet does: Orion locks the
            // anomaly first, and here the planets and the mission are locked already.
            if (resolve(Orion::class)->settlesAnomalyAttackLater($mission)) {
                return;
            }
            $outcome = resolve(Orion::class)->resolveAnomalyAttack($mission);
            $mission->refresh();
            if ($mission->processed) {
                return;
            }
            if ($outcome['units']->getAmount() > 0) {
                $this->startReturn($mission, $outcome['cargo'], $outcome['units']);
            }
            $mission->processed = 1;
            $mission->save();

            return;
        }

        // In a union, only the initiator (slot 1) should execute the battle.
        // Non-initiator missions are collected by collectAttackingFleets() and their
        // return missions are handled by the multi-attacker processing block.
        if ($mission->isInUnion() && $mission->union_slot !== 1) {
            return;
        }

        if ($mission->planet_id_to === null) {
            throw new RuntimeException('Attack mission has no target planet.');
        }
        $defenderPlanet = $this->planetServiceFactory->make($mission->planet_id_to, true);
        if ($defenderPlanet === null) {
            throw new RuntimeException('Attack mission target planet does not exist.');
        }
        $defenderPlayer = $defenderPlanet->getPlayer();
        if ($defenderPlayer === null) {
            throw new RuntimeException('Attack mission target planet has no owner.');
        }

        // Trigger defender planet update to make sure the battle uses up-to-date info.
        $defenderPlanet->update();

        // Collect all attacking fleets (single or union)
        $attackerFleets = $this->collectAttackingFleets($mission);

        // Universe Rewards "Easy Target": attacking an inactive player.
        if ($defenderPlayer->isInactive()) {
            foreach ($attackerFleets as $attackerFleet) {
                resolve(UniverseRewardsService::class)->track($attackerFleet->player->getId(), 'attack_inactive');
            }
        }

        // Get the initiator (first fleet) for things like origin planet
        $initiatorFleet = $attackerFleets[0];
        $attackerPlayer = $initiatorFleet->player;

        // Collect all defending fleets (planet owner + ACS defend fleets)
        $defenders = $this->collectDefendingFleets($defenderPlanet, $mission->time_arrival);

        // Execute the battle logic using configured battle engine
        switch ($this->settings->battleEngine()) {
            case 'php':
                $battleEngine = new PhpBattleEngine($attackerFleets, $defenderPlanet, $defenders, $this->settings);
                break;
            case 'rust':
            default:
                // Default to RustBattleEngine if no specific engine is configured
                $battleEngine = new RustBattleEngine($attackerFleets, $defenderPlanet, $defenders, $this->settings);
                break;
        }

        $battleEngine->setRetreatAfterDefenderRetreat((bool)$mission->retreat_after_defender_retreat);
        $battleResult = $battleEngine->simulateBattle();

        // Set the attacker's origin planet ID on the battle result for the battle report.
        if ($mission->planet_id_from === null) {
            throw new RuntimeException('Attack mission has no origin planet.');
        }
        $battleResult->attackerPlanetId = $mission->planet_id_from;

        // Award honour points to every player of both sides (single and ACS attacks).
        resolve(HonourService::class)->awardBattleHonour($battleResult, $defenderPlayer->getId());

        // Lifeform food that is still aboard after the battle takes up cargo space.
        /** @var array<int, float> $carriedFoodByFleet Fleet mission id => food. */
        $carriedFoodByFleet = [];
        foreach ($battleResult->attackerFleetResults as $fleetResult) {
            foreach ($attackerFleets as $attackerFleet) {
                if ($attackerFleet->fleetMissionId === $fleetResult->fleetMissionId && $attackerFleet->fleetMission !== null) {
                    $carriedFoodByFleet[$fleetResult->fleetMissionId] = $this->getSurvivingFood($attackerFleet->fleetMission, $fleetResult->unitsResult);
                }
            }
        }

        // Reaper debris harvest happens before plunder: each side's Reapers take up to the
        // combat debris field limit (serverData combatDebrisFieldLimit) of the whole field.
        // The attacker's harvest fills the cargo first, so the loot only gets what is left.
        $characterClassService = app(CharacterClassService::class);
        $attackerCollectedDebris = new Resources(0, 0, 0, 0);
        /** @var array<int, Resources> $attackerCollectedByFleet ACS attack: each fleet's own Reaper harvest. */
        $attackerCollectedByFleet = [];
        if (count($battleResult->attackerFleetResults) > 1) {
            // ACS attack: the attackers' Reapers together take at most the same share of the whole field as a single
            // fleet's would; each fleet gets the part its Reapers make up, at its owner's own share, limited by its
            // Reapers' cargo and the space left after what it carried. Its loot gets the cargo space that remains.
            $sideReapers = 0;
            foreach ($battleResult->attackerFleetResults as $fleetResult) {
                $sideReapers += $fleetResult->unitsResult->getAmountByMachineName('reaper');
            }
            if ($sideReapers > 0) {
                $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
                $lootTotal = new Resources(0, 0, 0, 0);
                foreach ($battleResult->attackerFleetResults as $fleetIndex => $fleetResult) {
                    $reapers = $fleetResult->unitsResult->getAmountByMachineName('reaper');
                    if ($reapers > 0) {
                        $owner = $this->playerServiceFactory->make($fleetResult->playerId);
                        $harvest = self::reaperHarvest(
                            $battleResult->debris,
                            $characterClassService->getReaperDebrisCollectionPercentage($owner->getUser()) * $reapers / $sideReapers,
                            (int)($reaperObject->properties->capacity->calculate($owner)->totalValue * $reapers)
                        );
                        $freeCargo = max(0, (int)($fleetResult->unitsResult->getTotalCargoCapacity($owner) - $fleetResult->survivingCargo->sum() - ($carriedFoodByFleet[$fleetResult->fleetMissionId] ?? 0)));
                        if ($harvest->sum() > $freeCargo) {
                            $harvest = LootService::distributeLoot($harvest, $freeCargo);
                        }
                        $lootCapacity = max(0, $freeCargo - (int)$harvest->sum());
                        if ($fleetResult->lootShare->sum() > $lootCapacity) {
                            $fleetResult->lootShare = LootService::distributeLoot($fleetResult->lootShare, $lootCapacity);
                        }
                        $attackerCollectedByFleet[$fleetIndex] = $harvest;
                        $attackerCollectedDebris = new Resources(
                            $attackerCollectedDebris->metal->get() + $harvest->metal->get(),
                            $attackerCollectedDebris->crystal->get() + $harvest->crystal->get(),
                            $attackerCollectedDebris->deuterium->get() + $harvest->deuterium->get(),
                            0
                        );
                    }
                    $lootTotal = new Resources(
                        $lootTotal->metal->get() + $fleetResult->lootShare->metal->get(),
                        $lootTotal->crystal->get() + $fleetResult->lootShare->crystal->get(),
                        $lootTotal->deuterium->get() + $fleetResult->lootShare->deuterium->get(),
                        0
                    );
                }
                $battleResult->loot = $lootTotal;
            }
        } elseif (count($battleResult->attackerFleetResults) === 1) {
            $singleFleetResult = $battleResult->attackerFleetResults[0];
            $attackerCollectedDebris = $this->calculateReaperHarvest(
                $battleResult->debris,
                $battleResult->attackerUnitsResult,
                $attackerPlayer,
                $characterClassService->getReaperDebrisCollectionPercentage($attackerPlayer->getUser())
            );

            // The harvest is limited by the cargo space left after the resources the fleet carried.
            $freeCargoCapacity = max(
                0,
                (int)($battleResult->attackerUnitsResult->getTotalCargoCapacity($attackerPlayer) - $singleFleetResult->survivingCargo->sum() - ($carriedFoodByFleet[$singleFleetResult->fleetMissionId] ?? 0))
            );
            if ($attackerCollectedDebris->sum() > $freeCargoCapacity) {
                $attackerCollectedDebris = LootService::distributeLoot($attackerCollectedDebris, $freeCargoCapacity);
            }

            // Plunder only gets the cargo space the harvest left; the rest stays on the planet.
            $lootCapacity = max(0, $freeCargoCapacity - (int)$attackerCollectedDebris->sum());
            if ($singleFleetResult->lootShare->sum() > $lootCapacity) {
                $singleFleetResult->lootShare = LootService::distributeLoot($singleFleetResult->lootShare, $lootCapacity);
                $battleResult->loot = new Resources(
                    $singleFleetResult->lootShare->metal->get(),
                    $singleFleetResult->lootShare->crystal->get(),
                    $singleFleetResult->lootShare->deuterium->get(),
                    0
                );
            }
        }

        // Lifeforms, on a won attack: plundered food and lost population.
        [$foodLootByFleet] = $this->plunderFoodAndPopulation($battleResult, $defenderPlanet, $attackerCollectedDebris, $attackerCollectedByFleet, $carriedFoodByFleet);

        // Military points destroyed and lost of every player in the battle, for the highscore.
        $this->updateMilitaryStatistics($battleResult, $defenderPlayer);

        // Deduct loot from the target planet.
        $defenderPlanet->deductResources($battleResult->loot);

        // Process defender fleet results (planet owner + ACS defend fleets)
        foreach ($battleResult->defenderFleetResults as $fleetResult) {
            if ($fleetResult->fleetMissionId === 0) {
                // Planet owner's stationary forces - remove permanently lost units
                // Calculate permanently lost: lost units minus repaired defenses
                $permanentlyLostUnits = clone $fleetResult->unitsLost;

                // Safely subtract repaired defenses - only subtract units that actually exist in the lost units
                if ($battleResult->repairedDefenses->getAmount() > 0) {
                    foreach ($battleResult->repairedDefenses->units as $repairedUnit) {
                        // Only subtract if this unit type exists in our lost units
                        if ($permanentlyLostUnits->hasUnit($repairedUnit->unitObject)) {
                            $permanentlyLostUnits->removeUnit($repairedUnit->unitObject, $repairedUnit->amount, true);
                        }
                    }
                }

                // Only remove units if there are any to remove
                if ($permanentlyLostUnits->getAmount() > 0) {
                    $defenderPlanet->removeUnits($permanentlyLostUnits, false);
                }

                $defenderPlanet->save();
            } else {
                // ACS defend fleet: destroyed, or keeps holding with its survivors.
                $this->applyHoldingFleetBattleResult($fleetResult, $defenderPlanet);
            }
        }

        // Process attacker fleet results (handle multi-fleet ACS battles)
        // Only use this loop for multi-attacker battles (count > 1)
        // Single-attacker battles use the original logic below
        if (count($battleResult->attackerFleetResults) > 1) {
            // Multi-attacker battle - process each fleet separately
            foreach ($battleResult->attackerFleetResults as $fleetIndex => $fleetResult) {
                $fleetMission = FleetMission::where('id', $fleetResult->fleetMissionId)->lockForUpdate()->first();
                if (!$fleetMission || $fleetMission->canceled) {
                    continue; // Fleet may have been recalled or deleted
                }

                if ($fleetResult->completelyDestroyed || !$fleetResult->hasSurvivors()) {
                    // Fleet completely destroyed - no return mission
                    $fleetMission->processed = 1;
                    $fleetMission->save();

                    // Send fleet lost contact message to the fleet owner
                    $fleetOwner = $this->playerServiceFactory->make($fleetResult->playerId);
                    $coordinates = '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]';
                    $this->messageService->sendSystemMessageToPlayer($fleetOwner, FleetLostContact::class, [
                        'coordinates' => $coordinates,
                    ]);
                } else {
                    // Fleet survived - create return mission with survivors
                    $fleetOwner = $this->playerServiceFactory->make($fleetResult->playerId);

                    // Carried cargo, loot and the fleet's own Reaper harvest.
                    $harvest = $attackerCollectedByFleet[$fleetIndex] ?? new Resources(0, 0, 0, 0);
                    $totalResources = new Resources(
                        $fleetResult->survivingCargo->metal->get() + $fleetResult->lootShare->metal->get() + $harvest->metal->get(),
                        $fleetResult->survivingCargo->crystal->get() + $fleetResult->lootShare->crystal->get() + $harvest->crystal->get(),
                        $fleetResult->survivingCargo->deuterium->get() + $fleetResult->lootShare->deuterium->get() + $harvest->deuterium->get(),
                        0
                    );

                    // Ensure total doesn't exceed surviving cargo capacity
                    $remainingCargoCapacity = $fleetResult->unitsResult->getTotalCargoCapacity($fleetOwner);
                    if ($totalResources->sum() > $remainingCargoCapacity) {
                        $totalResources = LootService::distributeLoot($totalResources, $remainingCargoCapacity);
                    }

                    // Calculate natural return duration based on surviving ships and owner's tech.
                    // In original OGame, post-battle returns use each fleet's own natural speed,
                    // not the synced union speed. The origin planet provides correct tech levels
                    // for speed calculation, and distance is symmetric.
                    if ($fleetMission->planet_id_from === null) {
                        throw new RuntimeException('Attacking fleet mission has no origin planet.');
                    }
                    $originPlanet = $this->planetServiceFactory->makeForPlayer(
                        $fleetOwner,
                        $fleetMission->planet_id_from
                    );
                    $naturalReturnDuration = $this->fleetMissionService->calculateFleetMissionDuration(
                        $originPlanet,
                        $defenderPlanet->getPlanetCoordinates(),
                        $fleetResult->unitsResult,
                        $this,
                        10
                    );

                    // Calculate wreck field for General class attacker
                    // General perk: wreck field from attacker's lost ships is transported back with the return mission
                    $attackerWreckFieldData = null;
                    $characterClassService = resolve(CharacterClassService::class);
                    if ($characterClassService->isGeneral($fleetOwner->getUser())) {
                        $attackerWreckFieldData = $this->calculateAttackerWreckField($fleetResult->unitsLost, $fleetResult->unitsStart, $originPlanet);
                    }

                    // Mark outbound mission as processed and create return mission with survivors
                    $fleetMission->processed = 1;
                    $fleetMission->save();
                    $this->startReturn($fleetMission, $totalResources, $fleetResult->unitsResult, 0, $attackerWreckFieldData, $naturalReturnDuration, $foodLootByFleet[$fleetMission->id] ?? 0);
                }
            }
        }

        // Create or append debris field.
        $debrisFieldService = resolve(DebrisFieldService::class);
        $debrisFieldService->loadOrCreateForCoordinates($defenderPlanet->getPlanetCoordinates());

        $defenderCollectedDebris = new Resources(0, 0, 0, 0);

        // Calculate remaining debris after attacker collection
        $debrisAfterAttackerCollection = new Resources(
            $battleResult->debris->metal->get() - $attackerCollectedDebris->metal->get(),
            $battleResult->debris->crystal->get() - $attackerCollectedDebris->crystal->get(),
            $battleResult->debris->deuterium->get() - $attackerCollectedDebris->deuterium->get(),
            0
        );

        // Defender Reaper collection: up to the same share of the whole field, from what is left.
        $defenderReaperCount = $battleResult->defenderUnitsResult->getAmountByMachineName('reaper');
        $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
        $defenderReaperCargoCapacity = $reaperObject->properties->capacity->calculate($defenderPlayer)->totalValue * $defenderReaperCount;
        if ($defenderReaperCount > 0) {
            $defenderCollectedDebris = $this->calculateReaperHarvest(
                $battleResult->debris,
                $battleResult->defenderUnitsResult,
                $defenderPlayer,
                $characterClassService->getReaperDebrisCollectionPercentage($defenderPlayer->getUser())
            );
            $defenderCollectedDebris = new Resources(
                min($defenderCollectedDebris->metal->get(), $debrisAfterAttackerCollection->metal->get()),
                min($defenderCollectedDebris->crystal->get(), $debrisAfterAttackerCollection->crystal->get()),
                min($defenderCollectedDebris->deuterium->get(), $debrisAfterAttackerCollection->deuterium->get()),
                0
            );

            // Add collected debris to defender planet's resources
            $defenderPlanet->addResources($defenderCollectedDebris);
            $defenderPlanet->save();
        }

        // Total collected debris for battle report
        $collectedDebris = new Resources(
            $attackerCollectedDebris->metal->get() + $defenderCollectedDebris->metal->get(),
            $attackerCollectedDebris->crystal->get() + $defenderCollectedDebris->crystal->get(),
            $attackerCollectedDebris->deuterium->get() + $defenderCollectedDebris->deuterium->get(),
            0
        );

        // Add debris to the field (minus what was collected by both attacker and defender Reapers)
        $remainingDebris = new Resources(
            $debrisAfterAttackerCollection->metal->get() - $defenderCollectedDebris->metal->get(),
            $debrisAfterAttackerCollection->crystal->get() - $defenderCollectedDebris->crystal->get(),
            $debrisAfterAttackerCollection->deuterium->get() - $defenderCollectedDebris->deuterium->get(),
            0
        );
        $debrisFieldService->appendResources($remainingDebris);

        // Save the debris field
        $debrisFieldService->save();

        // Create or extend wreck field at defender's location if conditions are met
        // Note: If attacker is General class, a separate wreck field will be created at the attacker's
        // origin planet when the return mission arrives (see processReturn method).
        // IMPORTANT: If the battle is on a moon, the wreck field is created at the planet's coordinates
        // (not the moon's), and can only be interacted with from the planet.
        if (!empty($battleResult->wreckField) && $battleResult->wreckField['formed']) {
            $wreckFieldService = new WreckFieldService($defenderPlayer, $this->settings);

            // Determine the coordinates for the wreck field
            // If battle is on a moon, use the planet's coordinates. If on a planet, use its own coordinates.
            $wreckFieldCoordinates = $defenderPlanet->isMoon()
                ? $defenderPlanet->planet()->getPlanetCoordinates()
                : $defenderPlanet->getPlanetCoordinates();

            $wreckField = $wreckFieldService->createWreckField(
                $wreckFieldCoordinates,
                $battleResult->wreckField['ships'],
                $defenderPlayer->getId()
            );
        }

        // Create a moon for defender if result of battle indicates so and defender planet does not already have a moon.
        // Only create moon if defender is a planet (not already a moon).
        if ($defenderPlanet->isPlanet() && !$defenderPlanet->hasMoon() && $battleResult->moonCreated) {
            $debrisAmount = (int)$battleResult->debris->sum();
            $this->planetServiceFactory->createMoonForPlanet($defenderPlanet, $debrisAmount, $battleResult->moonChance);
        }

        // Check if attacker fleet was destroyed in first round
        $attackerDestroyedFirstRound = false;
        if (count($battleResult->rounds) > 0) {
            $firstRound = $battleResult->rounds[0];
            if ($firstRound->attackerShips->getAmount() === 0) {
                $attackerDestroyedFirstRound = true;
            }
        }

        // The battle report goes to every participant: each attacking player (ACS attack: every union member) and
        // each defending player (the planet owner and the owners of holding ACS defend fleets). Attackers wiped out
        // in the first round only learn that contact was lost.
        $reportId = $this->createBattleReport($attackerPlayer, $defenderPlanet, $battleResult, $collectedDebris, $attackerCollectedDebris, $defenderCollectedDebris);
        $attackerIds = array_values(array_unique(array_map(fn ($fleetResult) => $fleetResult->playerId, $battleResult->attackerFleetResults)));
        if ($attackerIds === []) {
            $attackerIds = [$attackerPlayer->getId()];
        }
        foreach ($attackerIds as $attackerId) {
            $participant = $attackerId === $attackerPlayer->getId() ? $attackerPlayer : $this->playerServiceFactory->make($attackerId);
            if ($attackerDestroyedFirstRound) {
                $this->messageService->sendSystemMessageToPlayer($participant, FleetLostContact::class, [
                    'coordinates' => '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]',
                ]);
            } else {
                $this->messageService->sendBattleReportMessageToPlayer($participant, $reportId);
            }
        }
        $defenderIds = [$defenderPlayer->getId()];
        foreach ($battleResult->defenderFleetResults as $fleetResult) {
            if ($fleetResult->fleetMissionId !== 0 && !in_array($fleetResult->ownerId, $defenderIds, true) && !in_array($fleetResult->ownerId, $attackerIds, true)) {
                $defenderIds[] = $fleetResult->ownerId;
            }
        }
        foreach ($defenderIds as $defenderId) {
            $participant = $defenderId === $defenderPlayer->getId() ? $defenderPlayer : $this->playerServiceFactory->make($defenderId);
            $this->messageService->sendBattleReportMessageToPlayer($participant, $reportId);
        }

        // ACS attack: each fleet owner whose Reapers harvested gets their own harvest message.
        foreach ($attackerCollectedByFleet as $fleetIndex => $harvest) {
            if ($harvest->sum() <= 0) {
                continue;
            }
            $fleetResult = $battleResult->attackerFleetResults[$fleetIndex];
            $owner = $this->playerServiceFactory->make($fleetResult->playerId);
            $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
            $reaperCount = $fleetResult->unitsResult->getAmountByMachineName('reaper');
            $this->messageService->sendSystemMessageToPlayer($owner, DebrisFieldHarvest::class, [
                'from' => '[planet]' . (FleetMission::whereKey($fleetResult->fleetMissionId)->value('planet_id_from') ?? $mission->planet_id_from) . '[/planet]',
                'to' => '[debrisfield]' . $defenderPlanet->getPlanetCoordinates()->asString(). '[/debrisfield]',
                'coordinates' => '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]',
                'ship_name' => $reaperObject->title,
                'ship_amount' => $reaperCount,
                'storage_capacity' => $reaperObject->properties->capacity->calculate($owner)->totalValue * $reaperCount,
                'metal' => $battleResult->debris->metal->get(),
                'crystal' => $battleResult->debris->crystal->get(),
                'deuterium' => $battleResult->debris->deuterium->get(),
                'harvested_metal' => $harvest->metal->get(),
                'harvested_crystal' => $harvest->crystal->get(),
                'harvested_deuterium' => $harvest->deuterium->get(),
            ]);
        }

        // Send Reaper auto-collection message to attacker if debris was collected (single attacking fleet)
        if ($attackerCollectedByFleet === [] && $attackerCollectedDebris->sum() > 0) {
            $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
            $reaperCount = $battleResult->attackerUnitsResult->getAmountByMachineName('reaper');
            $reaperCargoCapacity = $reaperObject->properties->capacity->calculate($attackerPlayer)->totalValue * $reaperCount;

            $this->messageService->sendSystemMessageToPlayer($attackerPlayer, DebrisFieldHarvest::class, [
                'from' => '[planet]' . $mission->planet_id_from . '[/planet]',
                'to' => '[debrisfield]' . $defenderPlanet->getPlanetCoordinates()->asString(). '[/debrisfield]',
                'coordinates' => '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]',
                'ship_name' => $reaperObject->title,
                'ship_amount' => $reaperCount,
                'storage_capacity' => $reaperCargoCapacity,
                'metal' => $battleResult->debris->metal->get(),
                'crystal' => $battleResult->debris->crystal->get(),
                'deuterium' => $battleResult->debris->deuterium->get(),
                'harvested_metal' => $attackerCollectedDebris->metal->get(),
                'harvested_crystal' => $attackerCollectedDebris->crystal->get(),
                'harvested_deuterium' => $attackerCollectedDebris->deuterium->get(),
            ]);
        }

        // Send Reaper auto-collection message to defender if debris was collected
        if ($defenderCollectedDebris->sum() > 0) {
            $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
            $defenderReaperCount = $battleResult->defenderUnitsResult->getAmountByMachineName('reaper');
            $defenderReaperCargoCapacity = $reaperObject->properties->capacity->calculate($defenderPlayer)->totalValue * $defenderReaperCount;

            $this->messageService->sendSystemMessageToPlayer($defenderPlayer, DebrisFieldHarvest::class, [
                'from' => '[planet]' . $defenderPlanet->getPlanetId() . '[/planet]',
                'to' => '[debrisfield]' . $defenderPlanet->getPlanetCoordinates()->asString(). '[/debrisfield]',
                'coordinates' => '[coordinates]' . $defenderPlanet->getPlanetCoordinates()->asString() . '[/coordinates]',
                'ship_name' => $reaperObject->title,
                'ship_amount' => $defenderReaperCount,
                'storage_capacity' => $defenderReaperCargoCapacity,
                'metal' => $debrisAfterAttackerCollection->metal->get(),
                'crystal' => $debrisAfterAttackerCollection->crystal->get(),
                'deuterium' => $debrisAfterAttackerCollection->deuterium->get(),
                'harvested_metal' => $defenderCollectedDebris->metal->get(),
                'harvested_crystal' => $defenderCollectedDebris->crystal->get(),
                'harvested_deuterium' => $defenderCollectedDebris->deuterium->get(),
            ]);
        }

        // Mark the arrival mission as processed and create return mission
        // Single-attacker battles: use original return processing
        // Multi-attacker battles (ACS): each fleet is handled individually above
        if (count($battleResult->attackerFleetResults) === 1) {
            // Single-attacker battle - mark as processed and create return
            $mission->processed = 1;
            $mission->save();

            // Create and start the return mission (if single attacker has remaining units).
            $remainingCargoCapacity = $battleResult->attackerUnitsResult->getTotalCargoCapacity($attackerPlayer);
            $singleFleetResult = $battleResult->attackerFleetResults[0];

            // Total resources = remaining mission resources + remaining loot + collected debris (from attacker Reapers)
            $totalResources = new Resources(
                $singleFleetResult->survivingCargo->metal->get() + $singleFleetResult->lootShare->metal->get() + $attackerCollectedDebris->metal->get(),
                $singleFleetResult->survivingCargo->crystal->get() + $singleFleetResult->lootShare->crystal->get() + $attackerCollectedDebris->crystal->get(),
                $singleFleetResult->survivingCargo->deuterium->get() + $singleFleetResult->lootShare->deuterium->get() + $attackerCollectedDebris->deuterium->get(),
                0
            );

            // Defensive cap only: loot and carried cargo are already normalized before we reach
            // this point, so only edge-case rounding should ever hit this.
            if ($totalResources->sum() > $remainingCargoCapacity) {
                $totalResources = LootService::distributeLoot($totalResources, $remainingCargoCapacity);
            }

            // Calculate wreck field for General class attacker
            // General perk: wreck field from attacker's lost ships is transported back with the return mission
            $attackerWreckFieldData = null;
            $characterClassService = resolve(CharacterClassService::class);
            if ($characterClassService->isGeneral($attackerPlayer->getUser())) {
                // Calculate attacker's lost units (start - result = lost)
                $attackerUnitsLost = clone $battleResult->attackerUnitsStart;
                $attackerUnitsLost->subtractCollection($battleResult->attackerUnitsResult);
                $originPlanet = $this->planetServiceFactory->makeForPlayer($attackerPlayer, $mission->planet_id_from);

                // Calculate wreck field data if conditions are met
                $attackerWreckFieldData = $this->calculateAttackerWreckField($attackerUnitsLost, $battleResult->attackerUnitsStart, $originPlanet);
            }

            $this->startReturn($mission, $totalResources, $battleResult->attackerUnitsResult, 0, $attackerWreckFieldData, null, $foodLootByFleet[$mission->id] ?? 0);
        }
        // End of single-attacker return processing
        // Note: For multi-attacker battles, each fleet is already processed above with its own return mission
    }

    /**
     * @inheritdoc
     */
    protected function processReturn(FleetMission $mission): void
    {
        // Load the target planet
        if ($mission->planet_id_to === null) {
            throw new RuntimeException('Attack return mission has no target planet.');
        }
        $target_planet = $this->planetServiceFactory->make($mission->planet_id_to, true);
        if ($target_planet === null) {
            throw new RuntimeException('Attack return mission target planet does not exist.');
        }
        $targetPlayer = $target_planet->getPlayer();
        if ($targetPlayer === null) {
            throw new RuntimeException('Attack return mission target planet has no owner.');
        }

        // Attack return trip: add back the units to the source planet. Then we're done.
        $target_planet->addUnits($this->fleetMissionService->getFleetUnits($mission));

        // Add resources to the origin planet (if any).
        $return_resources = $this->fleetMissionService->getResources($mission);
        if ($return_resources->any()) {
            $target_planet->addResources($return_resources);
        }

        // Create wreck field at origin planet if data exists (General class perk)
        // The wreck field is created from the attacker's lost ships and appears at the origin planet
        if (!empty($mission->wreck_field_data) && is_array($mission->wreck_field_data)) {
            $wreckFieldService = new WreckFieldService($targetPlayer, $this->settings);

            // Determine coordinates for wreck field
            // If returning to a moon, create wreck field at the planet's coordinates
            $wreckFieldCoordinates = $target_planet->isMoon()
                ? $target_planet->planet()->getPlanetCoordinates()
                : $target_planet->getPlanetCoordinates();

            // Create wreck field at origin planet
            $wreckFieldService->createWreckField(
                $wreckFieldCoordinates,
                $mission->wreck_field_data,
                $targetPlayer->getId()
            );
        }

        // Send message to player that the return mission has arrived.
        $this->sendFleetReturnMessage($mission, $targetPlayer);

        // Mark the return mission as processed
        $mission->processed = 1;
        $mission->save();
    }

    /**
     * Calculate what one side's Reapers harvest from the debris field: up to the combat debris
     * field limit of the whole field per resource, limited by the surviving Reapers' cargo.
     *
     * @param Resources $debris The whole debris field of the battle.
     * @param UnitCollection $survivingUnits The side's surviving units.
     * @param PlayerService $player The owner, for the Reapers' cargo capacity.
     * @param float $limit Share of the whole field (e.g. 0.25).
     * @return Resources
     */
    private function calculateReaperHarvest(Resources $debris, UnitCollection $survivingUnits, PlayerService $player, float $limit): Resources
    {
        $reaperCount = $survivingUnits->getAmountByMachineName('reaper');
        if ($reaperCount <= 0) {
            return new Resources(0, 0, 0, 0);
        }

        $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
        $reaperCargoCapacity = $reaperObject->properties->capacity->calculate($player)->totalValue * $reaperCount;

        return self::reaperHarvest($debris, $limit, $reaperCargoCapacity);
    }

    /**
     * Reaper harvest of one side: the limit's share of each resource of the whole field, floored,
     * then fitted into the given Reaper cargo capacity.
     *
     * @param Resources $debris The whole debris field of the battle.
     * @param float $limit Share of the whole field (e.g. 0.25).
     * @param int $reaperCargoCapacity Cargo capacity of the side's surviving Reapers.
     * @return Resources
     */
    public static function reaperHarvest(Resources $debris, float $limit, int $reaperCargoCapacity): Resources
    {
        if ($limit <= 0 || $reaperCargoCapacity <= 0) {
            return new Resources(0, 0, 0, 0);
        }

        $harvest = new Resources(
            (int)floor($debris->metal->get() * $limit),
            (int)floor($debris->crystal->get() * $limit),
            (int)floor($debris->deuterium->get() * $limit),
            0
        );

        return LootService::distributeLoot($harvest, $reaperCargoCapacity);
    }

    /**
     * Calculate the wreck field for attacker's lost ships (General class perk).
     * Similar logic to defender wreck field but for attacker's ships.
     *
     * @param UnitCollection $attackerUnitsLost Units lost by the attacker.
     * @param UnitCollection $attackerUnitsStart Starting units of the attacker.
     * @param PlanetService $originPlanet The planet whose Space Dock determines repairable wreckage.
     * @return array<array{machine_name: string, quantity: int, repair_progress: int}>|null Wreck field data with ships array, or null if conditions not met.
     */
    private function calculateAttackerWreckField(UnitCollection $attackerUnitsLost, UnitCollection $attackerUnitsStart, PlanetService $originPlanet): array|null
    {
        $spaceDockPlanet = $originPlanet->isMoon() ? $originPlanet->planet() : $originPlanet;
        // The attacker's wreck field needs a Space Dock at the origin (sim).
        $spaceDockLevel = $spaceDockPlanet->getObjectLevel('space_dock');
        if ($spaceDockLevel < 1) {
            return null;
        }
        $spaceDockPlayer = $spaceDockPlanet->getPlayer();
        if ($spaceDockPlayer === null) {
            throw new RuntimeException('Space dock planet has no owner.');
        }
        $wreckFieldService = new WreckFieldService($spaceDockPlayer, $this->settings);
        $wreckFieldData = $wreckFieldService->calculateShipsForWreckField($attackerUnitsLost, $spaceDockLevel);

        // Check if wreck field conditions are met. Only ships that can enter a wreck field count:
        // espionage probes, solar satellites and crawlers are left out (sim).
        $totalLostValue = WreckFieldService::wreckFieldValue($attackerUnitsLost);
        $totalFleetValue = WreckFieldService::wreckFieldValue($attackerUnitsStart);

        if ($totalFleetValue > 0) {
            $destroyedPercentage = ($totalLostValue / $totalFleetValue) * 100;
            $minResourcesRequired = $this->settings->wreckFieldMinResourcesLoss();
            $minFleetPercentageRequired = $this->settings->wreckFieldMinFleetPercentage();

            // Only return wreck field data if conditions are met and there are ships
            if ($totalLostValue >= $minResourcesRequired
                && $destroyedPercentage >= $minFleetPercentageRequired
                && !empty($wreckFieldData)) {
                return $wreckFieldData;
            }
        }

        return null;
    }

    /**
     * Creates a battle report for the given battle result.
     *
     * @param PlayerService $attackPlayer The player who initiated the attack.
     * @param PlanetService $defenderPlanet The planet that was attacked.
     * @param BattleResult $battleResult The result of the battle.
     * @param Resources $collectedDebris Total debris collected automatically by Reaper ships (attacker + defender).
     * @param Resources $attackerCollectedDebris Debris collected by attacker's Reaper ships.
     * @param Resources $defenderCollectedDebris Debris collected by defender's Reaper ships.
     * @return int
     */
    private function createBattleReport(PlayerService $attackPlayer, PlanetService $defenderPlanet, BattleResult $battleResult, Resources $collectedDebris, Resources $attackerCollectedDebris, Resources $defenderCollectedDebris): int
    {
        $defenderPlayer = $defenderPlanet->getPlayer();
        if ($defenderPlayer === null) {
            throw new RuntimeException('Battle report defender planet has no owner.');
        }

        // Create new battle report record.
        $report = new BattleReport();
        $report->planet_galaxy = $defenderPlanet->getPlanetCoordinates()->galaxy;
        $report->planet_system = $defenderPlanet->getPlanetCoordinates()->system;
        $report->planet_position = $defenderPlanet->getPlanetCoordinates()->position;
        $report->planet_type = $defenderPlanet->getPlanetType()->value;

        $report->planet_user_id = $defenderPlayer->getId();

        $report->general = [
            'moon_existed' => $battleResult->moonExisted,
            'moon_chance' => $battleResult->moonChance,
            'moon_created' => $battleResult->moonCreated,
            'hamill_manoeuvre_triggered' => $battleResult->hamillManoeuvreTriggered,
            'tactical_retreat' => [
                'ratio' => $battleResult->tacticalRetreatRatio,
                'attacker_points' => $battleResult->tacticalRetreatAttackerPoints,
                'defender_points' => $battleResult->tacticalRetreatDefenderPoints,
                'defender_fled' => $battleResult->tacticalRetreatDefenderFled,
                'attacker_also_retreated' => $battleResult->tacticalRetreatAttackerAlsoRetreated,
                'deuterium_cost' => $battleResult->tacticalRetreatDeuteriumCost,
                'by' => $battleResult->tacticalRetreatDefenderFled
                    ? ($battleResult->tacticalRetreatAttackerAlsoRetreated ? 'both' : 'defender')
                    : 'none',
                'supremacy' => $battleResult->tacticalRetreatAttackerPoints,
            ],
        ];

        $characterClassService = app(CharacterClassService::class);
        $attackerCharacterClass = $characterClassService->getCharacterClass($attackPlayer->getUser());
        $defenderCharacterClass = $characterClassService->getCharacterClass($defenderPlayer->getUser());

        $report->attacker = [
            'player_id' => $attackPlayer->getId(),
            'resource_loss' => $battleResult->attackerResourceLoss->sum(),
            'units' => $battleResult->attackerUnitsStart->toArray(),
            'weapon_technology' => $battleResult->attackerWeaponLevel,
            'shielding_technology' => $battleResult->attackerShieldLevel,
            'armor_technology' => $battleResult->attackerArmorLevel,
            'planet_id' => $battleResult->attackerPlanetId,
            'character_class' => $attackerCharacterClass?->getName(),
        ];

        // Every fleet on each side with its owner, origin and the owner's own tech (live lists each fleet of an ACS
        // attack or an ACS defend separately).
        $attackerFleets = [];
        foreach ($battleResult->attackerFleetResults as $fleetResult) {
            $attackerFleets[] = $this->reportFleet($fleetResult->fleetMissionId, $fleetResult->playerId, $fleetResult->unitsStart, $fleetResult->unitsResult, null);
        }
        $defenderFleets = [];
        foreach ($battleResult->defenderFleetResults as $fleetResult) {
            $defenderFleets[] = $this->reportFleet($fleetResult->fleetMissionId, $fleetResult->ownerId, $fleetResult->unitsStart, $fleetResult->unitsResult, $fleetResult->fleetMissionId === 0 ? $defenderPlanet : null);
        }
        $attacker = $report->attacker;
        $attacker['fleets'] = $attackerFleets;
        $report->attacker = $attacker;

        $report->defender = [
            'player_id' => $defenderPlayer->getId(),
            'resource_loss' => $battleResult->defenderResourceLoss->sum(),
            'units' => $battleResult->defenderUnitsStart->toArray(),
            'weapon_technology' => $battleResult->defenderWeaponLevel,
            'shielding_technology' => $battleResult->defenderShieldLevel,
            'armor_technology' => $battleResult->defenderArmorLevel,
            'character_class' => $defenderCharacterClass?->getName(),
            'fleets' => $defenderFleets,
            'population_lost' => $this->reportPopulationLost,
        ];

        $report->loot = [
            'percentage' => $battleResult->lootPercentage,
            'metal' => (int)$battleResult->loot->metal->get(),
            'crystal' => (int)$battleResult->loot->crystal->get(),
            'deuterium' => (int)$battleResult->loot->deuterium->get(),
            'food' => (int)$this->reportFoodLoot,
        ];

        $report->debris = [
            'metal' => $battleResult->debris->metal->get(),
            'crystal' => $battleResult->debris->crystal->get(),
            'deuterium' => $battleResult->debris->deuterium->get(),
            'collected_metal' => $collectedDebris->metal->get(),
            'collected_crystal' => $collectedDebris->crystal->get(),
            'collected_deuterium' => $collectedDebris->deuterium->get(),
            'attacker_collected_metal' => $attackerCollectedDebris->metal->get(),
            'attacker_collected_crystal' => $attackerCollectedDebris->crystal->get(),
            'attacker_collected_deuterium' => $attackerCollectedDebris->deuterium->get(),
            'defender_collected_metal' => $defenderCollectedDebris->metal->get(),
            'defender_collected_crystal' => $defenderCollectedDebris->crystal->get(),
            'defender_collected_deuterium' => $defenderCollectedDebris->deuterium->get(),
        ];

        $report->repaired_defenses = $battleResult->repairedDefenses->toArray();

        // Save defender's wreck field data (ships recoverable via Space Dock)
        if (!empty($battleResult->wreckField) && ($battleResult->wreckField['formed'] ?? false)) {
            $wreckageData = [];
            foreach ($battleResult->wreckField['ships'] as $ship) {
                $wreckageData[$ship['machine_name']] = $ship['quantity'];
            }
            $report->wreckage = $wreckageData;
        }

        // Save General class attacker's wreck field in the report.
        // Shown only if the attacker is General class AND at least one ship survived
        // (survivor condition ensures there is a return mission to transport the wreckage back).
        if ($characterClassService->isGeneral($attackPlayer->getUser())
            && $battleResult->attackerUnitsResult->getAmount() > 0) {
            $attackerUnitsLost = clone $battleResult->attackerUnitsStart;
            $attackerUnitsLost->subtractCollection($battleResult->attackerUnitsResult);
            $originPlanet = $this->planetServiceFactory->makeForPlayer($attackPlayer, $battleResult->attackerPlanetId);
            $generalWreckData = $this->calculateAttackerWreckField($attackerUnitsLost, $battleResult->attackerUnitsStart, $originPlanet);

            if ($generalWreckData !== null) {
                $generalWreckForReport = [];
                foreach ($generalWreckData as $ship) {
                    $generalWreckForReport[$ship['machine_name']] = $ship['quantity'];
                }
                $general = $report->general;
                $general['attacker_wreckage'] = $generalWreckForReport;
                $report->general = $general;
            }
        }

        $rounds = [];
        foreach ($battleResult->rounds as $round) {
            $rounds[] = [
                'attacker_ships' => $round->attackerShips->toArray(),
                'defender_ships' => $round->defenderShips->toArray(),
                'attacker_losses' => $round->attackerLosses->toArray(),
                'defender_losses' => $round->defenderLosses->toArray(),
                'attacker_losses_in_this_round' => $round->attackerLossesInRound->toArray(),
                'defender_losses_in_this_round' => $round->defenderLossesInRound->toArray(),
                'absorbed_damage_attacker' => $round->absorbedDamageAttacker,
                'absorbed_damage_defender' => $round->absorbedDamageDefender,
                'full_strength_attacker' => $round->fullStrengthAttacker,
                'full_strength_defender' => $round->fullStrengthDefender,
                'hits_attacker' => $round->hitsAttacker,
                'hits_defender' => $round->hitsDefender,
                // Each fleet's ships and losses so far (ACS: the report can show every player's part).
                'attacker_ships_per_fleet' => array_map(fn (UnitCollection $units) => $units->toArray(), $round->attackerShipsPerFleet),
                'attacker_losses_per_fleet' => array_map(fn (UnitCollection $units) => $units->toArray(), $round->attackerLossesPerFleet),
                'defender_ships_per_fleet' => array_map(fn (UnitCollection $units) => $units->toArray(), $round->defenderShipsPerFleet),
                'defender_losses_per_fleet' => array_map(fn (UnitCollection $units) => $units->toArray(), $round->defenderLossesPerFleet),
            ];
        }

        $report->rounds = $rounds;
        $report->save();

        return $report->id;
    }

    /**
     * One fleet of a battle report: owner, origin (the fleet's planet or moon; the defended planet for its owner's
     * stationary forces), the owner's combat research levels and the ships before and after the battle.
     *
     * @param int $fleetMissionId 0 for the planet owner's stationary forces.
     * @param int $playerId
     * @param UnitCollection $unitsStart
     * @param UnitCollection $unitsResult
     * @param PlanetService|null $home The defended planet for its owner's forces, otherwise null.
     * @return array<string, mixed>
     */
    private function reportFleet(int $fleetMissionId, int $playerId, UnitCollection $unitsStart, UnitCollection $unitsResult, PlanetService|null $home): array
    {
        $owner = $this->playerServiceFactory->make($playerId);
        $levels = BattleEngine::combatResearchLevels($owner);
        $coordinates = null;
        $planetType = null;
        $planetName = null;
        if ($home !== null) {
            $coordinates = $home->getPlanetCoordinates()->asString();
            $planetType = $home->getPlanetType()->value;
            $planetName = $home->getPlanetName();
        } else {
            $fleetMission = FleetMission::find($fleetMissionId);
            if ($fleetMission !== null && $fleetMission->galaxy_from !== null) {
                $coordinates = $fleetMission->galaxy_from . ':' . $fleetMission->system_from . ':' . $fleetMission->position_from;
                $planetType = (int)$fleetMission->type_from;
                $planetName = $fleetMission->planet_id_from !== null ? Planet::whereKey($fleetMission->planet_id_from)->value('name') : null;
            }
        }

        return [
            'fleet_mission_id' => $fleetMissionId,
            'player_id' => $playerId,
            'coordinates' => $coordinates,
            'planet_type' => $planetType,
            'planet_name' => $planetName,
            'weapon_technology' => $levels['weapon'],
            'shielding_technology' => $levels['shield'],
            'armor_technology' => $levels['armor'],
            'character_class' => app(CharacterClassService::class)->getCharacterClass($owner->getUser())?->getName(),
            'units_start' => $unitsStart->toArray(),
            'units_result' => $unitsResult->toArray(),
        ];
    }

    /** @var float Food plundered in the current battle, for its report. */
    private float $reportFoodLoot = 0.0;

    /** @var int Population the defender lost in the current battle, for its report. */
    private int $reportPopulationLost = 0;

    /**
     * Lifeforms, on a won attack: the attackers plunder food and the planet loses population.
     *
     * Food: the loot share of the planet's food, taken last, after metal, crystal and deuterium, into the cargo
     * space each fleet that plunders food ("Plunder food") has left after its cargo, loot and Reaper harvest.
     * Population: 10% of the population the Planetary Shield does not protect (1.5% per level, at most 80%).
     * The 10% is a community figure (players report about 10% per successful attack), not confirmed by live data.
     *
     * @param BattleResult $battleResult
     * @param PlanetService $defenderPlanet
     * @param Resources $singleFleetHarvest Reaper harvest of a single attacking fleet.
     * @param array<int, Resources> $harvestByFleet ACS: each fleet's Reaper harvest (by position in the results).
     * @param array<int, float> $carriedFoodByFleet Food each fleet had with it and still carries, by fleet mission id.
     * @return array{0: array<int, float>, 1: int} Food per attacking fleet mission id, population lost.
     */
    private function plunderFoodAndPopulation(BattleResult $battleResult, PlanetService $defenderPlanet, Resources $singleFleetHarvest, array $harvestByFleet, array $carriedFoodByFleet): array
    {
        $this->reportFoodLoot = 0.0;
        $this->reportPopulationLost = 0;
        $lifeforms = resolve(Lifeforms::class);
        $lastRound = $battleResult->rounds === [] ? null : $battleResult->rounds[count($battleResult->rounds) - 1];
        $attackerWon = BattleReportMessage::determineWinner(
            count($battleResult->rounds),
            $lastRound?->attackerShips->getAmount() ?? 0,
            $lastRound?->defenderShips->getAmount() ?? 0
        ) === 'attacker';
        // Without a fight (both sides withdrew) there are no rounds either, but nobody won.
        if (!$attackerWon || $battleResult->tacticalRetreatAttackerAlsoRetreated || !$lifeforms->enabled() || !$defenderPlanet->isPlanet()) {
            return [[], 0];
        }

        $food = max(0.0, $lifeforms->getFood($defenderPlanet));
        $population = max(0.0, $lifeforms->getPopulation($defenderPlanet));

        $foodLeft = floor($food * $battleResult->lootPercentage / 100);
        $foodByFleet = [];
        $single = count($battleResult->attackerFleetResults) === 1;
        foreach ($battleResult->attackerFleetResults as $index => $fleetResult) {
            if ($foodLeft <= 0 || !FleetMission::whereKey($fleetResult->fleetMissionId)->value('loot_food')) {
                continue;
            }
            $owner = $this->playerServiceFactory->make($fleetResult->playerId);
            $harvest = $single ? $singleFleetHarvest : ($harvestByFleet[$index] ?? new Resources(0, 0, 0, 0));
            $free = $fleetResult->unitsResult->getTotalCargoCapacity($owner)
                - $fleetResult->survivingCargo->sum() - $fleetResult->lootShare->sum() - $harvest->sum()
                - ($carriedFoodByFleet[$fleetResult->fleetMissionId] ?? 0);
            $take = min($foodLeft, floor(max(0, $free)));
            if ($take > 0) {
                $foodByFleet[$fleetResult->fleetMissionId] = $take;
                $foodLeft -= $take;
            }
        }
        $plundered = array_sum($foodByFleet);

        $protected = min(0.8, $lifeforms->sumBuildingEffect($defenderPlanet, LifeformEffectType::PopulationProtection));
        $populationLost = (int)floor($population * (1 - $protected) * 0.10);

        if ($plundered > 0 || $populationLost > 0) {
            $defenderPlanet->setLifeformPopulationAndFood($population - $populationLost, $food - $plundered, true, $populationLost > 0);
        }
        $this->reportFoodLoot = $plundered;
        $this->reportPopulationLost = $populationLost;

        return [$foodByFleet, $populationLost];
    }

    /**
     * Military points destroyed and lost for the highscore: every player of the battle loses the value of their own
     * destroyed units; the other side's losses count as destroyed, shared among that side's fleets in proportion to
     * what each brought into the battle (one fleet against one defender gets all of it).
     */
    private function updateMilitaryStatistics(BattleResult $battleResult, PlayerService $defenderPlayer): void
    {
        $statistics = resolve(MilitaryStatisticsService::class);

        /** @var array<int, array{start: int, lost: int}> $attackers player id => totals */
        $attackers = [];
        foreach ($battleResult->attackerFleetResults as $fleetResult) {
            $attackers[$fleetResult->playerId]['start'] = ($attackers[$fleetResult->playerId]['start'] ?? 0) + $statistics->calculateMilitaryPoints($fleetResult->unitsStart);
            $attackers[$fleetResult->playerId]['lost'] = ($attackers[$fleetResult->playerId]['lost'] ?? 0) + $statistics->calculateMilitaryPoints($fleetResult->unitsLost);
        }

        /** @var array<int, array{start: int, lost: int}> $defenders player id => totals */
        $defenders = [];
        foreach ($battleResult->defenderFleetResults as $fleetResult) {
            $defenders[$fleetResult->ownerId]['start'] = ($defenders[$fleetResult->ownerId]['start'] ?? 0) + $statistics->calculateMilitaryPoints($fleetResult->unitsStart);
            $defenders[$fleetResult->ownerId]['lost'] = ($defenders[$fleetResult->ownerId]['lost'] ?? 0) + $statistics->calculateMilitaryPoints($fleetResult->unitsLost);
        }
        if ($defenders === []) {
            $defenders[$defenderPlayer->getId()] = [
                'start' => $statistics->calculateMilitaryPoints($battleResult->defenderUnitsStart),
                'lost' => $statistics->calculateMilitaryPoints($battleResult->defenderUnitsLost),
            ];
        }

        $this->bookMilitaryStatistics($statistics, $attackers, array_sum(array_column($defenders, 'lost')));
        $this->bookMilitaryStatistics($statistics, $defenders, array_sum(array_column($attackers, 'lost')));
    }

    /**
     * @param array<int, array{start: int, lost: int}> $side player id => military points brought in and lost
     * @param int $destroyed Military points the other side lost.
     */
    private function bookMilitaryStatistics(MilitaryStatisticsService $statistics, array $side, int $destroyed): void
    {
        $sideStart = array_sum(array_column($side, 'start'));
        foreach ($side as $playerId => $totals) {
            $share = $sideStart > 0 ? $totals['start'] / $sideStart : 1 / count($side);
            $user = User::find($playerId);
            if ($user === null) {
                continue;
            }
            if ($totals['lost'] > 0) {
                $statistics->addLostPoints($user, $totals['lost']);
            }
            $destroyedShare = (int)floor($destroyed * $share);
            if ($destroyedShare > 0) {
                $statistics->addDestroyedPoints($user, $destroyedShare);
            }
        }
    }
}
