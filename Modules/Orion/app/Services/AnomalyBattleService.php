<?php

namespace Modules\Orion\Services;

use Illuminate\Support\Collection;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyWave;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMessages\FleetLostContact;
use OGame\GameMissions\AttackMission;
use OGame\GameMissions\BattleEngine\BattleEngine;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\BattleResult;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\PhpBattleEngine;
use OGame\GameMissions\BattleEngine\RustBattleEngine;
use OGame\GameMissions\BattleEngine\Services\LootService;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\CharacterClassService;
use OGame\Services\DebrisFieldService;
use OGame\Services\FleetMissionService;
use OGame\Services\MessageService;
use OGame\Services\NPCPlayerService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

/**
 * Fights a combat wave of an anomaly (live): the wave's NPC fleet attacks the fleets holding the anomaly.
 * The NPC is the attacker ("Deep space"), the holders are the defenders, at the anomaly's coordinates.
 * The NPC's losses leave no debris and no honour (live); the holders' losses are permanent and leave a
 * debris field at the anomaly's position as in any battle (live). The holders' surviving Reapers harvest
 * their share of that debris into their fleet's cargo, as a defender's Reapers do in a player battle
 * (assumed the same at anomalies). A normal combat report is written.
 */
class AnomalyBattleService
{
    public function __construct(
        private PlayerServiceFactory $playerServiceFactory,
        private FleetMissionService $fleetMissionService,
        private SettingsService $settings
    ) {
    }

    /**
     * Fight a wave against the holding fleets and apply the holders' losses to their missions.
     * The caller holds the anomaly row lock.
     *
     * @param Collection<int, FleetMission> $fleets The fleets holding the anomaly when the wave arrives.
     * @return bool Whether the holders destroyed the whole wave.
     */
    public function fightWave(Anomaly $anomaly, AnomalyWave $wave, Collection $fleets): bool
    {
        $npcFleet = $wave->npc_fleet;
        if ($npcFleet === null || $fleets->isEmpty()) {
            return false;
        }

        $holder = $this->playerServiceFactory->make($anomaly->getHolderId(), true);
        $defenders = [];
        foreach ($fleets as $fleet) {
            $defenders[] = DefenderFleet::fromFleetMission($fleet, $this->fleetMissionService, $this->playerServiceFactory);
        }

        $result = $this->runBattle($holder, $anomaly->getCoordinate(), $npcFleet, $defenders);

        $this->applyHolderLosses($anomaly, $result);
        $debris = $this->getHolderDebris($result);
        $harvested = $this->harvestWithReapers($result, $debris);
        $this->addDebris($anomaly, new Resources(
            $debris->metal->get() - $harvested->metal->get(),
            $debris->crystal->get() - $harvested->crystal->get(),
            $debris->deuterium->get() - $harvested->deuterium->get(),
            0
        ));

        $wave->battle_report_id = $this->createBattleReport($anomaly, $holder, $result, $debris, $harvested);

        $messageService = resolve(MessageService::class, ['player' => $holder]);
        $messageService->sendBattleReportMessageToPlayer($holder, $wave->battle_report_id);

        return $result->attackerUnitsResult->getAmount() === 0;
    }

    /**
     * The battle of a wave against one fleet, without writing anything (no losses, report, debris or
     * messages): for planning a fleet before sending it.
     *
     * @param array{units: array<string, int>, weapon: int, shield: int, armor: int} $npcFleet
     */
    /**
     * A player's Attack on a PvP anomaly fights the fleets holding it (live: anyone may attack the holders). The
     * attacking fleet is the attacker, the holding fleets the defenders, at the anomaly (no planet: no loot, no
     * defences, no moon chance; assumed). Both sides' ship losses form the debris field at the anomaly as in any
     * fleet battle; the attacker's Reapers harvest their share of it. The combat report goes to the attacker and
     * to every holding fleet's owner. The holders' losses are applied here; the attacker's survivors are returned
     * for AttackMission to send home.
     *
     * @param Collection<int, FleetMission> $holders
     * @return array{result: BattleResult, units: UnitCollection, cargo: Resources}
     */
    public function fightAttack(Anomaly $anomaly, FleetMission $attack, Collection $holders): array
    {
        $holder = $this->playerServiceFactory->make($anomaly->getHolderId(), true);
        $attacker = AttackerFleet::fromFleetMission($attack, $this->fleetMissionService, $this->playerServiceFactory, true);
        $defenders = [];
        foreach ($holders as $fleet) {
            $defenders[] = DefenderFleet::fromFleetMission($fleet, $this->fleetMissionService, $this->playerServiceFactory);
        }

        $site = new AnomalySitePlanetService($this->playerServiceFactory, $this->settings, $holder, $anomaly->getCoordinate());
        $result = $this->makeEngine([$attacker], $site, $defenders)->simulateBattle();
        $result->attackerPlanetId = $attack->planet_id_from;

        $this->applyHolderLosses($anomaly, $result);

        // The attacker's Reapers take their share of the field, as far as the surviving cargo space allows.
        $attackerPlayer = $attacker->player;
        $fleetResult = $result->attackerFleetResults[0] ?? null;
        $survivingCargo = $fleetResult !== null ? $fleetResult->survivingCargo : new Resources(0, 0, 0, 0);
        $harvest = new Resources(0, 0, 0, 0);
        $reapers = $result->attackerUnitsResult->getAmountByMachineName('reaper');
        if ($reapers > 0) {
            $reaper = ObjectService::getShipObjectByMachineName('reaper');
            $harvest = AttackMission::reaperHarvest(
                $result->debris,
                app(CharacterClassService::class)->getReaperDebrisCollectionPercentage($attackerPlayer->getUser()),
                (int)($reaper->properties->capacity->calculate($attackerPlayer)->totalValue * $reapers)
            );
            $free = max(0, (int)($result->attackerUnitsResult->getTotalCargoCapacity($attackerPlayer) - $survivingCargo->sum()));
            if ($harvest->sum() > $free) {
                $harvest = LootService::distributeLoot($harvest, $free);
            }
        }
        $this->addDebris($anomaly, new Resources(
            $result->debris->metal->get() - $harvest->metal->get(),
            $result->debris->crystal->get() - $harvest->crystal->get(),
            $result->debris->deuterium->get() - $harvest->deuterium->get(),
            0
        ));

        $reportId = $this->createAttackReport($anomaly, $attackerPlayer, $holder, $result, $harvest);
        $recipients = [$attackerPlayer->getId() => $attackerPlayer];
        foreach ($result->defenderFleetResults as $defenderResult) {
            $recipients[$defenderResult->ownerId] ??= $this->playerServiceFactory->make($defenderResult->ownerId, true);
        }
        foreach ($recipients as $recipient) {
            resolve(MessageService::class, ['player' => $recipient])->sendBattleReportMessageToPlayer($recipient, $reportId);
        }

        $cargo = new Resources(
            $survivingCargo->metal->get() + $harvest->metal->get(),
            $survivingCargo->crystal->get() + $harvest->crystal->get(),
            $survivingCargo->deuterium->get() + $harvest->deuterium->get(),
            0
        );

        return ['result' => $result, 'units' => $result->attackerUnitsResult, 'cargo' => $cargo];
    }

    public function simulate(PlayerService $holder, Coordinate $coordinate, array $npcFleet, UnitCollection $units): BattleResult
    {
        $defender = new DefenderFleet();
        $defender->units = $units;
        $defender->player = $holder;
        $defender->fleetMissionId = 1;
        $defender->ownerId = $holder->getId();
        $defender->fleetMission = null;

        return $this->runBattle($holder, $coordinate, $npcFleet, [$defender]);
    }

    /**
     * The wave's NPC fleet attacks the defenders at the anomaly's planet-less site.
     *
     * @param array{units: array<string, int>, weapon: int, shield: int, armor: int} $npcFleet
     * @param array<DefenderFleet> $defenders
     */
    private function runBattle(PlayerService $holder, Coordinate $coordinate, array $npcFleet, array $defenders): BattleResult
    {
        $site = new AnomalySitePlanetService($this->playerServiceFactory, $this->settings, $holder, $coordinate);

        $npcPlayer = new NPCPlayerService('anomaly', (int)$npcFleet['weapon'], (int)$npcFleet['shield'], (int)$npcFleet['armor']);
        $attacker = new AttackerFleet();
        $attacker->units = $this->toUnits($npcFleet['units']);
        $attacker->player = $npcPlayer;
        $attacker->fleetMissionId = 0;
        $attacker->ownerId = OrionConstants::WAVE_NPC_PLAYER_ID;
        $attacker->cargoResources = new Resources(0, 0, 0, 0);
        $attacker->isInitiator = true;
        $attacker->fleetMission = null;

        return $this->makeEngine([$attacker], $site, $defenders)->simulateBattle();
    }

    /**
     * @param array<string, int> $units
     */
    private function toUnits(array $units): UnitCollection
    {
        $collection = new UnitCollection();
        foreach ($units as $machineName => $amount) {
            if ($amount > 0) {
                $collection->addUnit(ObjectService::getUnitObjectByMachineName($machineName), (int)$amount);
            }
        }

        return $collection;
    }

    /**
     * The configured battle engine, as for player attacks.
     *
     * @param array<AttackerFleet> $attackers
     * @param array<DefenderFleet> $defenders
     */
    private function makeEngine(array $attackers, PlanetService $site, array $defenders): BattleEngine
    {
        if ($this->settings->battleEngine() === 'php') {
            return new PhpBattleEngine($attackers, $site, $defenders, $this->settings);
        }

        return new RustBattleEngine($attackers, $site, $defenders, $this->settings);
    }

    /**
     * Survivors keep holding; a fleet without survivors is lost (no return), with the "contact lost"
     * message. Cargo shrinks with the surviving cargo capacity, as for ACS Defend fleets.
     */
    private function applyHolderLosses(Anomaly $anomaly, BattleResult $result): void
    {
        foreach ($result->defenderFleetResults as $fleetResult) {
            $mission = FleetMission::lockForUpdate()->find($fleetResult->fleetMissionId);
            if ($mission === null) {
                continue;
            }

            $owner = $this->playerServiceFactory->make($fleetResult->ownerId, true);
            $original = $this->fleetMissionService->getFleetUnits($mission);
            foreach ($original->units as $unit) {
                $mission->{$unit->unitObject->machine_name} = 0;
            }

            if ($fleetResult->completelyDestroyed || $fleetResult->unitsResult->getAmount() === 0) {
                $mission->metal = 0;
                $mission->crystal = 0;
                $mission->deuterium = 0;
                $mission->processed = 1;
                $mission->save();

                $messageService = resolve(MessageService::class, ['player' => $owner]);
                $messageService->sendSystemMessageToPlayer($owner, FleetLostContact::class, [
                    'coordinates' => '[coordinates]' . $anomaly->getCoordinate()->asString() . '[/coordinates]',
                ]);
                continue;
            }

            $originalCapacity = $original->getTotalCargoCapacity($owner);
            $survivalRate = $originalCapacity > 0 ? $fleetResult->unitsResult->getTotalCargoCapacity($owner) / $originalCapacity : 0;
            foreach ($fleetResult->unitsResult->units as $unit) {
                $mission->{$unit->unitObject->machine_name} = $unit->amount;
            }
            $mission->metal = max(0, (int)($mission->metal * $survivalRate));
            $mission->crystal = max(0, (int)($mission->crystal * $survivalRate));
            $mission->deuterium = max(0, (int)($mission->deuterium * $survivalRate));
            $mission->save();
        }
    }

    /**
     * Debris of the holders' lost ships at the anomaly's position, at the universe's debris percentage.
     * The NPC's losses leave none (live).
     */
    private function getHolderDebris(BattleResult $result): Resources
    {
        $percentage = $this->settings->debrisFieldFromShips() / 100;
        $deuteriumOn = $this->settings->debrisFieldDeuteriumOn();

        $metal = 0;
        $crystal = 0;
        $deuterium = 0;
        foreach ($result->defenderUnitsLost->units as $unit) {
            if ($unit->unitObject->type !== GameObjectType::Ship) {
                continue;
            }
            $price = $unit->unitObject->price->resources;
            $metal += floor($price->metal->get() * $unit->amount * $percentage);
            $crystal += floor($price->crystal->get() * $unit->amount * $percentage);
            if ($deuteriumOn) {
                $deuterium += floor($price->deuterium->get() * $unit->amount * $percentage);
            }
        }

        return new Resources($metal, $crystal, $deuterium, 0);
    }

    /**
     * The holders' surviving Reapers harvest up to the combat debris field limit of the wave's debris
     * (as a defender's Reapers in a player battle), limited by their cargo space and the space left in
     * their fleet. The harvest goes into each fleet's cargo and comes home with it.
     *
     * @return Resources The whole harvest of all holding fleets.
     */
    private function harvestWithReapers(BattleResult $result, Resources $debris): Resources
    {
        $none = new Resources(0, 0, 0, 0);
        if ($debris->sum() <= 0) {
            return $none;
        }

        $reaper = ObjectService::getShipObjectByMachineName('reaper');
        $fleets = [];
        $capacity = 0;
        foreach ($result->defenderFleetResults as $fleetResult) {
            $reapers = $fleetResult->unitsResult->getAmountByMachineName('reaper');
            if ($reapers <= 0) {
                continue;
            }
            $mission = FleetMission::lockForUpdate()->find($fleetResult->fleetMissionId);
            if ($mission === null || $mission->processed) {
                continue;
            }
            $owner = $this->playerServiceFactory->make($fleetResult->ownerId, true);
            $reaperSpace = (int)($reaper->properties->capacity->calculate($owner)->totalValue * $reapers);
            $freeSpace = (int)max(0, $fleetResult->unitsResult->getTotalCargoCapacity($owner) - $mission->metal - $mission->crystal - $mission->deuterium);
            $space = min($reaperSpace, $freeSpace);
            if ($space > 0) {
                $fleets[] = [$mission, $space];
                $capacity += $space;
            }
        }
        if ($fleets === []) {
            return $none;
        }

        $limit = app(CharacterClassService::class)->getReaperDebrisCollectionPercentage(
            $this->playerServiceFactory->make($result->defenderFleetResults[0]->ownerId, true)->getUser()
        );
        $harvest = AttackMission::reaperHarvest($debris, $limit, $capacity);

        // Each fleet takes what fits from what is left, in turn.
        $left = clone $harvest;
        foreach ($fleets as [$mission, $space]) {
            $share = LootService::distributeLoot($left, $space);
            $mission->metal += (int)$share->metal->get();
            $mission->crystal += (int)$share->crystal->get();
            $mission->deuterium += (int)$share->deuterium->get();
            $mission->save();
            $left = new Resources(
                $left->metal->get() - $share->metal->get(),
                $left->crystal->get() - $share->crystal->get(),
                $left->deuterium->get() - $share->deuterium->get(),
                0
            );
        }

        return new Resources(
            $harvest->metal->get() - $left->metal->get(),
            $harvest->crystal->get() - $left->crystal->get(),
            $harvest->deuterium->get() - $left->deuterium->get(),
            0
        );
    }

    private function addDebris(Anomaly $anomaly, Resources $debris): void
    {
        if ($debris->sum() <= 0) {
            return;
        }

        $debrisField = resolve(DebrisFieldService::class);
        $debrisField->loadOrCreateForCoordinates($anomaly->getCoordinate());
        $debrisField->appendResources($debris);
        $debrisField->save();
    }

    /**
     * A normal combat report: the NPC attacker from "Deep space" at the anomaly, the holders defending.
     */
    /**
     * The combat report of a player's attack on the fleets holding an anomaly.
     */
    private function createAttackReport(Anomaly $anomaly, PlayerService $attacker, PlayerService $holder, BattleResult $result, Resources $harvested): int
    {
        $coordinate = $anomaly->getCoordinate();
        $characterClass = app(CharacterClassService::class);

        $report = new BattleReport();
        $report->planet_galaxy = $coordinate->galaxy;
        $report->planet_system = $coordinate->system;
        $report->planet_position = $coordinate->position;
        $report->planet_type = PlanetType::DeepSpace->value;
        $report->planet_user_id = $holder->getId();

        $report->general = [
            'moon_existed' => false,
            'moon_chance' => 0,
            'moon_created' => false,
            'anomaly_battle' => true,
            'anomaly_id' => $anomaly->id,
        ];

        $report->attacker = [
            'player_id' => $attacker->getId(),
            'planet_id' => $result->attackerPlanetId,
            'resource_loss' => $result->attackerResourceLoss->sum(),
            'units' => $result->attackerUnitsStart->toArray(),
            'weapon_technology' => $result->attackerWeaponLevel,
            'shielding_technology' => $result->attackerShieldLevel,
            'armor_technology' => $result->attackerArmorLevel,
            'character_class' => $characterClass->getCharacterClass($attacker->getUser())?->getName(),
        ];

        $report->defender = [
            'player_id' => $holder->getId(),
            'resource_loss' => $result->defenderResourceLoss->sum(),
            'units' => $result->defenderUnitsStart->toArray(),
            'weapon_technology' => $result->defenderWeaponLevel,
            'shielding_technology' => $result->defenderShieldLevel,
            'armor_technology' => $result->defenderArmorLevel,
            'character_class' => $characterClass->getCharacterClass($holder->getUser())?->getName(),
        ];

        $report->loot = ['percentage' => 0, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];

        $report->debris = [
            'metal' => $result->debris->metal->get(),
            'crystal' => $result->debris->crystal->get(),
            'deuterium' => $result->debris->deuterium->get(),
            'collected_metal' => $harvested->metal->get(),
            'collected_crystal' => $harvested->crystal->get(),
            'collected_deuterium' => $harvested->deuterium->get(),
            'attacker_collected_metal' => $harvested->metal->get(),
            'attacker_collected_crystal' => $harvested->crystal->get(),
            'attacker_collected_deuterium' => $harvested->deuterium->get(),
            'defender_collected_metal' => 0,
            'defender_collected_crystal' => 0,
            'defender_collected_deuterium' => 0,
        ];
        $report->repaired_defenses = [];
        $report->rounds = $this->reportRounds($result);
        $report->save();

        return $report->id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reportRounds(BattleResult $result): array
    {
        $rounds = [];
        foreach ($result->rounds as $round) {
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
            ];
        }

        return $rounds;
    }

    private function createBattleReport(Anomaly $anomaly, PlayerService $holder, BattleResult $result, Resources $debris, Resources $harvested): int
    {
        $coordinate = $anomaly->getCoordinate();

        $report = new BattleReport();
        $report->planet_galaxy = $coordinate->galaxy;
        $report->planet_system = $coordinate->system;
        $report->planet_position = $coordinate->position;
        $report->planet_type = PlanetType::DeepSpace->value;
        $report->planet_user_id = $holder->getId();

        $report->general = [
            'moon_existed' => false,
            'moon_chance' => 0,
            'moon_created' => false,
            'anomaly_battle' => true,
            'anomaly_id' => $anomaly->id,
        ];

        $report->attacker = [
            'player_id' => OrionConstants::WAVE_NPC_PLAYER_ID,
            'planet_id' => null,
            'planet_coords' => $coordinate->asString(),
            'resource_loss' => $result->attackerResourceLoss->sum(),
            'units' => $result->attackerUnitsStart->toArray(),
            'weapon_technology' => $result->attackerWeaponLevel,
            'shielding_technology' => $result->attackerShieldLevel,
            'armor_technology' => $result->attackerArmorLevel,
        ];

        $characterClass = app(CharacterClassService::class)->getCharacterClass($holder->getUser());
        $report->defender = [
            'player_id' => $holder->getId(),
            'resource_loss' => $result->defenderResourceLoss->sum(),
            'units' => $result->defenderUnitsStart->toArray(),
            'weapon_technology' => $result->defenderWeaponLevel,
            'shielding_technology' => $result->defenderShieldLevel,
            'armor_technology' => $result->defenderArmorLevel,
            'character_class' => $characterClass?->getName(),
        ];

        $report->loot = ['percentage' => 0, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];

        $report->debris = [
            'metal' => $debris->metal->get(),
            'crystal' => $debris->crystal->get(),
            'deuterium' => $debris->deuterium->get(),
            'collected_metal' => $harvested->metal->get(),
            'collected_crystal' => $harvested->crystal->get(),
            'collected_deuterium' => $harvested->deuterium->get(),
            'attacker_collected_metal' => 0,
            'attacker_collected_crystal' => 0,
            'attacker_collected_deuterium' => 0,
            'defender_collected_metal' => $harvested->metal->get(),
            'defender_collected_crystal' => $harvested->crystal->get(),
            'defender_collected_deuterium' => $harvested->deuterium->get(),
        ];
        $report->repaired_defenses = [];

        $report->rounds = $this->reportRounds($result);
        $report->save();

        return $report->id;
    }
}
