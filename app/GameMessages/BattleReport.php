<?php

namespace OGame\GameMessages;

use OGame\Facades\AppUtil;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\GameMissions\BattleEngine\Models\BattleResultRound;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\DebrisFieldService;
use OGame\Services\NPCPlayerService;
use OGame\Services\ObjectService;
use Throwable;

class BattleReport extends GameMessage
{
    /**
     * @var \OGame\Models\BattleReport|null The battle report model from database.
     */
    private \OGame\Models\BattleReport|null $battleReportModel = null;

    protected function initialize(): void
    {
        $this->key = 'battle_report';
        $this->params = [];
        $this->tab = 'fleets';
        $this->subtab = 'combat_reports';
    }

    /**
     * Load battle report model from database. If already loaded, return the cached model.
     *
     * @return \OGame\Models\BattleReport
     */
    private function loadBattleReportModel(): \OGame\Models\BattleReport
    {
        if ($this->battleReportModel !== null) {
            // Already loaded.
            return $this->battleReportModel;
        }

        // Load battle report model from database associated with the message.
        $battleReport = \OGame\Models\BattleReport::where('id', $this->message->battle_report_id)->first();
        if ($battleReport === null) {
            // If battle report is not found, we use an empty model. This is for testing purposes.
            $this->battleReportModel = new \OGame\Models\BattleReport();
        } else {
            $this->battleReportModel = $battleReport;
        }

        return $this->battleReportModel;
    }

    /**
     * @inheritdoc
     */
    public function getSubject(): string
    {
        $battleReportModel = $this->loadBattleReportModel();

        // Load the planet name from the references table and return the subject filled with the planet name.
        $coordinate = new Coordinate($battleReportModel->planet_galaxy, $battleReportModel->planet_system, $battleReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($battleReportModel->planet_type));
        if ($planet) {
            $subject = __('Combat report :planet', ['planet' => '[planet]' . $planet->getPlanetId() . '[/planet]']);
        } else {
            $subject = __('Combat report  :planet', ['planet' => '[coordinates]' . $coordinate->asString() . '[/coordinates]']);
        }

        return $this->replacePlaceholders($subject);
    }

    /**
     * @inheritdoc
     */
    public function getBody(): string
    {
        $this->loadBattleReportModel();

        $params = $this->getBattleReportParams();
        return view('ingame.messages.templates.battle_report', $params)->render();
    }

    /**
     * @inheritdoc
     */
    public function getBodyFull(): string
    {
        $this->loadBattleReportModel();

        $params = $this->getBattleReportParams();
        return view('ingame.messages.templates.battle_report_full', $params)->render();
    }

    /**
     * The report's footer buttons: favourite, share and (not at one of the viewer's own planets) attack and espionage.
     *
     * @return string
     */
    public function getFooterActions(): string
    {
        if ($this->loadBattleReportModel()->id === null) {
            return '';
        }

        return view('ingame.messages.partials.battle_report_actions', $this->actionParams())->render();
    }

    /**
     * Parameters of the footer buttons.
     *
     * @return array<string, int|bool>
     */
    protected function actionParams(): array
    {
        $report = $this->loadBattleReportModel();

        return [
            'message_id' => $this->message->id,
            'favourite' => $this->isFavourite(),
            'target_actions' => $report->planet_user_id !== $this->message->user_id,
            'galaxy' => $report->planet_galaxy,
            'system' => $report->planet_system,
            'position' => $report->planet_position,
            'planet_type' => $report->planet_type,
        ];
    }

    /**
     * @inheritdoc
     */
    public function getFooterDetails(): string
    {
        // Show more details link in the footer of the battle report.
        return ' <a class="fright txt_link msg_action_link overlay"
                   href="' . $this->getFullMessageUrl() . '"
                   data-overlay-title="More details">
                    More details
                </a>';
    }

    /**
     * Battle outcome from the units left after the last round: 'attacker', 'defender' or 'draw'.
     *
     * Units left on both sides is a draw, and so is mutual destruction (no units left on either side;
     * live OGame, confidence: sim). A battle without rounds (nothing to fight) is an attacker win.
     */
    public static function determineWinner(int $roundCount, int $attackerUnitsLeft, int $defenderUnitsLeft): string
    {
        if ($roundCount === 0) {
            return 'attacker';
        }

        if ($attackerUnitsLeft > 0 && $defenderUnitsLeft === 0) {
            return 'attacker';
        }

        if ($attackerUnitsLeft === 0 && $defenderUnitsLeft > 0) {
            return 'defender';
        }

        return 'draw';
    }

    /**
     * Get the battle report params.
     *
     * @return array<string, mixed>
     */
    private function getBattleReportParams(): array
    {
        // Sanity check to make sure the battle report model is loaded.
        $battleReportModel = $this->loadBattleReportModel();

        // TODO: add feature test for code below and check edgecases, such as when the planet has been deleted and
        // does not exist anymore. What should we show in that case?

        // Load planet by coordinate. Planet may be null if it was destroyed (e.g. after a
        // successful moon destruction). In that case we fall back to the coordinates and
        // player ID stored in the battle report model so the report remains readable.
        $coordinate = new Coordinate($battleReportModel->planet_galaxy, $battleReportModel->planet_system, $battleReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($battleReportModel->planet_type));

        // Resolve defender planet display values, using stored data when planet no longer exists.
        $defenderPlanetName   = $planet?->getPlanetName()                      ?? $coordinate->asString();
        $defenderPlanetCoords = $planet?->getPlanetCoordinates()->asString()   ?? $coordinate->asString();
        $defenderPlanetGalaxy = $planet?->getPlanetCoordinates()->galaxy       ?? $battleReportModel->planet_galaxy;
        $defenderPlanetSystem = $planet?->getPlanetCoordinates()->system       ?? $battleReportModel->planet_system;
        $defenderPlanetPos    = $planet?->getPlanetCoordinates()->position     ?? $battleReportModel->planet_position;

        // Handle defender
        if ($battleReportModel->planet_user_id === null) {
            $defender_name = __('Unknown');
            $defender = null;
        } else {
            $defender = $this->playerServiceFactory->make($battleReportModel->planet_user_id);
            $defender_name = $defender->getUsername(false);
        }

        // Handle attacker
        // TODO: ACS Attack sends multiple attacking fleets (one per union member). The battle report
        // currently only renders a single attacker entry. Per-player ship counts, losses, and the
        // round-start fleet breakdown need to be extended to show all participating attackers.
        $attackerPlayerId = $battleReportModel->attacker['player_id'] ?? 0;
        $attackerPlanetId = $battleReportModel->attacker['planet_id'] ?? null;

        // NPC attacker - translate name based on player ID
        if ($attackerPlayerId < 0) {
            $attacker = null;
            $attacker_name = match($attackerPlayerId) {
                -1 => __('Pirates'),
                -2 => __('Aliens'),
                NPCPlayerService::DEEP_SPACE_PLAYER_ID => __('Deep space'),
                default => __('Unknown'),
            };
        } else {
            // Real player - try to load from database
            try {
                $attacker = $this->playerServiceFactory->make($attackerPlayerId, true);
                $attacker_name = $attacker->getUsername(false);
            } catch (Throwable $e) {
                // If attacker can't be loaded (e.g., user deleted), use "Unknown"
                $attacker = null;
                $attacker_name = __('Unknown');
            }
        }

        // Load attacker's origin planet info
        // For NPCs (planet_id is null), translate "Deep space" dynamically
        if ($attackerPlayerId < 0 && $attackerPlanetId === null) {
            $attacker_planet_name = __('Deep space');
            $attacker_planet_coords = $battleReportModel->attacker['planet_coords'] ?? '';
            $attacker_planet_type = '';
        } elseif ($attackerPlanetId !== null) {
            // Try to load from database for real players
            try {
                $attackerPlanet = $this->planetServiceFactory->make($attackerPlanetId, true);
                if ($attackerPlanet !== null) {
                    $attacker_planet_name = $attackerPlanet->getPlanetName();
                    $attacker_planet_coords = $attackerPlanet->getPlanetCoordinates()->asString();
                    $attacker_planet_type = $attackerPlanet->getPlanetType() === PlanetType::Moon ? 'Moon' : 'Planet';
                } else {
                    $attacker_planet_name = __('Unknown');
                    $attacker_planet_coords = '';
                    $attacker_planet_type = '';
                }
            } catch (Throwable $e) {
                // If attacker planet can't be loaded (e.g., planet deleted), use defaults
                $attacker_planet_name = __('Unknown');
                $attacker_planet_coords = '';
                $attacker_planet_type = '';
            }
        } else {
            // No planet info available
            $attacker_planet_name = __('Unknown');
            $attacker_planet_coords = '';
            $attacker_planet_type = '';
        }

        $defender_weapons = ($battleReportModel->defender['weapon_technology'] ?? 0) * 10;
        $defender_shields = ($battleReportModel->defender['shielding_technology'] ?? 0) * 10;
        $defender_armor = ($battleReportModel->defender['armor_technology'] ?? 0) * 10;

        // Extract params from the battle report model.
        $attackerLosses = $battleReportModel->attacker['resource_loss'] ?? 0;
        $defenderLosses = $battleReportModel->defender['resource_loss'] ?? 0;

        $lootPercentage = $battleReportModel->loot['percentage'] ?? 0;
        $lootMetal = $battleReportModel->loot['metal'] ?? 0;
        $lootCrystal = $battleReportModel->loot['crystal'] ?? 0;
        $lootDeuterium = $battleReportModel->loot['deuterium'] ?? 0;
        $lootResources = new Resources($lootMetal, $lootCrystal, $lootDeuterium, 0);

        $debrisMetal = $battleReportModel->debris['metal'] ?? 0;
        $debrisCrystal = $battleReportModel->debris['crystal'] ?? 0;
        $debrisDeuterium = $battleReportModel->debris['deuterium'] ?? 0;
        $debrisResources = new Resources($debrisMetal, $debrisCrystal, $debrisDeuterium, 0);

        // Extract collected debris (Reaper auto-collection)
        $collectedDebrisMetal = $battleReportModel->debris['collected_metal'] ?? 0;
        $collectedDebrisCrystal = $battleReportModel->debris['collected_crystal'] ?? 0;
        $collectedDebrisDeuterium = $battleReportModel->debris['collected_deuterium'] ?? 0;
        $collectedDebrisResources = new Resources($collectedDebrisMetal, $collectedDebrisCrystal, $collectedDebrisDeuterium, 0);

        // Extract attacker collected debris
        $attackerCollectedMetal = $battleReportModel->debris['attacker_collected_metal'] ?? 0;
        $attackerCollectedCrystal = $battleReportModel->debris['attacker_collected_crystal'] ?? 0;
        $attackerCollectedDeuterium = $battleReportModel->debris['attacker_collected_deuterium'] ?? 0;
        $attackerCollectedDebrisResources = new Resources($attackerCollectedMetal, $attackerCollectedCrystal, $attackerCollectedDeuterium, 0);

        // Extract defender collected debris
        $defenderCollectedMetal = $battleReportModel->debris['defender_collected_metal'] ?? 0;
        $defenderCollectedCrystal = $battleReportModel->debris['defender_collected_crystal'] ?? 0;
        $defenderCollectedDeuterium = $battleReportModel->debris['defender_collected_deuterium'] ?? 0;
        $defenderCollectedDebrisResources = new Resources($defenderCollectedMetal, $defenderCollectedCrystal, $defenderCollectedDeuterium, 0);

        // Calculate remaining debris (debris created - collected by Reapers)
        $remainingDebrisMetal = $debrisMetal - $collectedDebrisMetal;
        $remainingDebrisCrystal = $debrisCrystal - $collectedDebrisCrystal;
        $remainingDebrisDeuterium = $debrisDeuterium - $collectedDebrisDeuterium;
        $remainingDebrisResources = new Resources($remainingDebrisMetal, $remainingDebrisCrystal, $remainingDebrisDeuterium, 0);

        // TODO: Expedition battle debris field collection
        // For expedition battles (when player classes are implemented with Discoverer class),
        // the debris field will be at position 16 and can only be collected by Pathfinders,
        // not Recyclers. Update this section to:
        // 1. Check if this is an expedition battle (check $battleReportModel->general['expedition_battle'])
        // 2. If yes, calculate and display Pathfinders needed instead of Recyclers
        // 3. If no, continue showing Recyclers as normal
        //
        // Calculate the amount of recyclers needed using DebrisFieldService
        $debrisFieldService = resolve(DebrisFieldService::class);
        $debrisFieldService->appendResources($debrisResources);
        $debrisRecyclersNeeded = $debrisFieldService->calculateRequiredRecyclers();

        // Calculate recyclers needed for remaining debris
        $remainingDebrisFieldService = resolve(DebrisFieldService::class);
        $remainingDebrisFieldService->appendResources($remainingDebrisResources);
        $remainingDebrisRecyclersNeeded = $remainingDebrisFieldService->calculateRequiredRecyclers();

        // Calculate Reapers that collected debris
        $reaperObject = ObjectService::getShipObjectByMachineName('reaper');
        $reaperCargoCapacity = $reaperObject->properties->capacity->rawValue;
        $attackerReapersUsed = $reaperCargoCapacity > 0 ? (int)ceil($attackerCollectedDebrisResources->sum() / $reaperCargoCapacity) : 0;
        $defenderReapersUsed = $reaperCargoCapacity > 0 ? (int)ceil($defenderCollectedDebrisResources->sum() / $reaperCargoCapacity) : 0;
        $totalReapersUsed = $attackerReapersUsed + $defenderReapersUsed;

        $wreckageCount = 0;
        $wreckageUnits = new UnitCollection();
        if (!empty($battleReportModel->wreckage)) {
            foreach ($battleReportModel->wreckage as $machine_name => $count) {
                $wreckageCount += $count;
                if ($count > 0) {
                    $wreckageUnits->addUnit(ObjectService::getUnitObjectByMachineName($machine_name), $count);
                }
            }
        }

        $repairedDefensesCount = 0;
        $repairedDefenses = new UnitCollection();
        if (!empty($battleReportModel->repaired_defenses)) {
            foreach ($battleReportModel->repaired_defenses as $defense_key => $defense_count) {
                $repairedDefensesCount += $defense_count;
                if ($defense_count > 0) {
                    $repairedDefenses->addUnit(ObjectService::getUnitObjectByMachineName($defense_key), $defense_count);
                }
            }
        }

        $attackerWreckageCount = 0;
        $attackerWreckageUnits = new UnitCollection();
        if (!empty($battleReportModel->general['attacker_wreckage'])) {
            foreach ($battleReportModel->general['attacker_wreckage'] as $machine_name => $count) {
                $attackerWreckageCount += $count;
                if ($count > 0) {
                    $attackerWreckageUnits->addUnit(ObjectService::getUnitObjectByMachineName($machine_name), $count);
                }
            }
        }

        $moonExisted = false;
        $moonChance = 0;
        $moonCreated = false;
        $hamillManoeuvreTriggered = false;
        $tacticalRetreatRatio = 1;
        $tacticalRetreatDefenderFled = false;
        $tacticalRetreatDeuteriumCost = 0;

        if (isset($battleReportModel->general['moon_existed'])) {
            $moonExisted = $battleReportModel->general['moon_existed'];
        }
        if (isset($battleReportModel->general['moon_chance'])) {
            $moonChance = $battleReportModel->general['moon_chance'];
        }
        if (isset($battleReportModel->general['moon_created'])) {
            $moonCreated = $battleReportModel->general['moon_created'];
        }
        if (isset($battleReportModel->general['hamill_manoeuvre_triggered'])) {
            $hamillManoeuvreTriggered = $battleReportModel->general['hamill_manoeuvre_triggered'];
        }
        if (isset($battleReportModel->general['tactical_retreat']['ratio'])) {
            $tacticalRetreatRatio = (int)$battleReportModel->general['tactical_retreat']['ratio'];
        }
        if (isset($battleReportModel->general['tactical_retreat']['defender_fled'])) {
            $tacticalRetreatDefenderFled = (bool)$battleReportModel->general['tactical_retreat']['defender_fled'];
        }
        if (isset($battleReportModel->general['tactical_retreat']['deuterium_cost'])) {
            $tacticalRetreatDeuteriumCost = (int)$battleReportModel->general['tactical_retreat']['deuterium_cost'];
        }

        // Load attacker player
        // TODO: add unit test for attacker/defender research levels.
        $attacker_weapons = ($battleReportModel->attacker['weapon_technology'] ?? 0) * 10;
        $attacker_shields = ($battleReportModel->attacker['shielding_technology'] ?? 0) * 10;
        $attacker_armor = ($battleReportModel->attacker['armor_technology'] ?? 0) * 10;

        $attacker_units = new UnitCollection();
        foreach ($battleReportModel->attacker['units'] ?? [] as $machine_name => $amount) {
            $attacker_units->addUnit(ObjectService::getUnitObjectByMachineName($machine_name), $amount);
        }

        $defender_units = new UnitCollection();
        foreach ($battleReportModel->defender['units'] ?? [] as $machine_name => $amount) {
            $defender_units->addUnit(ObjectService::getUnitObjectByMachineName($machine_name), $amount);
        }

        // Load rounds and cast to battle result round object.
        $rounds = [];
        if ($battleReportModel->rounds !== null) {
            foreach ($battleReportModel->rounds as $round) {
                $obj = new BattleResultRound();
                $obj->fullStrengthAttacker = $round['full_strength_attacker'];
                $obj->fullStrengthDefender = $round['full_strength_defender'];
                $obj->absorbedDamageAttacker = $round['absorbed_damage_attacker'];
                $obj->absorbedDamageDefender = $round['absorbed_damage_defender'];
                $obj->hitsAttacker = $round['hits_attacker'];
                $obj->hitsDefender = $round['hits_defender'];
                $obj->defenderShips = new UnitCollection();
                foreach ($round['defender_ships'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->defenderShips->addUnit($unit, $amount);
                }
                $obj->attackerShips = new UnitCollection();
                foreach ($round['attacker_ships'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->attackerShips->addUnit($unit, $amount);
                }
                $obj->defenderLosses = new UnitCollection();
                foreach ($round['defender_losses'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->defenderLosses->addUnit($unit, $amount);
                }
                $obj->attackerLosses = new UnitCollection();
                foreach ($round['attacker_losses'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->attackerLosses->addUnit($unit, $amount);
                }
                $obj->defenderLossesInRound = new UnitCollection();
                foreach ($round['defender_losses_in_this_round'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->defenderLossesInRound->addUnit($unit, $amount);
                }
                $obj->attackerLossesInRound = new UnitCollection();
                foreach ($round['attacker_losses_in_this_round'] as $machine_name => $amount) {
                    $unit = ObjectService::getUnitObjectByMachineName($machine_name);
                    $obj->attackerLossesInRound->addUnit($unit, $amount);
                }
                $rounds[] = $obj;
            }
        }

        // Determine if attacker or defender won the battle or if it was a draw.
        // We do this based on last round result.
        $lastRound = $rounds === [] ? null : $rounds[count($rounds) - 1];
        $winner = self::determineWinner(
            count($rounds),
            $lastRound?->attackerShips->getAmount() ?? 0,
            $lastRound?->defenderShips->getAmount() ?? 0
        );

        // Determine if the message recipient is the attacker or the defender.
        // This is used to show only the relevant wreckage section to each player.
        /** @var array<int, array<string, mixed>> $attackerFleetData */
        $attackerFleetData = (array)($battleReportModel->attacker['fleets'] ?? []);
        /** @var array<int, array<string, mixed>> $defenderFleetData */
        $defenderFleetData = (array)($battleReportModel->defender['fleets'] ?? []);
        $attackerPlayerIds = array_map(fn (array $fleet): int => (int)$fleet['player_id'], $attackerFleetData);
        $viewerIsAttacker = (int)$this->message->user_id === (int)($battleReportModel->attacker['player_id'] ?? 0)
            || in_array((int)$this->message->user_id, $attackerPlayerIds, true);

        // Live's combat report data per side: every fleet as a member (owner, origin, tech, ships), and each round's
        // ships and losses per fleet, so the "Everyone" dropdown can show each player's part.
        $attackerSide = $this->combatSide('attacker', $attackerFleetData, $battleReportModel->rounds ?? [], [
            'name' => $attacker_name, 'class' => $battleReportModel->attacker['character_class'] ?? null,
            'coords' => $attacker_planet_coords, 'weapons' => $attacker_weapons, 'shields' => $attacker_shields, 'armor' => $attacker_armor,
            'units' => $battleReportModel->attacker['units'] ?? [],
        ]);
        $defenderSide = $this->combatSide('defender', $defenderFleetData, $battleReportModel->rounds ?? [], [
            'name' => $defender_name, 'class' => $battleReportModel->defender['character_class'] ?? null,
            'coords' => $defenderPlanetCoords, 'weapons' => $defender_weapons, 'shields' => $defender_shields, 'armor' => $defender_armor,
            'units' => $battleReportModel->defender['units'] ?? [],
        ]);

        return [
            'actions' => $this->actionParams(),
            'attacker_combat_json' => $attackerSide['json'],
            'defender_combat_json' => $defenderSide['json'],
            'attacker_participants' => $attackerSide['participants'],
            'defender_participants' => $defenderSide['participants'],
            'subject' => $this->getSubject(),
            'from' => $this->getFrom(),
            'viewer_is_attacker' => $viewerIsAttacker,
            'report_datetime' => $this->getDateFormatted(),
            'attacker_name' => $attacker_name,
            'attacker_planet_name' => $attacker_planet_name,
            'attacker_planet_coords' => $attacker_planet_coords,
            'attacker_planet_type' => $attacker_planet_type,
            'defender_name' => $defender_name,
            'attacker_class' => ($winner === 'attacker') ? 'undermark' : (($winner === 'draw') ? 'middlemark' : 'overmark'),
            'defender_class' => ($winner === 'defender') ? 'undermark' : (($winner === 'draw') ? 'middlemark' : 'overmark'),
            'attacker_character_class' => isset($battleReportModel->attacker['character_class']) ? $battleReportModel->attacker['character_class'] : null,
            'defender_character_class' => isset($battleReportModel->defender['character_class']) ? $battleReportModel->defender['character_class'] : null,
            'defender_planet_name' => $defenderPlanetName,
            'defender_planet_coords' => $defenderPlanetCoords,
            'defender_planet_link' => route('galaxy.index', ['galaxy' => $defenderPlanetGalaxy, 'system' => $defenderPlanetSystem, 'position' => $defenderPlanetPos]),
            'attacker_losses' => AppUtil::formatNumberLong($attackerLosses),
            'defender_losses' => AppUtil::formatNumberLong($defenderLosses),
            'loot' => AppUtil::formatNumberShort($lootResources->sum()),
            'loot_resources' => $lootResources,
            // Lifeforms (reports from before food plunder have neither).
            'loot_food' => isset($battleReportModel->loot['food']) ? (int)$battleReportModel->loot['food'] : null,
            'defender_population_lost' => isset($battleReportModel->defender['population_lost']) ? (int)$battleReportModel->defender['population_lost'] : null,
            'loot_percentage' => $lootPercentage,
            'debris_sum_formatted' => AppUtil::formatNumberLong($debrisResources->sum()),
            'debris_resources' => $debrisResources,
            'debris_recyclers_needed' => $debrisRecyclersNeeded,
            'collected_debris_resources' => $collectedDebrisResources,
            'attacker_collected_debris_resources' => $attackerCollectedDebrisResources,
            'defender_collected_debris_resources' => $defenderCollectedDebrisResources,
            'remaining_debris_resources' => $remainingDebrisResources,
            'remaining_debris_recyclers_needed' => $remainingDebrisRecyclersNeeded,
            'total_reapers_used' => $totalReapersUsed,
            'wreckage_count' => $wreckageCount,
            'wreckage_units' => $wreckageUnits,
            'repaired_defenses_count' => $repairedDefensesCount,
            'repaired_defenses' => $repairedDefenses,
            'attacker_wreckage_count' => $attackerWreckageCount,
            'attacker_wreckage_units' => $attackerWreckageUnits,
            'moon_existed' => $moonExisted,
            'moon_chance' => $moonChance,
            'moon_created' => $moonCreated,
            'hamill_manoeuvre_triggered' => $hamillManoeuvreTriggered,
            'tactical_retreat_ratio' => $tacticalRetreatRatio,
            'tactical_retreat_defender_fled' => $tacticalRetreatDefenderFled,
            'tactical_retreat_deuterium_cost' => $tacticalRetreatDeuteriumCost,
            'tactical_retreat_deuterium_cost_formatted' => AppUtil::formatNumberLong($tacticalRetreatDeuteriumCost),
            'attacker_weapons' => $attacker_weapons,
            'attacker_shields' => $attacker_shields,
            'attacker_armor' => $attacker_armor,
            'defender_weapons' => $defender_weapons,
            'defender_shields' => $defender_shields,
            'defender_armor' => $defender_armor,
            'military_objects' => ObjectService::getMilitaryShipObjects(),
            'civil_objects' => ObjectService::getCivilShipObjects(),
            'defense_objects' => ObjectService::getDefenseObjects(),
            'attacker_units_start' => $attacker_units,
            'defender_units_start' => $defender_units,
            'rounds' => $rounds,
        ];
    }

    /**
     * One side's combat data in the shape live's combat report script reads (attackerJSON / defenderJSON): every
     * fleet as a member keyed by its fleet id, and per round each fleet's remaining ships and losses so far. Reports
     * without per-fleet data (single fleet, or older reports) get the whole side as one member.
     *
     * @param string $side 'attacker' or 'defender'.
     * @param array<int, array<string, mixed>> $fleets The side's fleets as stored in the report.
     * @param array<int, array<string, mixed>> $rounds The stored rounds.
     * @param array{name: string, class: mixed, coords: string, weapons: int|float, shields: int|float, armor: int|float, units: mixed} $whole
     * @return array{json: array<string, mixed>, participants: list<array{name: string, origins: list<array{coords: string, type: int, planet: string, ids: string}>}>}
     */
    private function combatSide(string $side, array $fleets, array $rounds, array $whole): array
    {
        $unitIds = function (array $units): array {
            $out = [];
            foreach ($units as $machineName => $amount) {
                try {
                    $out[(string)ObjectService::getUnitObjectByMachineName((string)$machineName)->id] = (int)$amount;
                } catch (Throwable) {
                    continue;
                }
            }
            return $out;
        };

        $members = [];
        $start = [];
        $names = [];
        if (count($fleets) > 1) {
            foreach ($fleets as $fleet) {
                $key = (string)(int)$fleet['fleet_mission_id'];
                try {
                    $name = $this->playerServiceFactory->make((int)$fleet['player_id'])->getUsername(false);
                } catch (Throwable) {
                    $name = (string)__('Unknown');
                }
                $names[$key] = $name;
                $start[$key] = $unitIds((array)($fleet['units_start'] ?? []));
                $members[$key] = [
                    'ownerName' => $name,
                    'ownerHomePlanet' => (string)($fleet['planet_name'] ?? ''),
                    'ownerCharacterClassName' => $fleet['character_class'] ?? '-',
                    'ownerID' => (int)$fleet['player_id'],
                    'ownerCoordinates' => $fleet['coordinates'] ?? '',
                    'ownerPlanetType' => (int)($fleet['planet_type'] ?? 1),
                    'fleetID' => (int)$fleet['fleet_mission_id'],
                    'armorPercentage' => (int)($fleet['armor_technology'] ?? 0) * 10,
                    'weaponPercentage' => (int)($fleet['weapon_technology'] ?? 0) * 10,
                    'shieldPercentage' => (int)($fleet['shielding_technology'] ?? 0) * 10,
                    'shipDetails' => array_map(fn (int $count) => ['count' => $count], $start[$key]),
                ];
            }
        } else {
            $key = (string)(int)($fleets[0]['fleet_mission_id'] ?? 0);
            $names[$key] = $whole['name'];
            $start[$key] = $unitIds((array)$whole['units']);
            $members[$key] = [
                'ownerName' => $whole['name'],
                'ownerCharacterClassName' => $whole['class'] ?? '-',
                'ownerID' => (int)($fleets[0]['player_id'] ?? 0),
                'ownerCoordinates' => $whole['coords'],
                'ownerPlanetType' => (int)($fleets[0]['planet_type'] ?? 1),
                'fleetID' => (int)$key,
                'armorPercentage' => (int)$whole['armor'],
                'weaponPercentage' => (int)$whole['weapons'],
                'shieldPercentage' => (int)$whole['shields'],
                'shipDetails' => array_map(fn (int $count) => ['count' => $count], $start[$key]),
            ];
        }

        // Round 0 is the start; each round lists every fleet's ships and losses so far. A round stored without
        // per-fleet data puts the whole side under the first fleet.
        $firstKey = (string)array_key_first($members);
        $combatRounds = [[
            'lossesInThisRound' => null,
            'statistic' => ['hits' => 0, 'absorbedDamage' => 0, 'fullStrength' => 0],
            'losses' => null,
            'ships' => $start,
        ]];
        foreach ($rounds as $round) {
            $shipsPerFleet = (array)($round[$side . '_ships_per_fleet'] ?? []);
            $lossesPerFleet = (array)($round[$side . '_losses_per_fleet'] ?? []);
            $ships = [];
            $losses = [];
            // Every ship type the fleet started with is listed, at 0 once it is gone (live's script only updates
            // the counts of the types it is given).
            if ($shipsPerFleet !== [] && count($members) > 1) {
                foreach (array_keys($members) as $key) {
                    $ships[$key] = array_replace(array_map(fn () => 0, $start[$key]), $unitIds((array)($shipsPerFleet[$key] ?? [])));
                    $losses[$key] = $unitIds((array)($lossesPerFleet[$key] ?? []));
                }
            } else {
                $ships[$firstKey] = array_replace(array_map(fn () => 0, $start[$firstKey] ?? []), $unitIds((array)($round[$side . '_ships'] ?? [])));
                $losses[$firstKey] = $unitIds((array)($round[$side . '_losses'] ?? []));
            }
            $combatRounds[] = [
                'lossesInThisRound' => [$firstKey => $unitIds((array)($round[$side . '_losses_in_this_round'] ?? []))],
                'statistic' => [
                    'hits' => (string)($round['hits_' . $side] ?? 0),
                    'absorbedDamage' => (string)($round['absorbed_damage_' . $side] ?? 0),
                    'fullStrength' => (string)($round['full_strength_' . $side] ?? 0),
                ],
                'losses' => $losses,
                'ships' => $ships,
            ];
        }

        // Dropdown entries as live's script reads them: one per player (value = the name), followed by one per
        // planet or moon their fleets came from (value = "name|fleet ids", with the coordinates).
        $participants = [];
        if (count($members) > 1) {
            $byName = [];
            foreach ($members as $key => $member) {
                $origin = $member['ownerCoordinates'] . '|' . $member['ownerPlanetType'];
                $byName[$names[$key]][$origin]['keys'][] = (string)$key;
                $byName[$names[$key]][$origin]['planet'] = (string)($member['ownerHomePlanet'] ?? '');
            }
            foreach ($byName as $name => $origins) {
                $rows = [];
                foreach ($origins as $origin => $entry) {
                    [$coords, $type] = explode('|', (string)$origin);
                    $rows[] = ['coords' => $coords, 'type' => (int)$type, 'planet' => $entry['planet'], 'ids' => implode(':', $entry['keys'])];
                }
                $participants[] = ['name' => (string)$name, 'origins' => $rows];
            }
        }

        return [
            'json' => ['member' => $members, 'combatRounds' => $combatRounds],
            'participants' => $participants,
        ];
    }
}
