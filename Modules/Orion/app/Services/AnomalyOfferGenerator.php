<?php

namespace Modules\Orion\Services;

use Modules\Orion\GameConstants\OrionConstants;
use OGame\Contracts\Lifeforms;
use Random\Randomizer;

/**
 * Random parts of an anomaly offer (Orion).
 *
 * INVENTED, NOT LIVE. Nobody outside Gameforge has published how the game draws the offer type, the
 * stars, the waves, the time until the first wave, the place of an anomaly or the size of a delivery
 * convoy. Every distribution and number in this class is an OGameX choice. Only the ranges marked
 * "live" are known: level within ±20% of the chosen level, 1 to 5 stars, 1 to 10 waves, ranges of 10,
 * 50 or 150 systems, normal planet positions. The wave timing follows averages measured from one
 * account's scanned offers.
 * Keep every invented value here so it is easy to change when better data appears.
 */
class AnomalyOfferGenerator
{
    /**
     * Weight of each offer type on PvE and on PvP, drawn together: the 1,651 offers three accounts scanned on en-283
     * (4 to 18 December 2026), counted per type and PvE / PvP (live). Types players list that did not turn up in
     * those scans (Small Pirate Encounter, Fighter Armada, Lost Deliveries) get 1 / 1 (invented: rare).
     *
     * @var array<string, array{0: int, 1: int}> Type => [PvE weight, PvP weight].
     */
    public const array TYPE_WEIGHTS = [
        'delivery_metal' => [81, 71],
        'delivery_crystal' => [56, 68],
        'delivery_deuterium' => [35, 30],
        'valuable_delivery' => [27, 37],
        'lost_deliveries' => [1, 1],
        'mysterious_cloud_nebula' => [14, 10],
        'resource_metal' => [34, 40],
        'resource_crystal' => [41, 31],
        'resource_deuterium' => [33, 35],
        'small_alien_encounter' => [102, 86],
        'medium_alien_encounter' => [107, 118],
        'alien_encounter' => [61, 65],
        'alien_flagship' => [2, 0],
        'small_pirate_encounter' => [1, 1],
        'medium_pirate_encounter' => [52, 46],
        'pirate_hideout' => [17, 16],
        'fighter_patrol' => [25, 14],
        'fighter_squadron' => [2, 4],
        'fighter_armada' => [1, 1],
        'defend' => [24, 32],
        'chaos_mission' => [10, 25],
        'rescue' => [65, 48],
        'lost_wreckage' => [7, 13],
        'special_merchant' => [2, 1],
        'lifeform_rescue' => [28, 36],
    ];

    /**
     * How often an offer of a type pays resources only, both, or ships only: the same 1,651 offers (live; Lifeform
     * Rescue's experience and artefacts and the Special Merchant's item are not counted as ships). Types not listed
     * pay resources only (live for the deliveries, Resource: X, Medium Alien Encounter, Alien Encounter, Pirate
     * Hideout, Special Merchant and Alien Flagship; assumed for Lost Deliveries). Fighter Armada is taken to pay ships
     * only like Fighter Patrol and Squadron, and Small Pirate Encounter, never seen, the mix of all combat offers
     * (747 / 286 / 185): both assumed.
     *
     * @var array<string, array{0: int, 1: int, 2: int}> Type => [resources only, mixed, ships only].
     */
    public const array REWARD_FORMS = [
        'small_alien_encounter' => [95, 78, 15],
        'medium_pirate_encounter' => [15, 52, 31],
        'rescue' => [9, 44, 60],
        'lifeform_rescue' => [25, 31, 8],
        'defend' => [0, 44, 12],
        'chaos_mission' => [4, 26, 5],
        'lost_wreckage' => [0, 11, 9],
        'mysterious_cloud_nebula' => [1, 16, 7],
        'fighter_patrol' => [0, 0, 1],
        'fighter_squadron' => [0, 0, 1],
        'fighter_armada' => [0, 0, 1],
        'small_pirate_encounter' => [747, 286, 185],
    ];

    /**
     * Stars 1 to 5, weighted as the 1,651 logged offers came (live), apart for combat and delivery offers.
     *
     * @var array<string, array<int, int>> 'combat' / 'delivery' => [stars => weight].
     */
    public const array STAR_WEIGHTS = [
        'combat' => [1 => 325, 2 => 250, 3 => 238, 4 => 199, 5 => 210],
        'delivery' => [1 => 127, 2 => 86, 3 => 71, 4 => 82, 5 => 63],
    ];

    /**
     * Waves, weighted as the 1,651 logged offers came (live): combat offers 1 to 10, deliveries 1 to 6 (no logged
     * delivery had more).
     *
     * @var array<string, array<int, int>> 'combat' / 'delivery' => [waves => weight].
     */
    public const array WAVE_WEIGHTS = [
        'combat' => [1 => 267, 2 => 179, 3 => 190, 4 => 214, 5 => 163, 6 => 60, 7 => 39, 8 => 46, 9 => 29, 10 => 35],
        'delivery' => [1 => 98, 2 => 76, 3 => 71, 4 => 45, 5 => 67, 6 => 72],
    ];

    /**
     * Time from "Investigate" until the first wave of a delivery: 28 to 50 minutes, median 34 (measured from one
     * account's 119 scanned delivery offers on en-283, where the scanner's duration of a 1-wave offer is the time
     * to its only wave). Drawn from a triangular distribution with its peak at the minimum, which gives a median
     * of 34.4 and a mean of 35.3 minutes (the fit over all delivery offers: 35.4). The distribution is an OGameX
     * choice. Combat offers measured 20 to 37 minutes (median 28); OGameX has no combat offers yet.
     */
    public const int FIRST_WAVE_MIN_SECONDS = 28 * 60;

    /**
     * See FIRST_WAVE_MIN_SECONDS.
     */
    public const int FIRST_WAVE_MAX_SECONDS = 50 * 60;

    /**
     * Time between two delivery waves: on average 24.7 minutes (measured: duration ≈ 35.4 + 24.7 × (waves − 1)
     * minutes over one account's 119 delivery offers), drawn uniformly within ±20% of it. The spread is an OGameX
     * choice; one live Defend mission had gaps of 10 to 21 minutes (combat offers: 15.2 minutes on average).
     */
    public const int WAVE_GAP_MIN_SECONDS = 1186;

    /**
     * See WAVE_GAP_MIN_SECONDS (1,186 to 1,778 seconds, mean 1,482 = 24.7 minutes).
     */
    public const int WAVE_GAP_MAX_SECONDS = 1778;

    /**
     * Time from "Investigate" until the first wave of a combat offer: 20 to 37 minutes, median 28 (measured from
     * one account's scanned combat offers on en-283). Drawn from a triangular distribution with its peak at
     * COMBAT_FIRST_WAVE_PEAK_SECONDS, which gives that median; the distribution is an OGameX choice.
     */
    public const int COMBAT_FIRST_WAVE_MIN_SECONDS = 20 * 60;

    /**
     * See COMBAT_FIRST_WAVE_MIN_SECONDS.
     */
    public const int COMBAT_FIRST_WAVE_MAX_SECONDS = 37 * 60;

    /**
     * See COMBAT_FIRST_WAVE_MIN_SECONDS (27.5 minutes).
     */
    public const int COMBAT_FIRST_WAVE_PEAK_SECONDS = 1650;

    /**
     * Time between two combat waves: on average 15.2 minutes (measured over one account's combat offers),
     * drawn uniformly within ±20% of it (an OGameX choice; one live Defend mission had gaps of 10 to 21
     * minutes).
     */
    public const int COMBAT_WAVE_GAP_MIN_SECONDS = 730;

    /**
     * See COMBAT_WAVE_GAP_MIN_SECONDS (730 to 1,094 seconds, mean 912 = 15.2 minutes).
     */
    public const int COMBAT_WAVE_GAP_MAX_SECONDS = 1094;

    /**
     * Lowest planet position an anomaly may take. Live: anomalies sit at normal positions (seen at 4
     * and 11); that every position 1 to 15 is possible is invented.
     */
    public const int POSITION_MIN = 1;

    /**
     * See POSITION_MIN.
     */
    public const int POSITION_MAX = 15;

    /**
     * A delivery convoy carries this share of its wave's reward (in resource units) and the holding
     * fleet must bring at least the convoy's cargo capacity. Invented, not live: live only says the
     * fleet must bring the convoy's capacity, not how big a convoy is.
     */
    public const float CONVOY_CARGO_FACTOR = 1.0;

    /**
     * A convoy is made of NPC Large Cargos at their base capacity (25,000). The ship type is live
     * (Small and Large Cargos); a convoy of Large Cargos only is invented.
     */
    public const int CONVOY_SHIP_CAPACITY = 25_000;

    private const float FLOAT_EPSILON = 1e-9;

    private Randomizer $random;

    /**
     * @param Randomizer|null $random A seeded randomizer for tests; a secure one otherwise.
     */
    public function __construct(Randomizer|null $random = null)
    {
        $this->random = $random ?? new Randomizer();
    }

    /**
     * Offer level: uniformly within ±20% of the chosen level (range live, distribution invented),
     * at least 1. An Anomaly Computer item gives another range (OrionBoosterService::getLevelRange()).
     *
     * @param array{0: float, 1: float}|null $range [low, high] share of the chosen level.
     */
    public function pickLevel(int $chosenLevel, array|null $range = null): int
    {
        $range ??= [1 - OrionConstants::OFFER_LEVEL_SPREAD, 1 + OrionConstants::OFFER_LEVEL_SPREAD];
        $low = max(1, (int)ceil($chosenLevel * $range[0] - self::FLOAT_EPSILON));
        $high = max($low, (int)floor($chosenLevel * $range[1] + self::FLOAT_EPSILON));

        return $this->random->getInt($low, $high);
    }

    /**
     * Offer type and whether it is PvP, drawn together by TYPE_WEIGHTS (so half of the offers are PvP, as
     * live).
     *
     * @return array{0: string, 1: bool} [type, PvP].
     */
    public function pickTypeAndPvp(): array
    {
        // Offers that pay lifeform experience and artefacts (Lifeform Rescue) only come with lifeforms.
        $lifeforms = resolve(Lifeforms::class)->enabled();
        $types = array_filter(
            self::TYPE_WEIGHTS,
            fn (string $type): bool => $lifeforms || !(OrionConstants::OFFER_TYPES[$type]['lifeform'] ?? false),
            ARRAY_FILTER_USE_KEY
        );

        $total = 0;
        foreach ($types as $weights) {
            $total += $weights[0] + $weights[1];
        }

        $roll = $this->random->getInt(1, $total);
        foreach ($types as $type => $weights) {
            foreach ([0, 1] as $pvp) {
                $roll -= $weights[$pvp];
                if ($roll <= 0) {
                    return [$type, $pvp === 1];
                }
            }
        }

        return [(string)array_key_first($types), false];
    }

    /**
     * The share of an offer's value it pays as ships (0, MIXED_SHIP_SHARE or 1), by its type's REWARD_FORMS.
     */
    public function pickShipShare(string $type): float
    {
        $forms = self::REWARD_FORMS[$type] ?? null;
        if ($forms === null) {
            return 0.0;
        }

        return [0.0, OrionConstants::MIXED_SHIP_SHARE, 1.0][$this->pickWeighted($forms)];
    }

    /**
     * Which waves of a mixed offer pay ships (true) and which resources (false), keyed from 1: each wave pays
     * ships with MIXED_SHIP_WAVE_CHANCE; with two waves or more, at least one of each.
     *
     * @return array<int, bool>
     */
    public function pickShipWaves(int $waves): array
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $flags = [];
            for ($wave = 1; $wave <= $waves; $wave++) {
                $flags[$wave] = $this->random->getFloat(0, 1) < OrionConstants::MIXED_SHIP_WAVE_CHANCE;
            }
            if ($waves < 2 || (in_array(true, $flags, true) && in_array(false, $flags, true))) {
                return $flags;
            }
        }
        $flags = array_fill(1, $waves, false);
        $flags[1] = true;

        return $flags;
    }

    /**
     * Which waves of a Lifeform Rescue offer pay artefacts instead of resources, keyed from 1: each wave that pays no
     * ships does with LIFEFORM_RESCUE_ARTEFACT_WAVE_CHANCE.
     *
     * @param array<int, bool> $shipWaves Waves that pay ships (empty: none).
     * @return array<int, bool>
     */
    public function pickArtefactWaves(int $waves, array $shipWaves): array
    {
        $flags = [];
        for ($wave = 1; $wave <= $waves; $wave++) {
            $flags[$wave] = !($shipWaves[$wave] ?? false)
                && $this->random->getFloat(0, 1) < OrionConstants::LIFEFORM_RESCUE_ARTEFACT_WAVE_CHANCE;
        }

        return $flags;
    }

    /**
     * A uniform whole number from $min to $max.
     */
    public function pickAmount(int $min, int $max): int
    {
        return $this->random->getInt(min($min, $max), max($min, $max));
    }

    public function pickStars(bool $combat = true): int
    {
        return $this->pickWeighted(self::STAR_WEIGHTS[$combat ? 'combat' : 'delivery']);
    }

    public function pickWaves(bool $combat = true): int
    {
        return $this->pickWeighted(self::WAVE_WEIGHTS[$combat ? 'combat' : 'delivery']);
    }

    /**
     * A key of $weights, drawn by its weight.
     *
     * @param array<int, int> $weights
     */
    private function pickWeighted(array $weights): int
    {
        $roll = $this->random->getInt(1, max(1, array_sum($weights)));
        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $key;
            }
        }

        return (int)array_key_first($weights);
    }

    /**
     * Seconds after "Investigate" at which each wave arrives. Deliveries: the first after
     * FIRST_WAVE_MIN/MAX_SECONDS (triangular, peak at the minimum), the next ones WAVE_GAP_MIN/MAX_SECONDS
     * apart (uniform), so the last offset follows the measured 35.4 + 24.7 × (waves − 1) minutes on average.
     * Combat offers: the first after COMBAT_FIRST_WAVE_MIN/MAX_SECONDS (triangular, peak at
     * COMBAT_FIRST_WAVE_PEAK_SECONDS), the next ones COMBAT_WAVE_GAP_MIN/MAX_SECONDS apart.
     *
     * @return array<int, int> Keyed by wave number, from 1.
     */
    public function pickWaveOffsets(int $waves, bool $combat = false): array
    {
        $offsets = [];
        $u = $this->random->getFloat(0, 1);
        if ($combat) {
            $time = $this->triangular($u, self::COMBAT_FIRST_WAVE_MIN_SECONDS, self::COMBAT_FIRST_WAVE_PEAK_SECONDS, self::COMBAT_FIRST_WAVE_MAX_SECONDS);
            [$gapMin, $gapMax] = [self::COMBAT_WAVE_GAP_MIN_SECONDS, self::COMBAT_WAVE_GAP_MAX_SECONDS];
        } else {
            $time = $this->triangular($u, self::FIRST_WAVE_MIN_SECONDS, self::FIRST_WAVE_MIN_SECONDS, self::FIRST_WAVE_MAX_SECONDS);
            [$gapMin, $gapMax] = [self::WAVE_GAP_MIN_SECONDS, self::WAVE_GAP_MAX_SECONDS];
        }
        for ($wave = 1; $wave <= $waves; $wave++) {
            if ($wave > 1) {
                $time += $this->random->getInt($gapMin, $gapMax);
            }
            $offsets[$wave] = $time;
        }

        return $offsets;
    }

    /**
     * Seconds drawn from a triangular distribution (minimum, peak, maximum) for a uniform $u in [0, 1].
     */
    private function triangular(float $u, int $min, int $peak, int $max): int
    {
        $span = $max - $min;
        if ($span <= 0) {
            return $min;
        }
        $split = ($peak - $min) / $span;
        if ($u < $split) {
            return (int)round($min + sqrt($u * $span * ($peak - $min)));
        }

        return (int)round($max - sqrt((1 - $u) * $span * ($max - $peak)));
    }

    /**
     * System offset from the scanning body, uniformly within the range (range live, distribution
     * invented).
     */
    public function pickSystemOffset(int $range): int
    {
        return $this->random->getInt(-$range, $range);
    }

    public function pickPosition(): int
    {
        return $this->random->getInt(self::POSITION_MIN, self::POSITION_MAX);
    }

    /**
     * Large Cargos of the NPC convoy of a delivery wave that pays $resourceUnits resources.
     */
    public function getConvoyLargeCargos(int $resourceUnits): int
    {
        if ($resourceUnits <= 0) {
            return 0;
        }

        return (int)ceil($resourceUnits * self::CONVOY_CARGO_FACTOR / self::CONVOY_SHIP_CAPACITY);
    }
}
