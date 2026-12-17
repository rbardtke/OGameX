<?php

namespace OGame\Services;

use OGame\GameConstants\OrionConstants;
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
     * Weight of each offer type on PvE and on PvP, drawn together: one account's 472 scanned offers on
     * en-283 (PvE / PvP): Delivery 49 / 49, Medium Alien Encounter 31 / 29, Small Alien Encounter 28 / 30,
     * Resource 30 / 26, Alien Encounter 24 / 15, Rescue 20 / 13, Medium Pirate Encounter 18 / 15, Fighter Patrol
     * 11 / 5, Valuable Delivery 11 / 10, Lifeform Rescue 9 / 6, Defend 4 / 6, Chaos Mission 5 / 6, Mysterious
     * Cloud Nebula 5 / 2, Pirate Hideout 3 / 5, Lost Wreckage 2 / 3, Special Merchant 1 / 1. The weights are
     * those counts × 3, so Delivery and Resource can be split evenly over their three resources (the split is
     * assumed). Types players list that did not turn up in those scans (Alien Flagship, Small Pirate Encounter,
     * Fighter Squadron, Fighter Armada, Lost Deliveries) get 1 / 1 (invented: rare).
     *
     * @var array<string, array{0: int, 1: int}> Type => [PvE weight, PvP weight].
     */
    public const array TYPE_WEIGHTS = [
        'delivery_metal' => [49, 49],
        'delivery_crystal' => [49, 49],
        'delivery_deuterium' => [49, 49],
        'valuable_delivery' => [33, 30],
        'lost_deliveries' => [1, 1],
        'mysterious_cloud_nebula' => [15, 6],
        'resource_metal' => [30, 26],
        'resource_crystal' => [30, 26],
        'resource_deuterium' => [30, 26],
        'small_alien_encounter' => [84, 90],
        'medium_alien_encounter' => [93, 87],
        'alien_encounter' => [72, 45],
        'alien_flagship' => [1, 1],
        'small_pirate_encounter' => [1, 1],
        'medium_pirate_encounter' => [54, 45],
        'pirate_hideout' => [9, 15],
        'fighter_patrol' => [33, 15],
        'fighter_squadron' => [1, 1],
        'fighter_armada' => [1, 1],
        'defend' => [12, 18],
        'chaos_mission' => [15, 18],
        'rescue' => [60, 39],
        'lost_wreckage' => [6, 9],
        'special_merchant' => [3, 3],
        'lifeform_rescue' => [27, 18],
    ];

    /**
     * How often a combat offer pays resources only, both, or ships only (any combat type can come in each form).
     * Live: 116 collected combat anomalies of three accounts, 58 resources only, 27 both, 31 ships only.
     *
     * @var array<int, array{0: float, 1: int}> [ship share, weight]: resources only, mixed, ships only.
     */
    public const array REWARD_FORM_WEIGHTS = [[0.0, 58], [OrionConstants::MIXED_SHIP_SHARE, 27], [1.0, 31]];

    /**
     * Stars 1 to 5 (live range), drawn uniformly (invented, not live).
     */
    public const int STARS_MIN = 1;

    /**
     * See STARS_MIN.
     */
    public const int STARS_MAX = 5;

    /**
     * Waves 1 to 10 (live range), drawn uniformly (invented, not live).
     */
    public const int WAVES_MIN = 1;

    /**
     * See WAVES_MIN.
     */
    public const int WAVES_MAX = 10;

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
     * Offer type and whether it is PvP, drawn together by TYPE_WEIGHTS (so 221 / 472 = 47% of the offers
     * are PvP).
     *
     * @return array{0: string, 1: bool} [type, PvP].
     */
    public function pickTypeAndPvp(): array
    {
        $total = 0;
        foreach (self::TYPE_WEIGHTS as $weights) {
            $total += $weights[0] + $weights[1];
        }

        $roll = $this->random->getInt(1, $total);
        foreach (self::TYPE_WEIGHTS as $type => $weights) {
            foreach ([0, 1] as $pvp) {
                $roll -= $weights[$pvp];
                if ($roll <= 0) {
                    return [$type, $pvp === 1];
                }
            }
        }

        return [(string)array_key_first(self::TYPE_WEIGHTS), false];
    }

    /**
     * The share of a combat offer's value it pays as ships (0, MIXED_SHIP_SHARE or 1), by REWARD_FORM_WEIGHTS.
     */
    public function pickShipShare(): float
    {
        $roll = $this->random->getInt(1, array_sum(array_column(self::REWARD_FORM_WEIGHTS, 1)));
        foreach (self::REWARD_FORM_WEIGHTS as [$share, $weight]) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $share;
            }
        }

        return 0.0;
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

    public function pickStars(): int
    {
        return $this->random->getInt(self::STARS_MIN, self::STARS_MAX);
    }

    public function pickWaves(): int
    {
        return $this->random->getInt(self::WAVES_MIN, self::WAVES_MAX);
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
