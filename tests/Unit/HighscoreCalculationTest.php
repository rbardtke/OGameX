<?php

namespace Tests\Unit;

use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Tests\UnitTestCase;

class HighscoreCalculationTest extends UnitTestCase
{
    /**
     * Set up common test components.
     * @throws BindingResolutionException
     */
    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * Calculate cumulative cost using iterative method (excluding energy)
     */
    private function calculateIterativeCost(string $machine_name, int $level): \OGame\Models\Resources
    {
        $result = new \OGame\Models\Resources(0, 0, 0, 0);
        for ($i = 1; $i <= $level; $i++) {
            $price = \OGame\Services\ObjectService::getObjectRawPrice($machine_name, $i);
            $result->metal->add($price->metal);
            $result->crystal->add($price->crystal);
            $result->deuterium->add($price->deuterium);
        }
        return $result;
    }

    /**
     * Test that the planet score is calculated correctly based on building levels.
     */
    public function testBuildingScore(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'crystal_mine' => 10,
            'solar_plant' => 10,
        ]);

        // Check that the score is calculated correctly based on spent resouces for above.
        // buildings = 33k = 33
        $this->assertEquals(33, $this->planetService->getPlanetScore());
    }

    /**
     * Test that the planet score is calculated correctly based on unit amounts.
     */
    public function testUnitScore(): void
    {
        $this->createAndSetPlanetModel([
            'light_fighter' => 10,
            'battle_ship' => 10,
        ]);

        // Check that the score is calculated correctly based on spent resouces for above.
        // light fighter = 4k * 10 = 40
        // battleship = 60k * 10 = 600
        $this->assertEquals(640, $this->planetService->getPlanetScore());
    }

    /**
     * Test that the planet score is calculated correctly based on building levels and unit count combined.
     */
    public function testBuildingUnitScore(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'crystal_mine' => 10,
            'solar_plant' => 10,
            'light_fighter' => 10,
            'battle_ship' => 10,
        ]);

        // Check that the score is calculated correctly based on spent resouces for above.
        // light fighter = 4k * 10 = 40
        // battleship = 60k * 10 = 600
        // buildings = 33k = 33
        $this->assertEquals(673, $this->planetService->getPlanetScore());
    }

    /**
     * Test that the player score is calculated correctly based on research levels.
     */
    public function testPlayerResearchScore(): void
    {
        $this->createAndSetUserTechModel([
            'laser_technology' => 3,
            'astrophysics' => 4,
            'shielding_technology' => 5,
        ]);

        // Check that the score is calculated correctly based on spent resouces for above.
        // laser_technology = 0.3 + 0.6 + 1.2 = 2.1
        // astrophysics = 16 + 28 + 49.1 + 85.7 = 178.8
        // shielding_technology = 0.8 + 1.6 + 3.2 + 6.4 + 12.8 = 24.8
        // Total = 205.7
        $this->assertEquals(205, $this->playerService->getResearchScore());
    }

    /**
     * Test that the planet score is calculated correctly based on building levels and unit count combined.
     * @throws Exception
     */
    public function testEconomyScore(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'small_cargo' => 10,
            'battle_ship' => 10, // This should not affect economy points as this is not a civil ship.
        ]);

        // Check that the point count is calculated correctly based on spent resources for above.
        $this->assertEquals(28, $this->planetService->getPlanetScoreEconomy());
    }

    /**
     * Test that the planet score is calculated correctly based on building levels and unit count combined.
     * @throws Exception
     */
    public function testMilitaryPoints(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine' => 10, // This should not affect the military points.
            'small_cargo' => 10, // This should be calculated as 50% because it is a civil ship.
            'light_fighter' => 10, // 100%
            'battle_ship' => 10, // 100%
        ]);

        // Check that the score is correctly calculated according to the military score formula.
        $this->assertEquals(660, $this->planetService->getPlanetMilitaryScore());
    }

    /**
     * Property Test: cumulative cost equals the sum of each level's own price
     */
    public function testCumulativeCostEqualsSumOfLevelPrices(): void
    {
        $testCases = [
            ['metal_mine', 10],
            ['metal_mine', 30],
            ['metal_mine', 50],
            ['crystal_mine', 15],
            ['crystal_mine', 40],
            ['deuterium_synthesizer', 20],
            ['solar_plant', 25],
            ['fusion_plant', 12],
            ['robot_factory', 10],
            ['shipyard', 12],
            ['research_lab', 10],
            ['alliance_depot', 7],
            ['missile_silo', 5],
            ['nanite_factory', 4],
            ['terraformer', 3],
            ['space_dock', 2],
            ['astrophysics', 4],
            ['astrophysics', 15],
            ['energy_technology', 12],
            ['graviton_technology', 3],
        ];

        foreach ($testCases as [$machine_name, $level]) {
            $optimized = \OGame\Services\ObjectService::getObjectCumulativeCost($machine_name, $level);
            $iterative = $this->calculateIterativeCost($machine_name, $level);

            $this->assertEquals($iterative->metal->get(), $optimized->metal->get(), "Metal for {$machine_name} level {$level}");
            $this->assertEquals($iterative->crystal->get(), $optimized->crystal->get(), "Crystal for {$machine_name} level {$level}");
            $this->assertEquals($iterative->deuterium->get(), $optimized->deuterium->get(), "Deuterium for {$machine_name} level {$level}");
        }
    }

    /**
     * Property Test: Final score accuracy
     */
    public function testFinalScoreAccuracy(): void
    {
        $testCases = [
            ['metal_mine', 10],
            ['metal_mine', 30],
            ['metal_mine', 50],
            ['crystal_mine', 15],
            ['crystal_mine', 40],
            ['deuterium_synthesizer', 20],
            ['solar_plant', 25],
            ['fusion_plant', 12],
            ['robot_factory', 10],
            ['shipyard', 12],
            ['research_lab', 10],
        ];

        foreach ($testCases as [$machine_name, $level]) {
            $optimized = \OGame\Services\ObjectService::getObjectCumulativeCost($machine_name, $level);
            $iterative = $this->calculateIterativeCost($machine_name, $level);

            $optimized_score = (int)floor($optimized->sum() / 1000);
            $iterative_score = (int)floor($iterative->sum() / 1000);

            $this->assertEquals($iterative_score, $optimized_score, "Score for {$machine_name} level {$level}");
        }
    }

    /**
     * Property Test: Resource independence
     */
    public function testResourceIndependence(): void
    {
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('metal_mine', 10);

        $this->assertGreaterThanOrEqual(0, $result->metal->get());
        $this->assertGreaterThanOrEqual(0, $result->crystal->get());
        $this->assertGreaterThanOrEqual(0, $result->deuterium->get());

        $result2 = \OGame\Services\ObjectService::getObjectCumulativeCost('crystal_mine', 10);
        $this->assertNotEquals($result->sum(), $result2->sum());
    }

    /**
     * Property Test: Energy exclusion
     */
    public function testEnergyExclusion(): void
    {
        $testCases = ['solar_plant', 'fusion_plant', 'terraformer', 'space_dock', 'metal_mine'];

        foreach ($testCases as $machine_name) {
            $result = \OGame\Services\ObjectService::getObjectCumulativeCost($machine_name, 10);
            $this->assertEquals(0, $result->energy->get(), "Energy should be 0 for {$machine_name}");
        }
    }

    /**
     * Unit Test: Edge case - Level 0 returns zero cost
     */
    public function testEdgeCaseLevel0(): void
    {
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('metal_mine', 0);

        $this->assertEquals(0, $result->metal->get());
        $this->assertEquals(0, $result->crystal->get());
        $this->assertEquals(0, $result->deuterium->get());
        $this->assertEquals(0, $result->energy->get());
        $this->assertEquals(0, $result->sum());
    }

    /**
     * Unit Test: Edge case - Level 1 returns base price
     */
    public function testEdgeCaseLevel1(): void
    {
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('metal_mine', 1);
        $base_price = \OGame\Services\ObjectService::getObjectRawPrice('metal_mine', 1);

        $this->assertEquals($base_price->metal->get(), $result->metal->get());
        $this->assertEquals($base_price->crystal->get(), $result->crystal->get());
        $this->assertEquals($base_price->deuterium->get(), $result->deuterium->get());
        $this->assertEquals(0, $result->energy->get());
    }

    /**
     * Unit Test: Edge case - Factor = 1 uses linear formula
     */
    public function testEdgeCaseFactorEquals1(): void
    {
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('alliance_depot', 5);
        $this->assertGreaterThan(0, $result->sum());
    }

    /**
     * Unit Test: Invalid machine name returns zero cost
     */
    public function testInvalidMachineNameReturnsZero(): void
    {
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('invalid_building_name', 10);

        $this->assertEquals(0, $result->metal->get());
        $this->assertEquals(0, $result->crystal->get());
        $this->assertEquals(0, $result->deuterium->get());
        $this->assertEquals(0, $result->energy->get());
        $this->assertEquals(0, $result->sum());
    }

    /**
     * Unit Test: Specific known value - Metal Mine level 10
     */
    public function testSpecificValueMetalMineLevel10(): void
    {
        // Sum of floor(60 * 1.5^(L-1)) and floor(15 * 1.5^(L-1)) for L = 1..10.
        // (The closed-form geometric sum would give 6,799 / 1,699.)
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('metal_mine', 10);

        $this->assertEquals(6796, $result->metal->get());
        $this->assertEquals(1694, $result->crystal->get());
        $this->assertEquals(0, $result->deuterium->get());
    }

    /**
     * Unit Test: Specific known value - Crystal Mine level 20
     */
    public function testSpecificValueCrystalMineLevel20(): void
    {
        // Sum of floor(48 * 1.6^(L-1)) and floor(24 * 1.6^(L-1)) for L = 1..20.
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('crystal_mine', 20);

        $this->assertEquals(967050, $result->metal->get());
        $this->assertEquals(483521, $result->crystal->get());
        $this->assertEquals(0, $result->deuterium->get());
    }

    /**
     * Unit Test: Astrophysics levels are each rounded to the nearest 100 before summing.
     */
    public function testSpecificValueAstrophysics(): void
    {
        // Level prices: 4,000 / 7,000 / 12,300 / 21,400 metal (8,000 / 14,000 / 24,500 / 42,900 crystal).
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('astrophysics', 4);
        $this->assertEquals(44700, $result->metal->get());
        $this->assertEquals(89400, $result->crystal->get());
        $this->assertEquals(44700, $result->deuterium->get());

        // The closed-form geometric sum would give 1,431,410 / 2,862,820 / 1,431,410.
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('astrophysics', 10);
        $this->assertEquals(1431500, $result->metal->get());
        $this->assertEquals(2862800, $result->crystal->get());
        $this->assertEquals(1431500, $result->deuterium->get());
    }

    /**
     * Unit Test: the cached prefix sums give the same result regardless of lookup order.
     */
    public function testCumulativeCostLookupOrder(): void
    {
        $high = \OGame\Services\ObjectService::getObjectCumulativeCost('deuterium_synthesizer', 30);
        $low = \OGame\Services\ObjectService::getObjectCumulativeCost('deuterium_synthesizer', 10);
        $highAgain = \OGame\Services\ObjectService::getObjectCumulativeCost('deuterium_synthesizer', 30);

        $this->assertEquals(25495, $low->metal->get());
        $this->assertEquals(8496, $low->crystal->get());
        $this->assertEquals($high->sum(), $highAgain->sum());
        $this->assertEquals($this->calculateIterativeCost('deuterium_synthesizer', 30)->sum(), $high->sum());
    }

    /**
     * Unit Test: Specific known value - Research Lab level 5
     */
    public function testSpecificValueResearchLabLevel5(): void
    {
        // 200 / 400 / 200 with factor 2: 200 * (1 + 2 + 4 + 8 + 16) = 6,200 metal.
        $result = \OGame\Services\ObjectService::getObjectCumulativeCost('research_lab', 5);

        $this->assertEquals(6200, $result->metal->get());
        $this->assertEquals(12400, $result->crystal->get());
        $this->assertEquals(6200, $result->deuterium->get());
    }

    /**
     * Unit Test: High level building (level 50+)
     */
    public function testHighLevelBuilding(): void
    {
        $optimized = \OGame\Services\ObjectService::getObjectCumulativeCost('metal_mine', 50);
        $iterative = $this->calculateIterativeCost('metal_mine', 50);

        $this->assertEquals($iterative->metal->get(), $optimized->metal->get());
        $this->assertEquals($iterative->crystal->get(), $optimized->crystal->get());
        $this->assertEquals(floor($iterative->sum() / 1000), floor($optimized->sum() / 1000));
    }

    /**
     * Unit Test: Integer overflow protection for research score
     */
    public function testResearchScoreOverflowProtection(): void
    {
        // Set extremely high research levels that would cause overflow
        $this->createAndSetUserTechModel([
            'laser_technology' => 200,  // Very high level
            'astrophysics' => 200,       // Very high level
            'shielding_technology' => 200, // Very high level
        ]);

        $score = $this->playerService->getResearchScore();

        // Should not throw an error and should return PHP_INT_MAX
        $this->assertEquals(PHP_INT_MAX, $score);
    }

    /**
     * Unit Test: Integer overflow protection for player total score
     */
    public function testPlayerScoreOverflowProtection(): void
    {
        // Create a planet with very high buildings
        $this->createAndSetPlanetModel([
            'metal_mine' => 200,  // Very high level
            'crystal_mine' => 200, // Very high level
        ]);

        // Set very high research levels
        $this->createAndSetUserTechModel([
            'laser_technology' => 200,
            'astrophysics' => 200,
        ]);

        $highscoreService = app(\OGame\Services\HighscoreService::class);
        $score = $highscoreService->getPlayerScore($this->playerService);

        // Should not throw an error and should return PHP_INT_MAX
        $this->assertEquals(PHP_INT_MAX, $score);
    }
}
