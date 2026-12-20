<?php

namespace OGame\GameMissions\BattleEngine\Models;

use OGame\GameObjects\Models\Units\UnitCollection;

/**
 * Class BattleResultRound.
 *
 * Model class that represents result of a battle round.
 */
class BattleResultRound
{
    /**
     * @var UnitCollection Unit losses of the attacker player until now which includes previous rounds.
     */
    public UnitCollection $attackerLosses;

    /**
     * @var UnitCollection Unit losses of the player in this round.
     */
    public UnitCollection $attackerLossesInRound;

    /**
     * @var array<int, UnitCollection> Cumulative losses per attacker fleet_mission_id.
     * Empty array for backward compatibility with single-attacker battles.
     */
    public array $attackerLossesPerFleet = [];

    /**
     * @var array<int, UnitCollection> Losses in THIS round per attacker fleet_mission_id.
     * Empty array for backward compatibility with single-attacker battles.
     */
    public array $attackerLossesInRoundPerFleet = [];

    /**
     * @var array<int, UnitCollection> Remaining ships per attacker fleet_mission_id.
     * Empty array for backward compatibility with single-attacker battles.
     */
    public array $attackerShipsPerFleet = [];

    /**
     * @var array<int, int> Hits made by each attacker fleet (keyed by fleet_mission_id).
     * Empty array for backward compatibility with single-attacker battles.
     */
    public array $hitsPerAttackerFleet = [];

    /**
     * @var array<int, int> Damage dealt by each attacker fleet (keyed by fleet_mission_id).
     * Empty array for backward compatibility with single-attacker battles.
     */
    public array $damagePerAttackerFleet = [];

    /**
     * @var array<int, UnitCollection> Remaining units per defending fleet (fleet_mission_id; 0 = the planet owner's
     * own ships and defences) at the end of this round.
     */
    public array $defenderShipsPerFleet = [];

    /**
     * @var array<int, UnitCollection> Cumulative losses per defending fleet (fleet_mission_id; 0 = planet owner).
     */
    public array $defenderLossesPerFleet = [];

    /**
     * @var array<int, UnitCollection> Losses in this round per defending fleet (fleet_mission_id; 0 = planet owner).
     */
    public array $defenderLossesInRoundPerFleet = [];

    /**
     * @var UnitCollection Unit losses of the defender until now which includes previous rounds.
     */
    public UnitCollection $defenderLosses;

    /**
     * @var UnitCollection Unit losses of the defender player in this round.
     */
    public UnitCollection $defenderLossesInRound;

    /**
     * @var int Total amount of hits the attacker made this round.
     */
    public int $hitsAttacker = 0;

    /**
     * @var int Total amount of hits the defender made this round.
     */
    public int $hitsDefender = 0;

    /**
     * @var int Total amount of damage absorbed by the attacker this round.
     */
    public int $absorbedDamageAttacker = 0;

    /**
     * @var int Total amount of damage absorbed by the defender this round.
     */
    public int $absorbedDamageDefender = 0;

    /**
     * @var int Total amount of full strength of the attacker at the start of the round.
     */
    public int $fullStrengthAttacker = 0;

    /**
     * @var int Total amount of full strength of the defender at the start of the round.
     */
    public int $fullStrengthDefender = 0;

    /**
     * @var UnitCollection The units of the attacker remaining at the end of the round.
     */
    public UnitCollection $attackerShips;

    /**
     * @var UnitCollection The units of the defender remaining at the end of the round.
     */
    public UnitCollection $defenderShips;
}
