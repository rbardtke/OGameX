<?php

namespace OGame\Services;

use OGame\GameConstants\OrionConstants;
use OGame\GameObjects\Models\Enums\GameObjectType;
use Random\Randomizer;

/**
 * Builds the NPC fleets of the waves of a combat anomaly offer. The fleets are fixed when the offer is
 * scanned, so the listed "Random Ships" range is what a full collection brings.
 *
 * Live facts: every wave is an NPC fleet, from pirates up to Deathstars, sometimes with defences
 * (Chaos Mission waves had Rocket Launchers to Plasma Turrets); it grows with the level; PvP waves are
 * larger; NPC units use the usual formulas with weapons, shielding and armour levels and no class. A
 * level-10 pirate wave 1 was 9 Small Cargos and 21 Light Fighters at 19 / 21 / 22. Fighter Patrol PvP
 * waves were 34,009 Light Fighters, 11,188 Light Fighters + 2,814 Cruisers and 8,793 Light Fighters +
 * 5,737 Heavy Fighters + 4 Deathstars.
 *
 * Sizing (players' figures combined): a wave pays 12.5% (× the Recovery Centre bonus) of every ship type it has,
 * and reward ships count at 0.75 × their shipyard cost against the offer's reward value. So each wave is sized
 * from its equal part of the offer's ship value: its ships are worth (ship value ÷ waves) ÷ (0.125 × 0.75) at
 * shipyard cost in metal standard units. The live Fighter Patrol waves were of about equal value (153M, 132M
 * and 126M), as this gives.
 *
 * Invented, not live: the ship mix of each type and level and the NPC tech levels. Keep every invented value
 * here so it is easy to change when better data appears.
 */
class AnomalyWaveFleetGenerator
{
    /**
     * Most levels an NPC tech is below the owner's at scan time, drawn uniformly from 0 (invented: the
     * live level-10 wave had 19 / 21 / 22, a mid player's levels).
     */
    public const int TECH_BELOW_OWNER_MAX = 2;

    /**
     * Ship mix of each fleet kind: unit => [share of the fleet value, lowest offer level it appears at].
     * Invented, not live. Fighter Patrol picks one of three mixes per wave, after the three live waves.
     *
     * @var array<string, array<int, array<string, array{0: int, 1: int}>>>
     */
    public const array FLEET_MIXES = [
        'pirate' => [[
            'small_cargo' => [25, 1],
            'light_fighter' => [75, 1],
            'heavy_fighter' => [40, 50],
            'cruiser' => [40, 100],
            'battle_ship' => [25, 150],
            'bomber' => [10, 200],
            'battlecruiser' => [15, 300],
        ]],
        'alien' => [[
            'light_fighter' => [30, 1],
            'heavy_fighter' => [30, 1],
            'cruiser' => [40, 50],
            'battle_ship' => [35, 100],
            'battlecruiser' => [20, 200],
            'destroyer' => [15, 300],
            'reaper' => [10, 400],
            'deathstar' => [5, 500],
        ]],
        'fighter_patrol' => [
            ['light_fighter' => [100, 1]],
            ['light_fighter' => [35, 1], 'cruiser' => [65, 1]],
            ['light_fighter' => [27, 1], 'heavy_fighter' => [43, 1], 'deathstar' => [30, 300]],
        ],
        'defend' => [[
            'light_fighter' => [20, 1],
            'heavy_fighter' => [15, 1],
            'cruiser' => [20, 50],
            'battle_ship' => [20, 100],
            'battlecruiser' => [10, 150],
            'bomber' => [5, 150],
            'destroyer' => [10, 250],
        ]],
        'alien_flagship' => [[
            'battle_ship' => [25, 1],
            'battlecruiser' => [25, 1],
            'destroyer' => [25, 100],
            'reaper' => [15, 200],
            'deathstar' => [10, 300],
        ]],
        'chaos' => [[
            'light_fighter' => [15, 1],
            'cruiser' => [20, 50],
            'battle_ship' => [15, 100],
            'battlecruiser' => [10, 150],
            'rocket_launcher' => [10, 1],
            'light_laser' => [8, 1],
            'heavy_laser' => [7, 50],
            'gauss_cannon' => [6, 100],
            'ion_cannon' => [4, 100],
            'plasma_turret' => [5, 200],
        ]],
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
     * @param float $shipValue The offer's reward value paid as ships (class bonus included), in metal standard units.
     * @param array{weapon: int, shield: int, armor: int} $ownerTechs The owner's combat techs at scan time.
     * @return array<int, array{units: array<string, int>, weapon: int, shield: int, armor: int}>
     */
    public function generate(string $type, int $level, int $waves, float $shipValue, array $ownerTechs): array
    {
        $definition = OrionConstants::OFFER_TYPES[$type] ?? null;
        if ($definition === null || !$definition['combat'] || $definition['fleet'] === null || $waves < 1) {
            return [];
        }

        // Shipyard value of the ships of one wave, so that its paid share is worth its part of the ship value.
        $waveShips = $shipValue / $waves / (OrionConstants::SHIP_REWARD_SHARE * OrionConstants::SHIP_REWARD_VALUE_FACTOR);

        $fleets = [];
        for ($wave = 1; $wave <= $waves; $wave++) {
            $mixes = self::FLEET_MIXES[$definition['fleet']];
            $mix = $mixes[$this->random->getInt(0, count($mixes) - 1)];
            $fleets[$wave] = [
                'units' => $this->buildUnits($mix, $level, $waveShips),
                'weapon' => $this->npcTech($ownerTechs['weapon']),
                'shield' => $this->npcTech($ownerTechs['shield']),
                'armor' => $this->npcTech($ownerTechs['armor']),
            ];
        }

        return $fleets;
    }

    /**
     * Units for a value of ships: each unit type of the mix open at this level gets its share, rounded down to whole
     * units. Defences in the mix (Chaos Mission) come on top in proportion, as they pay nothing. A wave has at
     * least one Light Fighter, so it is never empty.
     *
     * @param array<string, array{0: int, 1: int}> $mix
     * @return array<string, int>
     */
    private function buildUnits(array $mix, int $level, float $shipsValue): array
    {
        $open = array_filter($mix, static fn (array $entry): bool => $level >= $entry[1]);
        $shipShares = 0;
        foreach ($open as $machineName => $entry) {
            if (ObjectService::getUnitObjectByMachineName($machineName)->type === GameObjectType::Ship) {
                $shipShares += $entry[0];
            }
        }

        $units = [];
        if ($shipShares > 0) {
            foreach ($open as $machineName => $entry) {
                $price = ObjectService::getUnitObjectByMachineName($machineName)->price->resources;
                $msu = $price->metal->get() + 1.5 * $price->crystal->get() + 3 * $price->deuterium->get();
                $amount = (int)floor($shipsValue * $entry[0] / $shipShares / $msu);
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

    private function npcTech(int $ownerLevel): int
    {
        return max(0, $ownerLevel - $this->random->getInt(0, self::TECH_BELOW_OWNER_MAX));
    }
}
