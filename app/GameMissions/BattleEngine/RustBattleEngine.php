<?php

namespace OGame\GameMissions\BattleEngine;

use FFI;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\BattleResult;
use OGame\GameMissions\BattleEngine\Models\BattleResultRound;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;
use RuntimeException;
use stdClass;

/**
 * Class RustBattleEngine.
 *
 * This class is responsible for handling the battle logic in the game, used primarily
 * by the AttackMission class. This is the Rust version of the BattleEngine which calls
 * the Rust battle engine library for improved memory usage and performance.
 *
 * @package OGame\GameMissions\BattleEngine
 */
class RustBattleEngine extends BattleEngine
{
    private const int MAX_UNIT_AMOUNT = 4_294_967_295;

    /** Memory the library needs for every single unit of both sides. */
    private const int BYTES_PER_UNIT = 12;

    /**
     * @var FFI The FFI instance used to call the Rust battle engine.
     */
    private FFI $ffi;

    /**
     * RustBattleEngine constructor.
     *
     * @param array<AttackerFleet> $attackers All attacking fleets.
     * @param PlanetService $defenderPlanet The planet of the defender player (used for loot, moon calculation).
     * @param array<DefenderFleet> $defenders All defending fleets (planet owner + ACS defend fleets).
     * @param SettingsService $settings The settings service.
     */
    public function __construct(array $attackers, PlanetService $defenderPlanet, array $defenders, SettingsService $settings)
    {
        parent::__construct($attackers, $defenderPlanet, $defenders, $settings);

        $this->ffi = FFI::cdef(
            "char* fight_battle_rounds(const char* input_json);
            void free_battle_result(char* ptr);",
            base_path('storage/rust-libs/libbattle_engine_ffi.so')
        );
    }

    /**
     * Fight the battle in max 6 rounds.
     *
     * @param BattleResult $result
     * @return array<BattleResultRound>
     */
    protected function fightBattleRounds(BattleResult $result): array
    {
        // Convert PHP battle units to format expected by Rust
        $input = $this->prepareBattleInput($result);
        $this->checkMemory($input);

        // Convert to JSON
        $inputJson = json_encode($input);

        // Call Rust function
        // @phpstan-ignore-next-line
        $outputPtr = $this->ffi->fight_battle_rounds($inputJson);
        $output = FFI::string($outputPtr);

        // Free the Rust-allocated result buffer. Without this every battle
        // leaks its output for the lifetime of the PHP process.
        // @phpstan-ignore-next-line
        $this->ffi->free_battle_result($outputPtr);

        // Parse JSON response
        $battleOutput = json_decode($output, true);

        // Convert Rust output back to PHP battle rounds
        $rounds = $this->convertBattleOutput($result, $battleOutput);

        // Handle case where no battle occurred - all fleets keep their units
        if (count($rounds) === 0) {
            foreach ($result->attackerFleetResults as $fleetResult) {
                $fleetResult->unitsResult = clone $fleetResult->unitsStart;
                $fleetResult->completelyDestroyed = false;
            }
            foreach ($result->defenderFleetResults as $fleetResult) {
                $fleetResult->unitsResult = clone $fleetResult->unitsStart;
                $fleetResult->completelyDestroyed = false;
            }
        }

        return $rounds;
    }

    /**
     * The Rust library reads amounts as unsigned 32-bit integers. A larger one would end the whole PHP process there,
     * so refuse it here with an exception that the mission processing can handle.
     *
     * @param int $amount
     * @return int
     */
    private function checkedAmount(int $amount): int
    {
        if ($amount > self::MAX_UNIT_AMOUNT) {
            throw new RuntimeException('The Rust battle engine supports at most ' . self::MAX_UNIT_AMOUNT . ' units of a type per fleet, got ' . $amount . '.');
        }

        return $amount;
    }

    /**
     * The library fights with every unit on its own. A battle that doesn't fit in the server's memory would end the
     * PHP process, so refuse it here as well.
     *
     * @param array{attacker_fleets: array<stdClass>, defender_fleets: array<stdClass>} $input
     * @return void
     */
    private function checkMemory(array $input): void
    {
        $units = 0;
        foreach ([...$input['attacker_fleets'], ...$input['defender_fleets']] as $fleet) {
            $units += array_sum(array_column((array)$fleet->units, 'amount'));
        }
        $available = $this->availableMemory();
        if ($available !== null && $units * self::BYTES_PER_UNIT > $available) {
            throw new RuntimeException('Not enough memory on the server for a battle of ' . $units . ' units.');
        }
    }

    /**
     * Free memory in bytes, or null when the system doesn't tell.
     *
     * @return int|null
     */
    protected function availableMemory(): int|null
    {
        $info = @file_get_contents('/proc/meminfo');
        if ($info === false || !preg_match('/^MemAvailable:\s+(\d+) kB/m', $info, $matches)) {
            return null;
        }
        $available = (int)$matches[1] * 1024;

        // A container can have a lower limit of its own.
        $limit = trim((string)@file_get_contents('/sys/fs/cgroup/memory.max'));
        $used = trim((string)@file_get_contents('/sys/fs/cgroup/memory.current'));
        if (ctype_digit($limit) && ctype_digit($used)) {
            $available = min($available, max(0, (int)$limit - (int)$used));
        }

        return $available;
    }

    /**
     * Prepare the battle input for the Rust battle engine.
     *
     * @param BattleResult $result
     * @return array{attacker_fleets: array<stdClass>, defender_fleets: array<stdClass>} Structure for JSON serialization to Rust battle engine
     */
    private function prepareBattleInput(BattleResult $result): array
    {
        // Build attacker fleets
        $attackerFleets = [];
        foreach ($this->attackers as $attackerFleet) {
            $attackerUnits = new stdClass();
            foreach ($attackerFleet->units->units as $unit) {
                $rapidfire = new stdClass();
                foreach ($unit->unitObject->rapidfire as $rapidfireObject) {
                    $targetUnit = ObjectService::getUnitObjectByMachineName($rapidfireObject->object_machine_name);
                    $rapidfire->{$targetUnit->id} = $rapidfireObject->amount;
                }

                $attackerUnits->{$unit->unitObject->id} = (object)[
                    'unit_id' => $unit->unitObject->id,
                    'amount' => $this->checkedAmount($unit->amount),
                    'shield_points' => $unit->unitObject->properties->shield->calculate($attackerFleet->player)->totalValue,
                    'attack_power' => $unit->unitObject->properties->attack->calculate($attackerFleet->player)->totalValue,
                    'hull_plating' => floor($unit->unitObject->properties->structural_integrity->calculate($attackerFleet->player)->totalValue / 10),
                    'rapidfire' => $rapidfire,
                ];
            }

            $attackerFleets[] = (object)[
                'fleet_mission_id' => $attackerFleet->fleetMissionId,
                'owner_id' => max(0, $attackerFleet->ownerId), // Ensure non-negative for u32
                'units' => $attackerUnits,
            ];
        }

        // Build defender fleets (planet owner + ACS defend fleets). Each fleet fights with its own owner's tech,
        // like the PHP engine (live: every fleet in a combat report carries its owner's weapon/shield/armour).
        $planetOwner = $this->defenderPlanet->getPlayer();
        if ($planetOwner === null) {
            throw new RuntimeException('Battle defender planet has no owner.');
        }
        $fleetOwners = [];
        foreach ($this->defenders as $defenderFleet) {
            $fleetOwners[$defenderFleet->fleetMissionId . '|' . $defenderFleet->ownerId] = $defenderFleet->player;
        }
        $defenderFleets = [];
        foreach ($result->defenderFleetResults as $fleetResult) {
            $defenderPlayer = $fleetOwners[$fleetResult->fleetMissionId . '|' . $fleetResult->ownerId] ?? $planetOwner;
            $defenderUnits = new stdClass();
            foreach ($fleetResult->unitsStart->units as $unit) {
                $rapidfire = new stdClass();
                foreach ($unit->unitObject->rapidfire as $rapidfireObject) {
                    $targetUnit = ObjectService::getUnitObjectByMachineName($rapidfireObject->object_machine_name);
                    $rapidfire->{$targetUnit->id} = $rapidfireObject->amount;
                }

                $defenderUnits->{$unit->unitObject->id} = (object)[
                    'unit_id' => $unit->unitObject->id,
                    'amount' => $this->checkedAmount($unit->amount),
                    'shield_points' => $unit->unitObject->properties->shield->calculate($defenderPlayer)->totalValue,
                    'attack_power' => $unit->unitObject->properties->attack->calculate($defenderPlayer)->totalValue,
                    'hull_plating' => floor($unit->unitObject->properties->structural_integrity->calculate($defenderPlayer)->totalValue / 10),
                    'rapidfire' => $rapidfire,
                ];
            }

            $defenderFleets[] = (object)[
                'fleet_mission_id' => $fleetResult->fleetMissionId,
                'owner_id' => max(0, $fleetResult->ownerId), // Ensure non-negative for u32
                'units' => $defenderUnits,
            ];
        }

        return [
            'attacker_fleets' => $attackerFleets,
            'defender_fleets' => $defenderFleets,
        ];
    }

    /**
     * Convert the battle output from Rust to PHP and populate per-fleet results.
     *
     * @param BattleResult $result The battle result to populate with fleet results
     * @param array<string, list<array<string, float|int|string>>> $battleOutput
     * @return array<BattleResultRound>
     */
    private function convertBattleOutput(BattleResult $result, array $battleOutput): array
    {
        $rounds = [];
        foreach ($battleOutput['rounds'] as $roundData) {
            $round = new BattleResultRound();

            // Initialize collections.
            $round->attackerShips = new UnitCollection();
            $round->defenderShips = new UnitCollection();
            $round->attackerLosses = new UnitCollection();
            $round->attackerLossesInRound = new UnitCollection();
            $round->defenderLosses = new UnitCollection();
            $round->defenderLossesInRound = new UnitCollection();

            // Convert unit arrays to UnitCollections.
            if (isset($roundData['attacker_ships']) && is_array($roundData['attacker_ships'])) {
                $round->attackerShips = $this->convertUnitArrayToUnitCollection($roundData['attacker_ships']);
            }

            if (isset($roundData['defender_ships']) && is_array($roundData['defender_ships'])) {
                $round->defenderShips = $this->convertUnitArrayToUnitCollection($roundData['defender_ships']);
            }

            if (isset($roundData['attacker_losses']) && is_array($roundData['attacker_losses'])) {
                $round->attackerLosses = $this->convertUnitArrayToUnitCollection($roundData['attacker_losses']);
            }

            if (isset($roundData['attacker_losses_in_round']) && is_array($roundData['attacker_losses_in_round'])) {
                $round->attackerLossesInRound = $this->convertUnitArrayToUnitCollection($roundData['attacker_losses_in_round']);
            }

            if (isset($roundData['defender_losses']) && is_array($roundData['defender_losses'])) {
                $round->defenderLosses = $this->convertUnitArrayToUnitCollection($roundData['defender_losses']);
            }

            if (isset($roundData['defender_losses_in_round']) && is_array($roundData['defender_losses_in_round'])) {
                $round->defenderLossesInRound = $this->convertUnitArrayToUnitCollection($roundData['defender_losses_in_round']);
            }

            // Extract other properties.
            $round->hitsAttacker = (int)($roundData['hits_attacker'] ?? 0);
            $round->hitsDefender = (int)($roundData['hits_defender'] ?? 0);
            $round->absorbedDamageAttacker = (int)($roundData['absorbed_damage_attacker'] ?? 0);
            $round->absorbedDamageDefender = (int)($roundData['absorbed_damage_defender'] ?? 0);
            $round->fullStrengthAttacker = (int)($roundData['full_strength_attacker'] ?? 0);
            $round->fullStrengthDefender = (int)($roundData['full_strength_defender'] ?? 0);

            // Populate per-fleet results from Rust (use last round for final results)
            if (isset($roundData['attacker_fleet_results']) && is_array($roundData['attacker_fleet_results'])) {
                foreach ($roundData['attacker_fleet_results'] as $fleetResult) {
                    $fleetMissionId = (int)$fleetResult['fleet_mission_id'];
                    $ownerId = (int)$fleetResult['owner_id'];

                    // Find the corresponding fleet result in the BattleResult
                    foreach ($result->attackerFleetResults as $attackerFleetResult) {
                        if ($attackerFleetResult->fleetMissionId === $fleetMissionId && $attackerFleetResult->playerId === $ownerId) {
                            // Populate units_result from Rust data
                            if (isset($fleetResult['units_result']) && is_array($fleetResult['units_result'])) {
                                $attackerFleetResult->unitsResult = $this->convertUnitArrayToUnitCollection($fleetResult['units_result']);
                                $round->attackerShipsPerFleet[$fleetMissionId] = $this->convertUnitArrayToUnitCollection($fleetResult['units_result']);
                            }
                            if (isset($fleetResult['units_lost']) && is_array($fleetResult['units_lost'])) {
                                $round->attackerLossesPerFleet[$fleetMissionId] = $this->convertUnitArrayToUnitCollection($fleetResult['units_lost']);
                            }

                            // Populate units_lost from Rust data
                            if (isset($fleetResult['units_lost']) && is_array($fleetResult['units_lost'])) {
                                $attackerFleetResult->unitsLost = $this->convertUnitArrayToUnitCollection($fleetResult['units_lost']);
                            }

                            // Check if completely destroyed
                            $attackerFleetResult->completelyDestroyed = $attackerFleetResult->unitsResult->getAmount() === 0;
                            break;
                        }
                    }
                }
            }

            if (isset($roundData['defender_fleet_results']) && is_array($roundData['defender_fleet_results'])) {
                foreach ($roundData['defender_fleet_results'] as $fleetResult) {
                    $fleetMissionId = (int)$fleetResult['fleet_mission_id'];
                    $ownerId = (int)$fleetResult['owner_id'];

                    // Find the corresponding fleet result in the BattleResult
                    foreach ($result->defenderFleetResults as $defenderFleetResult) {
                        // Note: NPC owner IDs are negative (-1/-2) in PHP but clamped to 0 when sent to Rust.
                        // Use max(0, ...) here to match the same clamping applied in prepareBattleInput().
                        if ($defenderFleetResult->fleetMissionId === $fleetMissionId && max(0, $defenderFleetResult->ownerId) === $ownerId) {
                            // Populate units_result from Rust data
                            if (isset($fleetResult['units_result']) && is_array($fleetResult['units_result'])) {
                                $defenderFleetResult->unitsResult = $this->convertUnitArrayToUnitCollection($fleetResult['units_result']);
                                $round->defenderShipsPerFleet[$fleetMissionId] = $this->convertUnitArrayToUnitCollection($fleetResult['units_result']);
                            }
                            if (isset($fleetResult['units_lost']) && is_array($fleetResult['units_lost'])) {
                                $round->defenderLossesPerFleet[$fleetMissionId] = $this->convertUnitArrayToUnitCollection($fleetResult['units_lost']);
                            }

                            // Populate units_lost from Rust data
                            if (isset($fleetResult['units_lost']) && is_array($fleetResult['units_lost'])) {
                                $defenderFleetResult->unitsLost = $this->convertUnitArrayToUnitCollection($fleetResult['units_lost']);
                            }

                            // Check if completely destroyed
                            $defenderFleetResult->completelyDestroyed = $defenderFleetResult->unitsResult->getAmount() === 0;
                            break;
                        }
                    }
                }
            }

            $rounds[] = $round;
        }
        return $rounds;
    }

    /**
     * Convert unit array received from the Rust FFI output to a UnitCollection.
     *
     * @param array<array<string, float|int|string>> $unitData
     * @return UnitCollection
     */
    private function convertUnitArrayToUnitCollection(array $unitData): UnitCollection
    {
        $unitCollection = new UnitCollection();
        foreach ($unitData as $unit) {
            $unitObject = ObjectService::getUnitObjectById((int)$unit['unit_id']);
            $unitCollection->addUnit($unitObject, (int)$unit['amount']);
        }
        return $unitCollection;
    }
}
