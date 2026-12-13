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
}
