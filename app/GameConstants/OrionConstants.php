<?php

namespace OGame\GameConstants;

/**
 * Constants of Orion: the Interstellar Anomaly Scanner (IAS), Lithium and the Control Centre.
 *
 * Every value carries the confidence label of the live parity audit (docs/live-parity.md section 9):
 * "live" values were read from the game itself, "players" values come from player reports and
 * "assumed" values are an OGameX choice where nothing is known. Keep each value here so it is easy
 * to change when better data appears.
 */
final class OrionConstants
{
    /**
     * Machine name of the Interstellar Anomaly Scanner (building id 45).
     */
    public const string IAS_MACHINE_NAME = 'interstellar_anomaly_scanner';

    /**
     * Lithium per hour of one scanner at 100% workload is
     * floor(LITHIUM_PER_HOUR_FACTOR × level × LITHIUM_PER_HOUR_BASE^level × economy speed). Live.
     */
    public const float LITHIUM_PER_HOUR_FACTOR = 15.36;

    /**
     * See LITHIUM_PER_HOUR_FACTOR. Live.
     */
    public const float LITHIUM_PER_HOUR_BASE = 1.1;

    /**
     * Lithium storage is this many hours of the Lithium per hour of all scanners at 100% workload
     * (168 = one week). Live: 18,502,008 = 168 × 110,131 and 137,009,880 = 168 × 815,535.
     */
    public const int LITHIUM_STORAGE_HOURS = 168;

    /**
     * Control Centre buildings (ids 4001–4007) by machine name, with the anomaly mission level that
     * has to be completed to unlock each one: 50, 100, … 350 in id order. Live.
     *
     * @var array<string, int>
     */
    public const array CONTROL_CENTRE_UNLOCK_MISSION_LEVEL = [
        'intergalactic_recovery_centre' => 50,
        'lithium_electrolysis_lab' => 100,
        'metal_recycling_unit' => 150,
        'crystal_finishing_station' => 200,
        'anomaly_analysis_centre' => 250,
        'high_pressure_deuterium_tanks' => 300,
        'catalytic_convertor' => 350,
    ];

    /**
     * Every Control Centre level builds in this many seconds, whatever the level. Live.
     */
    public const int CONTROL_CENTRE_BUILD_TIME_SECONDS = 1;

    /**
     * Metal Recycling Unit (4003): +0.2% metal rewards per level, summed over all planets. Players.
     */
    public const float METAL_RECYCLING_UNIT_BONUS_PER_LEVEL = 0.002;

    /**
     * Crystal Finishing Station (4004): +0.2% crystal rewards per level, summed over all planets. Players.
     */
    public const float CRYSTAL_FINISHING_STATION_BONUS_PER_LEVEL = 0.002;

    /**
     * High-Pressure Deuterium Tanks (4006): +0.2% deuterium rewards per level, summed over all planets,
     * applied when a wave pays. Live (one observation).
     */
    public const float HIGH_PRESSURE_DEUTERIUM_TANKS_BONUS_PER_LEVEL = 0.002;

    /**
     * Catalytic Convertor (4007): −0.05% per level off the conversion fee, summed over all planets and
     * taken straight off (fee × (1 − 0.0005 × levels)). Live for food conversion; applying it to metal,
     * crystal and deuterium conversion is assumed.
     */
    public const float CATALYTIC_CONVERTOR_FEE_CUT_PER_LEVEL = 0.0005;

    /**
     * Resource needed per Lithium when a scanner converts it, before the Catalytic Convertor cut:
     * 3 metal, 2 crystal or 1 deuterium. Live. (Food, 100 per Lithium on live, has no counterpart
     * because OGameX has no lifeforms.)
     *
     * @var array<string, int>
     */
    public const array CONVERSION_COST_PER_LITHIUM = [
        'metal' => 3,
        'crystal' => 2,
        'deuterium' => 1,
    ];

    /**
     * Highest conversion workload step: 10 steps of 10% (0% to 100%). Live.
     */
    public const int CONVERSION_MAX_PERCENT_STEP = 10;
}
