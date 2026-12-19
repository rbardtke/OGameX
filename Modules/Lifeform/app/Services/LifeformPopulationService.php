<?php

namespace Modules\Lifeform\Services;

use OGame\Enums\LifeformSpecies;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;

/**
 * Lifeform population and food of a planet.
 *
 * Master data as the game publishes it (the public LF Food Planner, yssarile.cz/tools/lf-food-planner): with L the
 * level of the planet's housing building (slot 1),
 * - living space (T1 capacity) = floor(a * (L + 1) * f^L) * (1 + population building bonus),
 * - a full T1 population eats c * (L + 1) * g^L * economy speed per hour (only T1 eats), less the consumption cut of
 *   the food-saving building,
 * - the food building (slot 2) makes a * (L + 1) * f^L * economy speed per hour, plus the production building bonus,
 * - T2 is 1% of T1 per level of the slot-4 building, T3 1% of T2 per level of the slot-5 building,
 * - T1 grows by g * (L + 1) * 1.2^L per hour (no economy speed; 9.03 balance notes).
 * Checked exactly against a live Rock'tal planet (Meditation Enclave 75, Crystal Farm 79, Rune Forge 16,
 * Oriktorium 11, economy x10): living space 26,725,323,543, food 41,727.464/s, growth 219,930.67/s, T2 4,276,051,766,
 * T3 470,365,694, food storage 39,930,924.
 *
 * Food storage 8 * (L + 1) * 1.15^L of the food building is live for Rock'tal; the other species are assumed to use
 * the same values (unverified). Short of food (stock empty and production below consumption) the population shrinks
 * towards what the production feeds; how fast is not known, the growth rate is used. Food is converted to Lithium only
 * while the stock stays above 0.
 */
class LifeformPopulationService
{
    /**
     * Per species: housing living space [a, f], T1 food consumption [c, g], growth base, food production [a, f], food
     * storage [a, f] (+ confidence), population building [id, % per level], food production building [id, % per
     * level], food-saving building [id, % per level, max %].
     *
     * @var array<int, array{capacity: array{float, float}, consumption: array{float, float}, growth: float, production: array{float, float}, storage: array{float, float}, population_building: array{int, float}|null, production_building: array{int, float}|null, saving_building: array{int, float, float}|null}>
     */
    private const SPECIES_DATA = [
        1 => [ // Humans
            'capacity' => [210.0, 1.21], 'consumption' => [9.0, 1.15], 'growth' => 16.0, 'production' => [10.0, 1.14], 'storage' => [8.0, 1.15],
            'population_building' => [11109, 1.5], 'production_building' => [11110, 5.0], 'saving_building' => [11107, 1.0, 80.0],
        ],
        2 => [ // Rock'tal
            'capacity' => [150.0, 1.216], 'consumption' => [5.0, 1.15], 'growth' => 12.0, 'production' => [6.0, 1.14], 'storage' => [8.0, 1.15],
            'population_building' => null, 'production_building' => null, 'saving_building' => null,
        ],
        3 => [ // Mechas
            'capacity' => [500.0, 1.205], 'consumption' => [22.0, 1.15], 'growth' => 24.0, 'production' => [23.0, 1.12], 'storage' => [8.0, 1.15],
            'population_building' => [13109, 2.0], 'production_building' => [13108, 2.0], 'saving_building' => null,
        ],
        4 => [ // Kaelesh
            'capacity' => [250.0, 1.21], 'consumption' => [11.0, 1.15], 'growth' => 16.0, 'production' => [12.0, 1.14], 'storage' => [8.0, 1.15],
            'population_building' => [14108, 2.0], 'production_building' => null, 'saving_building' => [14106, 1.0, 50.0],
        ],
    ];

    /**
     * Population each research slot needs (slots 1-6: T1, 7-12: T2, 13-18: T3), as the game lists it.
     *
     * @var array<int, int>
     */
    public const SLOT_POPULATION = [
        1 => 200000, 2 => 300000, 3 => 400000, 4 => 500000, 5 => 750000, 6 => 1000000,
        7 => 1200000, 8 => 3000000, 9 => 5000000, 10 => 7000000, 11 => 9000000, 12 => 11000000,
        13 => 13000000, 14 => 26000000, 15 => 56000000, 16 => 112000000, 17 => 224000000, 18 => 448000000,
    ];

    /**
     * Longest step of the settlement simulation, in hours.
     */
    private const STEP_HOURS = 1.0;

    /**
     * Most steps of one settlement; longer spans use longer steps.
     */
    private const MAX_STEPS = 2000;

    public function __construct(private SettingsService $settingsService)
    {
    }

    /**
     * a * (L + 1) * f^L, 0 at level 0.
     */
    private static function levelValue(float $a, float $f, int $level): float
    {
        return $level <= 0 ? 0.0 : $a * ($level + 1) * $f ** $level;
    }

    /**
     * Data of the planet's active species, or null without a species.
     *
     * @param PlanetService $planet
     * @return array{capacity: array{float, float}, consumption: array{float, float}, growth: float, production: array{float, float}, storage: array{float, float}, population_building: array{int, float}|null, production_building: array{int, float}|null, saving_building: array{int, float, float}|null}|null
     */
    private function getData(PlanetService $planet): array|null
    {
        $species = $planet->getLifeformSpecies();

        return $species === LifeformSpecies::None ? null : self::SPECIES_DATA[$species->value] ?? null;
    }

    private function buildingLevel(PlanetService $planet, int $index): int
    {
        $species = $planet->getLifeformSpecies();

        return $species === LifeformSpecies::None ? 0 : $planet->getLifeformLevel($species->buildingId($index));
    }

    private function economySpeed(): float
    {
        return max(1, $this->settingsService->economySpeed());
    }

    /**
     * Living space: the most T1 lifeforms the planet holds.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getLivingSpace(PlanetService $planet): float
    {
        return self::livingSpaceFor($planet->getLifeformSpecies(), $planet->getLifeformLevels());
    }

    /**
     * Living space from a species and a planet's stored lifeform levels.
     *
     * @param LifeformSpecies $species
     * @param array<int, int> $levels Object id => level.
     * @return float
     */
    public static function livingSpaceFor(LifeformSpecies $species, array $levels): float
    {
        $data = $species === LifeformSpecies::None ? null : self::SPECIES_DATA[$species->value] ?? null;
        if ($data === null) {
            return 0.0;
        }

        $base = floor(self::levelValue($data['capacity'][0], $data['capacity'][1], $levels[$species->buildingId(1)] ?? 0));
        if ($data['population_building'] !== null) {
            $base *= 1 + $data['population_building'][1] * ($levels[$data['population_building'][0]] ?? 0) / 100;
        }

        return $base;
    }

    /**
     * T1 growth per hour (also the rate it shrinks at when short of food).
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getGrowthPerHour(PlanetService $planet): float
    {
        $data = $this->getData($planet);

        return $data === null ? 0.0 : self::levelValue($data['growth'], 1.2, $this->buildingLevel($planet, 1));
    }

    /**
     * Food a full T1 population eats per hour.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFullConsumptionPerHour(PlanetService $planet): float
    {
        $data = $this->getData($planet);
        if ($data === null) {
            return 0.0;
        }

        $consumption = self::levelValue($data['consumption'][0], $data['consumption'][1], $this->buildingLevel($planet, 1)) * $this->economySpeed();
        if ($data['saving_building'] !== null) {
            [$id, $perLevel, $max] = $data['saving_building'];
            $consumption *= 1 - min($perLevel * $planet->getLifeformLevel($id), $max) / 100;
        }

        return $consumption;
    }

    /**
     * Food one T1 lifeform eats per hour (0 without living space).
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFoodPerLifeformPerHour(PlanetService $planet): float
    {
        $space = $this->getLivingSpace($planet);

        return $space > 0 ? $this->getFullConsumptionPerHour($planet) / $space : 0.0;
    }

    /**
     * Food made per hour.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFoodProductionPerHour(PlanetService $planet): float
    {
        $data = $this->getData($planet);
        if ($data === null) {
            return 0.0;
        }

        $production = self::levelValue($data['production'][0], $data['production'][1], $this->buildingLevel($planet, 2)) * $this->economySpeed();
        if ($data['production_building'] !== null) {
            $production *= 1 + $data['production_building'][1] * $planet->getLifeformLevel($data['production_building'][0]) / 100;
        }

        return $production;
    }

    /**
     * Food storage capacity.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFoodStorage(PlanetService $planet): float
    {
        $data = $this->getData($planet);

        return $data === null ? 0.0 : floor(self::levelValue($data['storage'][0], $data['storage'][1], $this->buildingLevel($planet, 2)));
    }

    /**
     * T1 population the food production feeds without the stock (the tooltip's "Satisfied"): living space * made /
     * eaten at full, at most the living space.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getCapableToFeed(PlanetService $planet): float
    {
        $perLifeform = $this->getFoodPerLifeformPerHour($planet);

        return $perLifeform > 0 ? $this->getFoodProductionPerHour($planet) / $perLifeform : 0.0;
    }

    /**
     * T1 population now (the stored value; a planet never settled counts as full).
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getPopulation(PlanetService $planet): float
    {
        return $planet->getLifeformPopulation() ?? $this->getLivingSpace($planet);
    }

    /**
     * Food stock now (a planet never settled counts as full).
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFood(PlanetService $planet): float
    {
        return $planet->getLifeformFood() ?? $this->getFoodStorage($planet);
    }

    /**
     * Population of each tier: T1, T2 = T1 * 1% per level of the slot-4 building, T3 = T2 * 1% per level of the
     * slot-5 building (each at most 100%).
     *
     * @param PlanetService $planet
     * @return array{1: float, 2: float, 3: float}
     */
    public function getTierPopulations(PlanetService $planet): array
    {
        return self::tierPopulationsFrom($this->getPopulation($planet), $this->buildingLevel($planet, 4), $this->buildingLevel($planet, 5));
    }

    /**
     * Tier populations from a T1 population and the levels of the two training buildings.
     *
     * @param float $t1
     * @param int $t2BuildingLevel
     * @param int $t3BuildingLevel
     * @return array{1: float, 2: float, 3: float}
     */
    public static function tierPopulationsFrom(float $t1, int $t2BuildingLevel, int $t3BuildingLevel): array
    {
        $t1 = floor($t1);
        $t2 = floor($t1 * min($t2BuildingLevel / 100, 1));
        $t3 = floor($t2 * min($t3BuildingLevel / 100, 1));

        return [1 => $t1, 2 => $t2, 3 => $t3];
    }

    /**
     * Whether a research slot has the population it needs (always true when the universe does not require it).
     *
     * @param array{1: float, 2: float, 3: float} $tierPopulations
     * @param int $slot
     * @return bool
     */
    public function isSlotPopulated(array $tierPopulations, int $slot): bool
    {
        if (!$this->settingsService->lifeformPopulationRequired()) {
            return true;
        }

        $tier = LifeformSpecies::tierOfSlot($slot);

        return $tierPopulations[$tier] >= self::SLOT_POPULATION[$slot];
    }

    /**
     * Settle population and food over a span: food is made, eaten and converted (only while the stock stays above 0),
     * the population grows towards its living space, or, with an empty stock and too little production, shrinks
     * towards what the production feeds. A planet never settled starts at its living space with a full food storage.
     * Stores the result on the planet (not saved).
     *
     * @param PlanetService $planet
     * @param float $hours
     * @param float $conversionPerHour Food the scanner converts per hour (0 when it does not convert food).
     * @return float Food converted in the span.
     */
    public function settle(PlanetService $planet, float $hours, float $conversionPerHour = 0.0): float
    {
        if ($this->getData($planet) === null) {
            if ($planet->getLifeformPopulation() !== null || $planet->getLifeformFood() !== null) {
                $planet->setLifeformPopulationAndFood(null, null, false);
            }

            return 0.0;
        }

        $space = $this->getLivingSpace($planet);
        $storage = $this->getFoodStorage($planet);
        // More lifeforms than living space (e.g. after a housing level went away) cannot stay.
        $population = min($this->getPopulation($planet), $space);
        $food = $this->getFood($planet);
        $converted = 0.0;

        if ($hours > 0) {
            $made = $this->getFoodProductionPerHour($planet);
            $perLifeform = $this->getFoodPerLifeformPerHour($planet);
            $growth = $this->getGrowthPerHour($planet);
            $fed = $perLifeform > 0 ? $made / $perLifeform : $space;

            $steps = (int)min(self::MAX_STEPS, max(1, ceil($hours / self::STEP_HOURS)));
            $dt = $hours / $steps;
            for ($i = 0; $i < $steps; $i++) {
                $stock = $food + ($made - $population * $perLifeform) * $dt;
                $drain = min($conversionPerHour * $dt, max(0.0, $stock));
                $stock -= $drain;
                $converted += $drain;

                $starving = $stock < 0;
                $food = max(0.0, min($stock, max($storage, $food)));

                // Fed from the stock the population grows to its living space; without stock it moves towards what
                // the production alone feeds.
                $target = $starving ? min($space, $fed) : $space;
                if ($population < $target) {
                    $population = min($target, $population + $growth * $dt);
                } elseif ($population > $target) {
                    $population = max($target, $population - $growth * $dt);
                }
            }
        }

        // Population growth only matters for the research weights when it fills or empties a research slot.
        $before = $this->populatedSlotsKey($planet, $planet->getLifeformPopulation());
        $planet->setLifeformPopulationAndFood($population, $food, false, $before !== $this->populatedSlotsKey($planet, $population));

        return $converted;
    }

    /**
     * Which research slots of the planet a T1 population fills (one character per slot), computed like
     * LifeformService::getResearchContributions() does (null: a planet never settled counts as full).
     *
     * @param PlanetService $planet
     * @param float|null $population
     * @return string
     */
    private function populatedSlotsKey(PlanetService $planet, float|null $population): string
    {
        $species = $planet->getLifeformSpecies();
        $levels = $planet->getLifeformLevels();
        $tiers = self::tierPopulationsFrom(
            $population ?? self::livingSpaceFor($species, $levels),
            $levels[$species->buildingId(4)] ?? 0,
            $levels[$species->buildingId(5)] ?? 0
        );

        $key = '';
        for ($slot = 1; $slot <= LifeformSpecies::RESEARCH_SLOT_COUNT; $slot++) {
            $key .= $this->isSlotPopulated($tiers, $slot) ? '1' : '0';
        }

        return $key;
    }
}
