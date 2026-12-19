<?php

namespace Modules\Orion\Services;

use Modules\Orion\GameConstants\OrionConstants;
use OGame\Services\ObjectService;
use Random\Randomizer;

/**
 * Builds the NPC fleets of the waves of a combat anomaly offer. The fleets are fixed when the offer is
 * scanned, so the listed "Random Ships" range is what a full collection brings.
 *
 * Live (382 anomaly fights of two en-283 players, levels about 300 to 740, matched to their mission types
 * where known): within one anomaly every wave is worth the same and has the same weapon, shielding and armour
 * levels, but each wave draws its own fleet from a set of recurring templates (one wave all Heavy Fighters,
 * the next a capital-ship mix, the next Light Fighters and Cruisers). Fighter Patrol draws only fighter
 * templates; Pirate Hideout waves bring defences; Chaos Mission (one 7-wave mission) mixed defence waves
 * into the usual ones; every other combat type draws from the same general pool. Defences are part of the
 * wave's value (a defence wave was worth the same as the others), and pay nothing. NPC units use the usual
 * formulas with the three tech levels and no class.
 *
 * Sizing (players' figures combined): a wave pays 12.5% (× the Recovery Centre bonus) of every ship type it has,
 * and the ships a ships-only offer pays are worth 0.75 × its reward value at shipyard cost (live). So each wave
 * is worth (ship value ÷ waves) × 0.75 ÷ 0.125 at shipyard cost in metal standard units.
 *
 * Invented, not live: the level at which each unit type appears (all live fights were at level 300 or more;
 * a level-10 pirate wave was 9 Small Cargos and 21 Light Fighters), how often Chaos Mission waves bring
 * defences (inferred), and the NPC techs of the types without a live fight. Keep every invented value here so it is easy to change.
 */
class AnomalyWaveFleetGenerator
{
    /**
     * The NPC's weapon, shielding and armour levels against the owner's at scan time: each drawn uniformly from
     * [min, max] levels off the owner's own, once per anomaly. Live (95 anomaly fights, levels 287 to 649) shows
     * no link to the anomaly level or to PvP, only to the type:
     * - most types: -4 to +4 (mean about 0);
     * - Alien Encounter: +4 to +7 on all three (7 anomalies);
     * - Pirate Hideout, Special Merchant, Defend: +1 to +6 (5 anomalies, so rough);
     * - Fighter Patrol: weapon -5 to 0, shielding -9 to 0, armour -12 to -1 (8 anomalies).
     * Invented: Chaos Mission and Alien Flagship take the Alien Encounter range (no live fight),
     * Fighter Squadron and Fighter Armada the Fighter Patrol range.
     */
    public const array TECH_OFFSET_DEFAULT = ['weapon' => [-4, 4], 'shield' => [-4, 4], 'armor' => [-4, 4]];

    /** @var array<string, array{weapon: array{int, int}, shield: array{int, int}, armor: array{int, int}}> */
    public const array TECH_OFFSETS = [
        'alien_encounter' => ['weapon' => [4, 7], 'shield' => [4, 7], 'armor' => [4, 7]],
        'chaos_mission' => ['weapon' => [4, 7], 'shield' => [4, 7], 'armor' => [4, 7]],
        'alien_flagship' => ['weapon' => [4, 7], 'shield' => [4, 7], 'armor' => [4, 7]],
        'pirate_hideout' => ['weapon' => [1, 6], 'shield' => [1, 6], 'armor' => [1, 6]],
        'special_merchant' => ['weapon' => [1, 6], 'shield' => [1, 6], 'armor' => [1, 6]],
        'defend' => ['weapon' => [1, 6], 'shield' => [1, 6], 'armor' => [1, 6]],
        'fighter_patrol' => ['weapon' => [-5, 0], 'shield' => [-9, 0], 'armor' => [-12, -1]],
        'fighter_squadron' => ['weapon' => [-5, 0], 'shield' => [-9, 0], 'armor' => [-12, -1]],
        'fighter_armada' => ['weapon' => [-5, 0], 'shield' => [-9, 0], 'armor' => [-12, -1]],
    ];

    /**
     * Live wave templates by pool: [how often live showed it, [unit => share of the wave's value in %]].
     * The shares are the means over the live waves of that template (shipyard cost, metal standard units).
     * Deathstars are rounded up to whole ships (live: a Deathstar wave is worth its siblings' value plus that
     * rounding, down to one Deathstar on a 2.5M wave); every other unit is rounded down. Fighter Patrol's
     * weights are its 22 matched live waves; the general pool is every other wave. Five live waves of Small
     * Cargos only (mission type unknown) are left out.
     *
     * @var array<string, list<array{0: int, 1: array<string, int>}>>
     */
    public const array WAVE_TEMPLATES = [
        'fighter_patrol' => [
            [7, ['light_fighter' => 52, 'cruiser' => 48]],
            [6, ['light_fighter' => 100]],
            [6, ['small_cargo' => 27, 'light_fighter' => 73]],
            [3, ['light_fighter' => 29, 'heavy_fighter' => 45, 'deathstar' => 26]],
        ],
        'general' => [
            [41, ['small_cargo' => 1, 'light_fighter' => 3, 'heavy_fighter' => 6, 'cruiser' => 9, 'battle_ship' => 9, 'destroyer' => 17, 'battlecruiser' => 30, 'reaper' => 25]],
            [30, ['heavy_fighter' => 100]],
            [27, ['light_fighter' => 9, 'heavy_fighter' => 12, 'cruiser' => 19, 'battle_ship' => 12, 'destroyer' => 10, 'battlecruiser' => 24, 'reaper' => 13]],
            [27, ['light_fighter' => 9, 'cruiser' => 24, 'destroyer' => 12, 'battlecruiser' => 47, 'pathfinder' => 8]],
            [26, ['light_fighter' => 15, 'heavy_fighter' => 29, 'cruiser' => 29, 'battle_ship' => 28]],
            [21, ['light_fighter' => 10, 'cruiser' => 27, 'battle_ship' => 17, 'recycler' => 12, 'battlecruiser' => 34]],
            [20, ['light_fighter' => 11, 'heavy_fighter' => 6, 'cruiser' => 17, 'battle_ship' => 11, 'battlecruiser' => 21, 'reaper' => 35]],
            [20, ['light_fighter' => 10, 'heavy_fighter' => 26, 'cruiser' => 40, 'destroyer' => 25]],
            [20, ['light_fighter' => 9, 'cruiser' => 46, 'battle_ship' => 45]],
            [19, ['light_fighter' => 12, 'heavy_fighter' => 21, 'cruiser' => 32, 'battle_ship' => 11, 'battlecruiser' => 24]],
            [18, ['small_cargo' => 12, 'light_fighter' => 31, 'heavy_fighter' => 57]],
            [18, ['small_cargo' => 1, 'light_fighter' => 6, 'heavy_fighter' => 17, 'cruiser' => 25, 'battle_ship' => 12, 'bomber' => 1, 'destroyer' => 15, 'battlecruiser' => 23]],
            [15, ['small_cargo' => 9, 'light_fighter' => 16, 'heavy_fighter' => 43, 'cruiser' => 32]],
            [12, ['light_fighter' => 29, 'heavy_fighter' => 45, 'deathstar' => 26]],
            [7, ['small_cargo' => 1, 'light_fighter' => 6, 'cruiser' => 17, 'battle_ship' => 11, 'destroyer' => 13, 'deathstar' => 10, 'battlecruiser' => 21, 'reaper' => 22]],
            [7, ['small_cargo' => 8, 'large_cargo' => 8, 'light_fighter' => 12, 'heavy_fighter' => 33, 'cruiser' => 39]],
            [3, ['light_fighter' => 15, 'cruiser' => 24, 'battle_ship' => 25, 'destroyer' => 13, 'deathstar' => 13, 'battlecruiser' => 9]],
            [1, ['deathstar' => 100]],
        ],
        'defence' => [
            [2, ['light_fighter' => 5, 'heavy_fighter' => 9, 'cruiser' => 13, 'battle_ship' => 7, 'destroyer' => 6, 'battlecruiser' => 13, 'pathfinder' => 6, 'rocket_launcher' => 8, 'light_laser' => 4, 'heavy_laser' => 3, 'gauss_cannon' => 10, 'ion_cannon' => 8, 'plasma_turret' => 7]],
            [1, ['light_fighter' => 11, 'heavy_fighter' => 11, 'cruiser' => 14, 'battle_ship' => 15, 'destroyer' => 8, 'deathstar' => 5, 'battlecruiser' => 5, 'rocket_launcher' => 8, 'light_laser' => 4, 'heavy_laser' => 4, 'gauss_cannon' => 3, 'ion_cannon' => 1, 'plasma_turret' => 10]],
            [1, ['small_cargo' => 1, 'light_fighter' => 2, 'cruiser' => 9, 'battle_ship' => 6, 'destroyer' => 5, 'deathstar' => 26, 'battlecruiser' => 11, 'reaper' => 12, 'rocket_launcher' => 2, 'heavy_laser' => 2, 'gauss_cannon' => 7, 'ion_cannon' => 1, 'plasma_turret' => 18]],
        ],
    ];

    /**
     * The pools each fleet kind draws from, with each pool's share of the draws. Pirate Hideout: both live waves
     * had defences. Chaos Mission is inferred: no fight was matched to it; one 7-wave mission of unknown type
     * (likely Chaos) had defences in 2 waves.
     *
     * @var array<string, array<string, float>>
     */
    public const array FLEET_POOLS = [
        'fighter_patrol' => ['fighter_patrol' => 1.0],
        'chaos' => ['general' => 5 / 7, 'defence' => 2 / 7],
        'hideout' => ['defence' => 1.0],
    ];

    /**
     * Lowest offer level at which each unit type appears in a wave (invented; the live fights were all at
     * level 300 or more). Below it the unit's share goes to the template's other open units.
     *
     * @var array<string, int>
     */
    public const array UNIT_LEVELS = [
        'small_cargo' => 1,
        'large_cargo' => 1,
        'light_fighter' => 1,
        'heavy_fighter' => 30,
        'cruiser' => 60,
        'battle_ship' => 100,
        'recycler' => 100,
        'battlecruiser' => 150,
        'bomber' => 150,
        'destroyer' => 200,
        'pathfinder' => 200,
        'reaper' => 250,
        'deathstar' => 300,
        'rocket_launcher' => 1,
        'light_laser' => 1,
        'heavy_laser' => 30,
        'gauss_cannon' => 60,
        'ion_cannon' => 60,
        'plasma_turret' => 150,
    ];

    private Randomizer $random;

    /**
     * @param Randomizer|null $random A seeded randomizer for tests; a secure one otherwise.
     */
    public function __construct(Randomizer|null $random = null)
    {
        $this->random = $random ?? new Randomizer();
    }

    /**
     * The NPC fleet of every wave of a combat offer, keyed by wave number from 1. Empty for deliveries.
     *
     * @param float $shipValue The offer's reward value (class bonus included), in metal standard units.
     * @param float $valueFactor What a paying wave's ships are worth against its part of the value
     *                           (OrionConstants::SHIP_REWARD_VALUE_FACTOR, or MIXED_SHIP_VALUE_FACTOR for mixed offers).
     * @param array{weapon: int, shield: int, armor: int} $ownerTechs The owner's combat techs at scan time.
     * @return array<int, array{units: array<string, int>, weapon: int, shield: int, armor: int}>
     */
    public function generate(string $type, int $level, int $waves, float $shipValue, array $ownerTechs, float $valueFactor = OrionConstants::SHIP_REWARD_VALUE_FACTOR): array
    {
        $definition = OrionConstants::OFFER_TYPES[$type] ?? null;
        if ($definition === null || !$definition['combat'] || $definition['fleet'] === null || $waves < 1) {
            return [];
        }

        // Shipyard value of the ships of one wave, so that its paid share is worth its part of the ship value.
        $waveShips = $shipValue / $waves * $valueFactor / OrionConstants::SHIP_REWARD_SHARE;

        // The same tech levels for every wave of the anomaly (live).
        $offsets = self::TECH_OFFSETS[$type] ?? self::TECH_OFFSET_DEFAULT;
        $weapon = $this->npcTech($ownerTechs['weapon'], $offsets['weapon']);
        $shield = $this->npcTech($ownerTechs['shield'], $offsets['shield']);
        $armor = $this->npcTech($ownerTechs['armor'], $offsets['armor']);

        $fleets = [];
        for ($wave = 1; $wave <= $waves; $wave++) {
            $fleets[$wave] = [
                'units' => $this->buildUnits($this->pickTemplate($definition['fleet']), $level, $waveShips),
                'weapon' => $weapon,
                'shield' => $shield,
                'armor' => $armor,
            ];
        }

        return $fleets;
    }

    /**
     * A template for one wave: a pool by the kind's pool shares, then a template of it by how often live showed it.
     *
     * @return array<string, int>
     */
    private function pickTemplate(string $kind): array
    {
        $pools = self::FLEET_POOLS[$kind] ?? ['general' => 1.0];
        $roll = $this->random->getFloat(0, array_sum($pools));
        $pool = (string)array_key_last($pools);
        foreach ($pools as $name => $share) {
            if ($roll < $share) {
                $pool = $name;
                break;
            }
            $roll -= $share;
        }

        $templates = self::WAVE_TEMPLATES[$pool];
        $pick = $this->random->getInt(1, array_sum(array_column($templates, 0)));
        foreach ($templates as [$weight, $template]) {
            if ($pick <= $weight) {
                return $template;
            }
            $pick -= $weight;
        }

        return $templates[0][1];
    }

    /**
     * Units for a wave's value: each unit type of the template open at this level gets its share of the value,
     * rounded down to whole units (defences included: they are part of the value and pay nothing). A wave has
     * at least one Light Fighter, so it is never empty.
     *
     * @param array<string, int> $template Unit => share of the value in %.
     * @return array<string, int>
     */
    private function buildUnits(array $template, int $level, float $value): array
    {
        $open = array_filter($template, static fn (int $share, string $machineName): bool => $share > 0 && $level >= (self::UNIT_LEVELS[$machineName] ?? 1), ARRAY_FILTER_USE_BOTH);
        $shares = array_sum($open);

        $units = [];
        if ($shares > 0) {
            foreach ($open as $machineName => $share) {
                $price = ObjectService::getUnitObjectByMachineName($machineName)->price->resources;
                $msu = $price->metal->get() + 1.5 * $price->crystal->get() + 3 * $price->deuterium->get();
                $exact = $value * $share / $shares / $msu;
                // Deathstars round up (live), everything else down.
                $amount = (int)($machineName === 'deathstar' ? ceil($exact) : floor($exact));
                if ($amount > 0) {
                    $units[$machineName] = $amount;
                }
            }
        }

        if ($units === []) {
            $units['light_fighter'] = 1;
        }

        return $units;
    }

    /**
     * @param array{int, int} $offset
     */
    private function npcTech(int $ownerLevel, array $offset): int
    {
        return max(0, $ownerLevel + $this->random->getInt($offset[0], $offset[1]));
    }
}
