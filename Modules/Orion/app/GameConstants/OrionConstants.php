<?php

namespace Modules\Orion\GameConstants;

use OGame\Services\NPCPlayerService;
use OGame\Services\PlanetService;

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
     * Extra fields every planet gets with Orion, for the Interstellar Anomaly Scanner (live: +50). Admin setting,
     * on by default.
     */
    public const int IAS_EXTRA_PLANET_FIELDS = 50;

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
     * Levels the "+10" button on a Control Centre tile builds in one go. Live.
     */
    public const int CONTROL_CENTRE_MULTI_BUILD_LEVELS = 10;

    /**
     * Metal Recycling Unit (4003): +0.2% metal rewards per level, summed over all planets. Players.
     */
    public const float METAL_RECYCLING_UNIT_BONUS_PER_LEVEL = 0.002;

    /**
     * Bonus per level of the Lithium Electrolysis Lab (Lithium), Intergalactic Recovery Centre (ships) and Anomaly
     * Analysis Centre (lifeform XP and artefacts), summed over all planets: 0.2%. Live: each planet's row on the
     * Control Centre overview is level × 0.2% (15 → 3%, 16 → 3.2%, 20 → 4%).
     */
    public const float CONTROL_CENTRE_DEFAULT_BONUS_PER_LEVEL = 0.002;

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
        'food' => 100,
    ];

    /**
     * Stored conversion choice for lifeform food (not a ResourceType: food is not a cargo or loot resource here).
     */
    public const string CONVERSION_FOOD = PlanetService::LITHIUM_CONVERSION_FOOD;

    /**
     * Highest conversion workload step: 10 steps of 10% (0% to 100%). Live.
     */
    public const int CONVERSION_MAX_PERCENT_STEP = PlanetService::LITHIUM_CONVERSION_MAX_PERCENT_STEP;

    /**
     * Scan ranges in systems around the selected planet or moon: 10, 50 or 150. The range changes the
     * distance of the offers only, not the scan cost. Live (whether it changes the rewards is open).
     *
     * @var array<int>
     */
    public const array SCAN_RANGES = [10, 50, 150];

    /**
     * Offers come at a level within ±20% of the chosen scan level and may exceed the highest
     * scannable level. Live.
     */
    public const float OFFER_LEVEL_SPREAD = 0.2;

    /**
     * Offers per scan before purchases. Assumed: one PTS scan showed three offers; the base count has
     * not been published.
     */
    public const int SCAN_RESULTS_BASE = 3;

    /**
     * Most scan results that can be bought on top of the base count. Invented, not live.
     */
    public const int SCAN_RESULTS_MAX_EXTRA = 3;

    /**
     * Concurrent anomaly missions at first ("Anomaly missions: 2 / 2"). Live.
     */
    public const int MISSION_SLOTS_BASE = 2;

    /**
     * Most concurrent anomaly missions, purchases included. Players.
     */
    public const int MISSION_SLOTS_MAX = 7;

    /**
     * Price of one more scan result: 300M metal, 150M crystal, 75M deuterium. Live for the first
     * purchase; whether later purchases cost more is not known, so every purchase costs this (assumed).
     *
     * @var array<string, int>
     */
    public const array SCAN_RESULT_PRICE = ['metal' => 300_000_000, 'crystal' => 150_000_000, 'deuterium' => 75_000_000];

    /**
     * Price of one more mission ("discovery") slot: 3M metal, 1.5M crystal, 0.75M deuterium. Live for
     * the first purchase; later purchases cost the same (assumed). That the "discovery slot" is the
     * concurrent mission slot is assumed.
     *
     * @var array<string, int>
     */
    public const array MISSION_SLOT_PRICE = ['metal' => 3_000_000, 'crystal' => 1_500_000, 'deuterium' => 750_000];

    /**
     * Reward value of an offer, in metal standard units:
     * claim cost × REWARD_VALUE_FACTOR × (waves + REWARD_WAVES_OFFSET) / REWARD_WAVES_OFFSET × type factor
     * (× 2 on PvP, × the General's bonus). Live, exact for delivery offers.
     */
    public const float REWARD_VALUE_FACTOR = 0.3;

    /**
     * See REWARD_VALUE_FACTOR. Live.
     */
    public const int REWARD_WAVES_OFFSET = 50;

    /**
     * Worth of one unit of metal, crystal and deuterium in metal standard units when the reward value
     * is paid out in resources (1 / 1.5 / 3). Live: the delivery rewards fit these rates exactly.
     *
     * @var array<string, float>
     */
    public const array REWARD_RESOURCE_WORTH = ['metal' => 1.0, 'crystal' => 1.5, 'deuterium' => 3.0];

    /**
     * General class bonus on PvE anomaly rewards (+100%). Live: one General's PvE and PvP collections both paid
     * 2.0 to 2.09 × a Discoverer's for the same offer, at 0% class enhancement (the class page lists
     * "Increased Anomaly Loot 50%"; the rewards say double).
     */
    public const float GENERAL_PVE_REWARD_FACTOR = 2.0;

    /**
     * General class bonus on PvP anomaly rewards (+100%, live as for PvE). Both General bonuses scale with the
     * lifeform class enhancement: 1 + bonus × (1 + enhancement) (the scaling is assumed).
     */
    public const float GENERAL_PVP_REWARD_FACTOR = 2.0;

    /**
     * The ship_share that marks a mixed offer. An offer pays resources only, ships only or both (live), rolled per
     * offer by its type (AnomalyOfferGenerator::REWARD_FORMS); of the deliveries only the Mysterious Cloud Nebula
     * pays ships (live), as Small Cargos (DELIVERY_REWARD_SHIP).
     * A mixed offer pays each wave either all ships or all resources, never both (live: 27 anomalies, no
     * wave paid both); which waves pay ships is fixed at scan time (the wave fleet's 'ships' flag).
     */
    public const float MIXED_SHIP_SHARE = 0.5;

    /**
     * Chance that a wave of a mixed offer pays ships (live: 40% of the waves of 20 mixed anomalies).
     */
    public const float MIXED_SHIP_WAVE_CHANCE = 0.4;

    /**
     * A ship wave of a mixed offer pays ships worth this share of its part of the value × the Recovery Centre
     * factor (live: about 0.96 over 33 such waves, against 0.75 for ships-only offers); its resource waves pay
     * their part of the value in resources (live: about 1.0 × the Control Centre factor).
     */
    public const float MIXED_SHIP_VALUE_FACTOR = 0.96;

    /**
     * The ships a ships-only offer pays are worth this share of its reward value (class bonus included) at
     * shipyard cost in metal standard units (metal 1, crystal 1.5, deuterium 3), times the Recovery Centre
     * factor. Live: 119 ships-only collections of one Discoverer account paid 0.75 to 0.78 of the value
     * × Recovery Centre on PvE and PvP alike.
     */
    public const float SHIP_REWARD_VALUE_FACTOR = 0.75;

    /**
     * Offer types: in-game English name, type factor of the reward value (live: logged offers of three accounts fit
     * these exactly once each day's Control Centre bonus is taken out, for every type seen with resources: Delivery
     * and Resource 13, Medium Alien Encounter 13, Small Alien Encounter 12, Alien Encounter 18, Valuable Delivery 11,
     * Medium Pirate Encounter 14, Rescue 15, Pirate Hideout, Special Merchant and Alien Flagship 20, Mysterious Cloud
     * Nebula 13, Chaos Mission 25; the rest are a community guide's table. The Chaos Mission's comes from a setting,
     * default 25, so the entry here is null), the share of the resource part paid as metal, crystal and deuterium, whether its waves
     * are NPC fleets to fight, and the NPC fleet kind (AnomalyWaveFleetGenerator). How much of an offer's value
     * is paid as ships is rolled per offer (its ship_share).
     * - Live: Delivery: Metal / Crystal / Deuterium all of one resource; Valuable Delivery 37.5% / 33.25% / 29.25%
     *   (one offer). Delivery types: the three deliveries, Valuable Delivery, Lost Deliveries and the Mysterious
     *   Cloud Nebula (players); every other type is combat (players).
     * - Assumed: Resource: X pays all of one resource (from the name); every other type with resources uses the
     *   Valuable Delivery split.
     * - Live: Lifeform Rescue's waves also pay lifeform experience and artefacts (LIFEFORM_RESCUE_*). Not built: the
     *   Special Merchant's premium items; it pays resources like the other combat types.
     * - Whether an offer pays resources, ships or both depends on its type (live): AnomalyOfferGenerator::REWARD_FORMS.
     *
     * @var array<string, array{name: string, factor: float|null, shares: array<string, float>, combat: bool, fleet: string|null, lifeform?: bool}>
     */
    public const array OFFER_TYPES = [
        'delivery_metal' => [
            'name' => 'Delivery: Metal',
            'factor' => 13.0,
            'shares' => ['metal' => 1.0, 'crystal' => 0.0, 'deuterium' => 0.0],
            'combat' => false,
            'fleet' => null,
        ],
        'delivery_crystal' => [
            'name' => 'Delivery: Crystal',
            'factor' => 13.0,
            'shares' => ['metal' => 0.0, 'crystal' => 1.0, 'deuterium' => 0.0],
            'combat' => false,
            'fleet' => null,
        ],
        'delivery_deuterium' => [
            'name' => 'Delivery: Deuterium',
            'factor' => 13.0,
            'shares' => ['metal' => 0.0, 'crystal' => 0.0, 'deuterium' => 1.0],
            'combat' => false,
            'fleet' => null,
        ],
        'valuable_delivery' => [
            'name' => 'Valuable Delivery',
            'factor' => 11.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => false,
            'fleet' => null,
        ],
        'lost_deliveries' => [
            'name' => 'Lost Deliveries',
            'factor' => 14.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => false,
            'fleet' => null,
        ],
        'mysterious_cloud_nebula' => [
            'name' => 'Mysterious Cloud Nebula',
            'factor' => 13.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => false,
            'fleet' => null,
        ],
        'resource_metal' => [
            'name' => 'Resource: Metal',
            'factor' => 13.0,
            'shares' => ['metal' => 1.0, 'crystal' => 0.0, 'deuterium' => 0.0],
            'combat' => true,
            'fleet' => 'pirate',
        ],
        'resource_crystal' => [
            'name' => 'Resource: Crystal',
            'factor' => 13.0,
            'shares' => ['metal' => 0.0, 'crystal' => 1.0, 'deuterium' => 0.0],
            'combat' => true,
            'fleet' => 'pirate',
        ],
        'resource_deuterium' => [
            'name' => 'Resource: Deuterium',
            'factor' => 13.0,
            'shares' => ['metal' => 0.0, 'crystal' => 0.0, 'deuterium' => 1.0],
            'combat' => true,
            'fleet' => 'pirate',
        ],
        'small_alien_encounter' => [
            'name' => 'Small Alien Encounter',
            'factor' => 12.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'alien',
        ],
        'medium_alien_encounter' => [
            'name' => 'Medium Alien Encounter',
            'factor' => 13.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'alien',
        ],
        'alien_encounter' => [
            'name' => 'Alien Encounter',
            'factor' => 18.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'alien',
        ],
        'alien_flagship' => [
            'name' => 'Alien Flagship',
            'factor' => 20.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'alien_flagship',
        ],
        'small_pirate_encounter' => [
            'name' => 'Small Pirate Encounter',
            'factor' => 18.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'pirate',
        ],
        'medium_pirate_encounter' => [
            'name' => 'Medium Pirate Encounter',
            'factor' => 14.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'pirate',
        ],
        'pirate_hideout' => [
            'name' => 'Pirate Hideout',
            'factor' => 20.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'hideout',
        ],
        'fighter_patrol' => [
            'name' => 'Fighter Patrol',
            'factor' => 16.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'fighter_patrol',
        ],
        'fighter_squadron' => [
            'name' => 'Fighter Squadron',
            'factor' => 20.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'fighter_patrol',
        ],
        'fighter_armada' => [
            'name' => 'Fighter Armada',
            'factor' => 26.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'fighter_patrol',
        ],
        'defend' => [
            'name' => 'Defend',
            'factor' => 9.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'defend',
        ],
        'chaos_mission' => [
            'name' => 'Chaos Mission',
            'factor' => null,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'chaos',
        ],
        'rescue' => [
            'name' => 'Rescue',
            'factor' => 15.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'defend',
        ],
        'lost_wreckage' => [
            'name' => 'Lost Wreckage',
            'factor' => 10.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'defend',
        ],
        'special_merchant' => [
            'name' => 'Special Merchant',
            'factor' => 20.0,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'pirate',
        ],
        'lifeform_rescue' => [
            'name' => 'Lifeform Rescue',
            'factor' => 9.75,
            'shares' => ['metal' => 0.375, 'crystal' => 0.3325, 'deuterium' => 0.2925],
            'combat' => true,
            'fleet' => 'alien',
            'lifeform' => true,
        ],
    ];

    /**
     * Lifeform Rescue (live, 58 logged scans and 48 waves of three accounts): every won wave pays lifeform experience,
     * a random amount from 1 to 10 times level × stars × the Anomaly Analysis Centre factor (shown as the sum over all
     * waves); some waves that would pay resources pay artefacts instead, a random amount from 0.1 to 1 times level ×
     * the same factor. Uniform draws are assumed.
     */
    public const int LIFEFORM_RESCUE_XP_PER_LEVEL_AND_STAR = 10;

    /**
     * See LIFEFORM_RESCUE_XP_PER_LEVEL_AND_STAR: the most artefacts an artefact wave pays per mission level.
     */
    public const int LIFEFORM_RESCUE_ARTEFACTS_PER_LEVEL = 1;

    /**
     * The lowest draw of either, as a share of the highest (live: every listed range is 1 : 10).
     */
    public const float LIFEFORM_RESCUE_MIN_SHARE = 0.1;

    /**
     * Chance that a Lifeform Rescue wave that would pay resources pays artefacts (live: 13 of the 32 logged waves that
     * paid no ships).
     */
    public const float LIFEFORM_RESCUE_ARTEFACT_WAVE_CHANCE = 0.4;

    /**
     * Share of every ship type of a combat wave that the wave pays, before the Intergalactic Recovery
     * Centre: 12.5%, times (1 + 0.2% × summed Recovery Centre levels), rounded down, at least 1 of each
     * type the wave had (players' fit to one account's logged waves: 16.35% at about 154 levels, e.g.
     * 34,009 Light Fighters paid 5,560; 4 Deathstars paid 1). The same share on PvE and PvP (live), so the
     * PvP doubling and the class bonus make the waves larger instead: a wave is sized at scan time so that
     * this share of it is worth 0.75 × its equal part of the offer's whole value at shipyard cost (see
     * AnomalyWaveFleetGenerator). That is what a ships-only offer pays (the live waves were ships-only); a mixed
     * offer pays this share × its ship share, a resources-only offer none. Defences pay nothing (live).
     */
    public const float SHIP_REWARD_SHARE = 0.125;

    /**
     * The ship a delivery's ship wave brings: its convoy is made of these and pays SHIP_REWARD_SHARE of them like a
     * combat wave pays of its fleet. Live: a Mysterious Cloud Nebula (level 545, PvP, 1 wave, 952,674 Lithium) paid
     * 1,478 Small Cargos, 0.75 × its value × the Recovery Centre at shipyard cost, as ships-only combat offers do.
     */
    public const string DELIVERY_REWARD_SHIP = 'small_cargo';

    /**
     * NPC player id of the anomaly waves in OGameX battle reports. Live reports show the attacker as
     * "Deep space" with player id 99999; OGameX gives NPCs negative ids (-1 pirates, -2 aliens).
     */
    public const int WAVE_NPC_PLAYER_ID = NPCPlayerService::DEEP_SPACE_PLAYER_ID;

    /**
     * Uncollected rewards disappear one hour after the last wave. Live.
     */
    public const int REWARD_EXPIRY_SECONDS = 3600;

    /**
     * Ships a delivery fleet may hold an anomaly with. Any other ship (a warship) makes the convoy flee
     * and the wave's rewards are forfeited (live). Which ships count as warships is assumed: OGame's
     * combat ships (Pathfinder and Reaper included) are warships, its civil ships are not.
     *
     * @var array<string>
     */
    public const array DELIVERY_ALLOWED_SHIPS = ['small_cargo', 'large_cargo', 'colony_ship', 'recycler', 'espionage_probe'];

    /**
     * Mission id of "Anomaly Encounter", the fleet flying to and holding an anomaly. Live.
     */
    public const int MISSION_ANOMALY_ENCOUNTER = 14;

    /**
     * Mission id of "Anomaly Reward Delivery", the transport bringing collected rewards home. Live.
     */
    public const int MISSION_ANOMALY_REWARD_DELIVERY = 20;

    /**
     * Mission id of "Attack": on a PvP anomaly it attacks the fleets holding it (live).
     */
    public const int MISSION_ATTACK = 1;

    /**
     * Mission id of "ACS Attack", an attack that is part of a fleet union. Unions cannot be formed against an anomaly
     * any more; one already underway counts as an attack.
     */
    public const int MISSION_ACS_ATTACK = 2;

    /**
     * The reward transport starts at this position (deep space) of the receiving body's system. Live.
     */
    public const int REWARD_DELIVERY_POSITION = 16;

    /**
     * The reward transport takes about 20 minutes. Live (approximate; whether it scales with the
     * fleet speed is not known).
     */
    public const int REWARD_DELIVERY_SECONDS = 1200;

    /**
     * The reward transport is shown as Large Cargos: ceil(resources / 25,000). Live.
     */
    public const int REWARD_DELIVERY_CARGO_PER_SHIP = 25_000;
}
