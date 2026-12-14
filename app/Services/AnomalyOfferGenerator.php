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
     * Weight of each offer type. Invented, not live: the three delivery types are equally likely.
     *
     * @var array<string, int>
     */
    public const array TYPE_WEIGHTS = [
        'delivery_metal' => 1,
        'delivery_crystal' => 1,
        'valuable_delivery' => 1,
    ];

    /**
     * Chance in percent that an offer is PvP. Measured from one account's scans (en-283): 221 of 472 offers were
     * PvP (46.8%), about even for every type. Not published by Gameforge.
     */
    public const int PVP_CHANCE_PERCENT = 47;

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
     * at least 1.
     */
    public function pickLevel(int $chosenLevel): int
    {
        $low = max(1, (int)ceil($chosenLevel * (1 - OrionConstants::OFFER_LEVEL_SPREAD)));
        $high = max($low, (int)floor($chosenLevel * (1 + OrionConstants::OFFER_LEVEL_SPREAD)));

        return $this->random->getInt($low, $high);
    }

    /**
     * Offer type, by TYPE_WEIGHTS.
     */
    public function pickType(): string
    {
        $total = array_sum(self::TYPE_WEIGHTS);
        $roll = $this->random->getInt(1, $total);
        foreach (self::TYPE_WEIGHTS as $type => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $type;
            }
        }

        return array_key_first(self::TYPE_WEIGHTS);
    }

    /**
     * Whether an offer is PvP, by PVP_CHANCE_PERCENT.
     */
    public function pickPvp(): bool
    {
        return $this->random->getInt(1, 100) <= self::PVP_CHANCE_PERCENT;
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
     * Seconds after "Investigate" at which each wave arrives: the first after FIRST_WAVE_MIN/MAX_SECONDS
     * (triangular, peak at the minimum), the next ones WAVE_GAP_MIN/MAX_SECONDS apart (uniform). The last offset
     * is the offer's duration; it follows the measured 35.4 + 24.7 × (waves − 1) minutes on average.
     *
     * @return array<int, int> Keyed by wave number, from 1.
     */
    public function pickWaveOffsets(int $waves): array
    {
        $offsets = [];
        // Triangular with mode = minimum: max − (max − min) × √(1 − u).
        $u = $this->random->getFloat(0, 1);
        $time = (int)round(self::FIRST_WAVE_MAX_SECONDS - (self::FIRST_WAVE_MAX_SECONDS - self::FIRST_WAVE_MIN_SECONDS) * sqrt(1 - $u));
        for ($wave = 1; $wave <= $waves; $wave++) {
            if ($wave > 1) {
                $time += $this->random->getInt(self::WAVE_GAP_MIN_SECONDS, self::WAVE_GAP_MAX_SECONDS);
            }
            $offsets[$wave] = $time;
        }

        return $offsets;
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
