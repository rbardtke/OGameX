<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Date;
use OGame\Enums\Officer;
use OGame\Services\SettingsService;
use Tests\UnitTestCase;

class ResourceProductionTest extends UnitTestCase
{
    /**
     * Set up common test components.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlanetService();

        // Set the universe speed to 1x for this test.
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 8);
    }

    /**
     * Test metal mine production with positive energy production.
     */
    public function testMineProduction(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine_percent' => 10,
            'metal_mine' => 20,
            'crystal_mine_percent' => 10,
            'crystal_mine' => 20,
            'deuterium_synthesizer_percent' => 10,
            'deuterium_synthesizer' => 20,
            'solar_plant' => 20,
            'solar_plant_percent' => 10,
        ]);

        // Assertions for production values with positive energy
        $this->assertGreaterThan(1000, $this->planetService->getMetalProductionPerHour());
        $this->assertGreaterThan(1000, $this->planetService->getCrystalProductionPerHour());
        $this->assertGreaterThan(500, $this->planetService->getDeuteriumProductionPerHour());
    }

    /**
     * Test metal mine production with zero energy production.
     */
    public function testMineProductionNoEnergy(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine_percent' => 10,
            'metal_mine' => 20,
            'crystal_mine_percent' => 10,
            'crystal_mine' => 20,
            'deuterium_synthesizer_percent' => 10,
            'deuterium_synthesizer' => 20,
            'solar_plant' => 0,
            'solar_plant_percent' => 10,
        ]);

        $position = $this->planetService->getPlanetCoordinates()->position;

        // Get the bonus for the planet position
        $bonus_planet_position_bonuses = $this->planetService->getProductionForPositionBonuses($position);

        // Assertions for production values with zero energy
        $this->assertEquals(240 * $bonus_planet_position_bonuses["metal"], $this->planetService->getMetalProductionPerHour());
        $this->assertEquals(120 * $bonus_planet_position_bonuses["crystal"], $this->planetService->getCrystalProductionPerHour());
        $this->assertEquals(0, $this->planetService->getDeuteriumProductionPerHour());
    }

    /**
     * Test solar satellite energy production.
     */
    public function testSolarSatelliteEnergyProduction(): void
    {
        $this->createAndSetPlanetModel([
            'solar_satellite' => 100,
            'solar_satellite_percent' => 10,
            'temp_max' => 100
        ]);

        $this->assertEquals(4000, $this->planetService->energyProduction()->get());
    }

    /**
     * Test that fusion plant energy production depends on deuterium storage.
     */
    public function testFusionPlantEnergyProductionScalesWithDeuterium(): void
    {
        // Test with positive deuterium production
        $this->createAndSetPlanetModel([
            'deuterium_synthesizer' => 20,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 20,
            'fusion_plant_percent' => 10,
            'deuterium' => 1000, // Some deuterium in storage
        ]);

        $fullEnergy = $this->planetService->energyProduction()->get();
        $this->assertGreaterThan(0, $fullEnergy, 'Fusion plant should produce energy when deuterium storage is above 0');

        // Test with negative deuterium production but deuterium still in storage
        $this->createAndSetPlanetModel([
            'deuterium_synthesizer' => 0,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 20,
            'fusion_plant_percent' => 10,
            'deuterium' => 500, // Some deuterium in storage
        ]);

        $energyWithStorage = $this->planetService->energyProduction()->get();
        $this->assertEquals($fullEnergy, $energyWithStorage, 'Fusion plant should produce full energy when deuterium storage is above 0, regardless of production rate');

        // Test with positive deuterium production but no deuterium in storage
        $this->createAndSetPlanetModel([
            'deuterium_synthesizer' => 30,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 20,
            'fusion_plant_percent' => 10,
            'deuterium' => 0, // No deuterium in storage
        ]);

        $noStorageEnergy = $this->planetService->energyProduction()->get();
        $this->assertGreaterThan(0, $noStorageEnergy, 'Fusion plant should produce energy when deuterium production is positive but deuterium storage is 0');

        // Test with negative deuterium production and no deuterium in storage
        $this->createAndSetPlanetModel([
            'deuterium_synthesizer' => 10,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 20,
            'fusion_plant_percent' => 10,
            'deuterium' => 0, // No deuterium in storage
        ]);

        $noStorageEnergy = $this->planetService->energyProduction()->get();
        $this->assertEquals(0, $noStorageEnergy, 'Fusion plant should produce no energy when deuterium storage is 0');
    }

    /**
     * Test Planet Position and Plasma Technology bonus application to both mine and planet position bonus
     * Note: Plasma Technology does not apply to basic income, but Planet Slot does apply to basic income
     */
    public function testPlanetSlotAndPlasmaProductionBonus(): void
    {
        $this->createAndSetUserTechModel([
            'plasma_technology' => 12,
        ]);

        // Live OGame: base = trunc(k * speed * (1 + position) * L * 1.1^L), bonuses added unrounded on it,
        // basic income truncated per resource. Values per hour at 8x speed:
        // position 8 metal: basic trunc(240 * 1.35) = 324; mine trunc(30 * 8 * 1.35 * 20 * 1.1^20) = 43_594,
        //     plasma 12%: 43_594 * 1.12 = 48_825.28 -> total 49_149.28
        // crystal: basic 120; mine trunc(20 * 8 * 20 * 1.1^20) = 21_527, plasma 7.92% -> 23_351.9384
        // deuterium: trunc(8 * 10 * 20 * 1.1^20 * (1.36 - 0.004 * 47)) = 12_615, plasma 3.96% -> 13_114.554
        //      planet avg temp = (27 + 67) / 2 = 47

        // +35% metal production (basic + mine), +12% plasma tech
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'metal_mine_percent' => 10,
            'metal_mine' => 20,
            'crystal_mine_percent' => 10,
            'crystal_mine' => 20,
            'deuterium_synthesizer_percent' => 10,
            'deuterium_synthesizer' => 20,
            'solar_plant' => 50, // ensures 100% production factor
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $this->assertEqualsWithDelta(49_149.28, $this->planetService->getMetalProductionPerHour(), 0.001);
        $this->assertEqualsWithDelta(23_351.9384, $this->planetService->getCrystalProductionPerHour(), 0.001);
        $this->assertEqualsWithDelta(13_114.554, $this->planetService->getDeuteriumProductionPerHour(), 0.001);

        // +40% crystal production, +7.92% (1+0.0066*12) plasma tech
        $this->createAndSetPlanetModel([
            'planet' => 1,
            'metal_mine_percent' => 10,
            'metal_mine' => 20,
            'crystal_mine_percent' => 10,
            'crystal_mine' => 20,
            'deuterium_synthesizer_percent' => 10,
            'deuterium_synthesizer' => 20,
            'solar_plant' => 50, // ensures 100% production factor
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // position 1: metal 240 + trunc(30 * 8 * 20 * 1.1^20) = 32_291 * 1.12 = 36_405.92
        // crystal: basic trunc(120 * 1.4) = 168 + trunc(20 * 8 * 1.4 * 20 * 1.1^20) = 30_138 * 1.0792 = 32_694.0088
        $this->assertEqualsWithDelta(36_405.92, $this->planetService->getMetalProductionPerHour(), 0.001);
        $this->assertEqualsWithDelta(32_694.0088, $this->planetService->getCrystalProductionPerHour(), 0.001);
        $this->assertEqualsWithDelta(13_114.554, $this->planetService->getDeuteriumProductionPerHour(), 0.001);
    }

    /**
     * Test that production values are consistent across all displays.
     * This verifies that tooltip, building popup, and resource settings all show the same values.
     */
    public function testProductionConsistencyAcrossDisplays(): void
    {
        // Set economy speed to 1 for easier verification
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 1,
            'metal_mine_percent' => 10,
            'crystal_mine' => 1,
            'crystal_mine_percent' => 10,
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 3,
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // Test metal mine
        $metal_from_database = $this->planetService->getMetalProductionPerHour();
        $metal_from_object = $this->planetService->getObjectProduction('metal_mine', 1)->metal->get();
        $this->assertEquals($metal_from_object, $metal_from_database - 30, 'Metal mine production should match between getObjectProduction and database (minus base income)');

        // Test crystal mine
        $crystal_from_database = $this->planetService->getCrystalProductionPerHour();
        $crystal_from_object = $this->planetService->getObjectProduction('crystal_mine', 1)->crystal->get();
        $this->assertEquals($crystal_from_object, $crystal_from_database - 15, 'Crystal mine production should match between getObjectProduction and database (minus base income)');

        // Test deuterium synthesizer
        $deuterium_from_database = $this->planetService->getDeuteriumProductionPerHour();
        $deuterium_from_object = $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get();
        $this->assertEquals($deuterium_from_object, $deuterium_from_database, 'Deuterium synthesizer production should match between getObjectProduction and database (no base income)');
    }

    /**
     * Test that displayed production is truncated, as live OGame shows it.
     */
    public function testProductionRoundingConsistency(): void
    {
        // Set economy speed to 1 for easier verification
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 1,
            'metal_mine_percent' => 10,
            'crystal_mine' => 1,
            'crystal_mine_percent' => 10,
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 3,
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // Get production values
        $metal_production = $this->planetService->getObjectProduction('metal_mine', 1)->metal->get();
        $crystal_production = $this->planetService->getObjectProduction('crystal_mine', 1)->crystal->get();
        $deuterium_production = $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get();

        // Verify that production values are whole numbers (truncated)
        $this->assertEquals((int)$metal_production, $metal_production, 'Metal production should be rounded to integer');
        $this->assertEquals((int)$crystal_production, $crystal_production, 'Crystal production should be rounded to integer');
        $this->assertEquals((int)$deuterium_production, $deuterium_production, 'Deuterium production should be rounded to integer');

        // Verify positive production values (with base formula at level 1)
        // Metal: 30 * 1 * 1.1^1 = 33
        $this->assertEquals(33, $metal_production, 'Metal mine level 1 should produce 33/hour at 1x speed');
        // Crystal: 20 * 1 * 1.1^1 = 22
        $this->assertEquals(22, $crystal_production, 'Crystal mine level 1 should produce 22/hour at 1x speed');
        // Deuterium: 10 * 1 * 1.1^1 * (1.36 - 0.004 * 47) = 12.892 -> trunc = 12
        $this->assertEquals(12, $deuterium_production, 'Deuterium synthesizer level 1 should produce 12/hour (truncated) at 1x speed');
    }

    /**
     * Test production calculations for all resource buildings at various levels.
     */
    public function testAllBuildingProductionCalculations(): void
    {
        // Set economy speed to 1 for easier verification
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'solar_plant' => 10,
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // Test Metal Mine at levels 1-3
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 1, 'metal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        $this->assertEquals(33, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 2, 'metal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        // 30 * 2 * 1.1^2 = 72.6 -> 72
        $this->assertEquals(72, $this->planetService->getObjectProduction('metal_mine', 2)->metal->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 3, 'metal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        // 30 * 3 * 1.1^3 = 119.79 -> 119
        $this->assertEquals(119, $this->planetService->getObjectProduction('metal_mine', 3)->metal->get());

        // Test Crystal Mine at levels 1-3
        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 1, 'crystal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        $this->assertEquals(22, $this->planetService->getObjectProduction('crystal_mine', 1)->crystal->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 2, 'crystal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        // 20 * 2 * 1.1^2 = 48.4 -> 48
        $this->assertEquals(48, $this->planetService->getObjectProduction('crystal_mine', 2)->crystal->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 3, 'crystal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        // 20 * 3 * 1.1^3 = 79.86 -> 79
        $this->assertEquals(79, $this->planetService->getObjectProduction('crystal_mine', 3)->crystal->get());

        // Test Deuterium Synthesizer at levels 1-3
        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 1, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        // 10 * 1 * 1.1^1 * (1.36 - 0.004 * 47) = 12.892 -> 12
        $this->assertEquals(12, $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 2, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        // 10 * 2 * 1.1^2 * (1.36 - 0.004 * 47) = 28.362... -> 28
        $this->assertEquals(28, $this->planetService->getObjectProduction('deuterium_synthesizer', 2)->deuterium->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 3, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        // 10 * 3 * 1.1^3 * (1.36 - 0.004 * 47) = 46.798... -> 46
        $this->assertEquals(46, $this->planetService->getObjectProduction('deuterium_synthesizer', 3)->deuterium->get());
    }

    /**
     * Test production calculations at higher levels to ensure exponential formula works correctly.
     */
    public function testProductionAtHigherLevels(): void
    {
        // Set economy speed to 1 for easier verification
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'solar_plant' => 30,
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // Test Metal Mine at levels 5, 10, 15, 20
        // Level 5: 30 * 5 * 1.1^5 = 241.58 -> 241
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 5, 'metal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(241, $this->planetService->getObjectProduction('metal_mine', 5)->metal->get());

        // Level 10: 30 * 10 * 1.1^10 = 778.12 -> 778
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 10, 'metal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(778, $this->planetService->getObjectProduction('metal_mine', 10)->metal->get());

        // Level 15: 30 * 15 * 1.1^15 = 1879.76 -> 1879
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 15, 'metal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(1879, $this->planetService->getObjectProduction('metal_mine', 15)->metal->get());

        // Level 20: 30 * 20 * 1.1^20 = 4036.50 -> 4036
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 20, 'metal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(4036, $this->planetService->getObjectProduction('metal_mine', 20)->metal->get());

        // Test Crystal Mine at levels 5, 10, 15
        // Level 5: 20 * 5 * 1.1^5 = 161.05 -> 161
        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 5, 'crystal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(161, $this->planetService->getObjectProduction('crystal_mine', 5)->crystal->get());

        // Level 10: 20 * 10 * 1.1^10 = 518.75 -> 518
        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 10, 'crystal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(518, $this->planetService->getObjectProduction('crystal_mine', 10)->crystal->get());

        // Level 15: 20 * 15 * 1.1^15 = 1253.17 -> 1253
        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 15, 'crystal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(1253, $this->planetService->getObjectProduction('crystal_mine', 15)->crystal->get());

        // Test Deuterium Synthesizer at levels 5, 10 (with temperature dependency)
        // Level 5: 10 * 5 * 1.1^5 * (1.36 - 0.004 * 47) = 94.375... -> 94
        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 5, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        $this->assertEquals(94, $this->planetService->getObjectProduction('deuterium_synthesizer', 5)->deuterium->get());

        // Level 10: 10 * 10 * 1.1^10 * (1.36 - 0.004 * 47) = 303.986... -> 303
        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 10, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        $this->assertEquals(303, $this->planetService->getObjectProduction('deuterium_synthesizer', 10)->deuterium->get());
    }

    /**
     * Test production with different economy speeds.
     */
    public function testProductionWithDifferentEconomySpeeds(): void
    {
        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 1,
            'metal_mine_percent' => 10,
            'solar_plant' => 3,
            'solar_plant_percent' => 10,
        ]);

        // Test at 1x speed
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);
        $this->planetService->updateResourceProductionStats(false);
        $this->assertEquals(33, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());

        // Test at 2x speed: 30 * 1 * 1.1^1 * 2 = 66
        $settingsService->set('economy_speed', 2);
        $this->planetService->updateResourceProductionStats(false);
        $this->assertEquals(66, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());

        // Test at 5x speed: 30 * 1 * 1.1^1 * 5 = 165
        $settingsService->set('economy_speed', 5);
        $this->planetService->updateResourceProductionStats(false);
        $this->assertEquals(165, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());

        // Test at 10x speed: 30 * 1 * 1.1^1 * 10 = 330
        $settingsService->set('economy_speed', 10);
        $this->planetService->updateResourceProductionStats(false);
        $this->assertEquals(330, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());
    }

    /**
     * Test that production factor (energy shortage) affects all mines correctly.
     */
    public function testProductionFactorAffectsAllMines(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        // Create scenario with insufficient energy (50% production factor)
        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 10,
            'metal_mine_percent' => 10,
            'crystal_mine' => 10,
            'crystal_mine_percent' => 10,
            'deuterium_synthesizer' => 10,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 5, // Not enough energy
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $production_factor = $this->planetService->getResourceProductionFactor();

        // With energy shortage, production factor should be less than 100%
        $this->assertLessThan(100, $production_factor, 'Production factor should be less than 100% with insufficient energy');

        // Total production should be reduced by the production factor
        $metal_production = $this->planetService->getMetalProductionPerHour();
        $base_income = $this->planetService->getPlanetBasicIncome();

        // Metal production should be: base + (mine_production * factor)
        // With energy shortage, total production should be less than full production
        $this->assertLessThan(30 + 779, $metal_production, 'Metal production should be reduced by production factor');
    }

    /**
     * Test deuterium production at different temperatures.
     */
    public function testDeuteriumProductionTemperatureDependency(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        // Test at cold temperature (higher production)
        // Temp avg = (0 + 10) / 2 = 5
        // Formula: 10 * 1 * 1.1^1 * (1.36 - 0.004 * 5) = 14.74 -> 14
        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 5,
            'solar_plant_percent' => 10,
            'temp_min' => 0,
            'temp_max' => 10,
        ]);
        $cold_production = $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get();
        $this->assertEquals(14, $cold_production);

        // Test at hot temperature (lower production)
        // Temp avg = (100 + 120) / 2 = 110
        // Formula: 10 * 1 * 1.1^1 * (1.36 - 0.004 * 110) = 10.12 -> 10
        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 5,
            'solar_plant_percent' => 10,
            'temp_min' => 100,
            'temp_max' => 120,
        ]);
        $hot_production = $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get();
        $this->assertEquals(10, $hot_production);

        // Cold planets should produce more deuterium than hot planets
        $this->assertGreaterThan($hot_production, $cold_production, 'Cold planets should produce more deuterium than hot planets');
    }

    /**
     * Live OGame: the deuterium synthesizer temperature term is (1.36 - 0.004 * Tavg).
     * Synthesizer 20 at Tavg -110 (planet -130..-90) at speed 1:
     * trunc(10 * 20 * 1.1^20 * (1.36 + 0.44)) = trunc(1345.50 * 1.8) = 2421 (live vector).
     */
    public function testDeuteriumProductionLiveTemperatureTerm(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 8,
            'deuterium_synthesizer' => 20,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 40,
            'solar_plant_percent' => 10,
            'temp_min' => -130,
            'temp_max' => -90,
        ]);

        $this->assertEquals(-110, $this->planetService->getPlanetTempAvg());
        $this->assertEquals(2421, $this->planetService->getObjectProduction('deuterium_synthesizer', 20)->deuterium->get());
        $this->assertEquals(2421, $this->planetService->getDeuteriumProductionPerHour());

        // Hot planet, Tavg 60 (40..80): trunc(1345.50 * (1.36 - 0.24)) = trunc(1506.96) = 1506
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'deuterium_synthesizer' => 20,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 40,
            'solar_plant_percent' => 10,
            'temp_min' => 40,
            'temp_max' => 80,
        ]);

        $this->assertEquals(1506, $this->planetService->getObjectProduction('deuterium_synthesizer', 20)->deuterium->get());
    }

    /**
     * Live OGame vector: metal mine 10 at position 8, speed 1, enough energy.
     * trunc(30 * 1.35 * 10 * 1.1^10) = 1050 + basic trunc(30 * 1.35) = 40 -> 1090 metal; crystal basic 15.
     * Energy use floor(10 * 10 * 1.1^10) = floor(259.37) = 259 (rounded down).
     */
    public function testLiveVectorMetalMine10Position8(): void
    {
        $this->setLiveVectorBaseline();
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'metal_mine' => 10,
            'metal_mine_percent' => 10,
            'solar_plant' => 20,
            'solar_plant_percent' => 10,
        ]);

        $this->assertEquals(1090, $this->planetService->getMetalProductionPerHour());
        $this->assertEquals(15, $this->planetService->getCrystalProductionPerHour());
        $this->assertEquals(259, $this->planetService->energyConsumption()->get());
        $this->assertEquals(1050, $this->planetService->getObjectProduction('metal_mine', 10)->metal->get());
        $this->assertEquals(-259, $this->planetService->getObjectProduction('metal_mine', 10)->energy->get());
    }

    /**
     * Live OGame vector: metal mine 10 at 50% setting, position 8, speed 1.
     * trunc(1050.47 * 0.5) = 525 + basic 40 = 565 metal; energy use floor(259.37 * 0.5) = 129.
     */
    public function testLiveVectorMetalMine10AtHalfSetting(): void
    {
        $this->setLiveVectorBaseline();
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'metal_mine' => 10,
            'metal_mine_percent' => 5,
            'solar_plant' => 20,
            'solar_plant_percent' => 10,
        ]);

        $this->assertEquals(565, $this->planetService->getMetalProductionPerHour());
        $this->assertEquals(129, $this->planetService->energyConsumption()->get());
    }

    /**
     * Live OGame vector: metal mine 10 with only solar plant 1, position 8, speed 1.
     * Energy 22 / 259, exact production factor 22/259 = 0.0849: metal 40 + 1050 * 22/259 = 129.189...
     */
    public function testLiveVectorExactProductionFactor(): void
    {
        $this->setLiveVectorBaseline();
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'metal_mine' => 10,
            'metal_mine_percent' => 10,
            'solar_plant' => 1,
            'solar_plant_percent' => 10,
        ]);

        $this->assertEquals(22, $this->planetService->energyProduction()->get());
        $this->assertEquals(259, $this->planetService->energyConsumption()->get());
        $this->assertEqualsWithDelta(22 / 259, $this->planetService->getResourceProductionFactorExact(), 0.0000001);
        $this->assertEquals(8, $this->planetService->getResourceProductionFactor());
        $this->assertEqualsWithDelta(40 + 1050 * 22 / 259, $this->planetService->getMetalProductionPerHour(), 0.000001);
    }

    /**
     * Live OGame vector: fusion reactor 10 at 50%, energy technology 12, speed 4.
     * Energy floor(30 * 10 * 1.17^10 * 0.5) = 721; deuterium burn trunc(10 * 10 * 1.1^10 * 0.5 * 4) = 518.
     */
    public function testLiveVectorFusionReactorAtHalfSetting(): void
    {
        $this->setLiveVectorBaseline(4);
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
            'energy_technology' => 12,
        ]);
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'fusion_plant' => 10,
            'fusion_plant_percent' => 5,
            'deuterium' => 100000,
        ]);

        $this->assertEquals(721, $this->planetService->energyProduction()->get());
        $this->assertEquals(-518, $this->planetService->getDeuteriumProductionPerHour());
    }

    /**
     * Live OGame: the fusion reactor's deuterium burn is not scaled by the production factor; the factor
     * applies to mine production only.
     * Synthesizer 10 at Tavg 47: trunc(10 * 10 * 1.1^10 * 1.172) = 303, consumption floor(518.75) = 518.
     * Fusion 1: energy floor(30 * 1.05) = 31, burn trunc(10 * 1.1) = 11. Factor 31/518.
     * Deuterium per hour = 303 * 31/518 - 11 = 7.133...
     */
    public function testFusionBurnNotScaledByProductionFactor(): void
    {
        $this->setLiveVectorBaseline();
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'deuterium_synthesizer' => 10,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 1,
            'fusion_plant_percent' => 10,
            'deuterium' => 100000,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $this->assertEquals(31, $this->planetService->energyProduction()->get());
        $this->assertEquals(518, $this->planetService->energyConsumption()->get());
        $this->assertEqualsWithDelta(303 * 31 / 518 - 11, $this->planetService->getDeuteriumProductionPerHour(), 0.000001);
    }

    /**
     * Live OGame vector: solar plant 30 with Engineer and Commanding Staff.
     * floor(floor(20 * 30 * 1.1^30) * (1 + 10% + 2%)) = floor(10469 * 1.12) = 11725.
     */
    public function testLiveVectorSolarPlantWithEngineerAndStaff(): void
    {
        $this->setLiveVectorBaseline();
        $user = $this->playerService->getUser();
        foreach (Officer::cases() as $officer) {
            $user->{$officer->expiryColumn()} = Date::now()->addDay();
        }

        $this->createAndSetPlanetModel([
            'planet' => 8,
            'solar_plant' => 30,
            'solar_plant_percent' => 10,
        ]);

        $this->assertTrue($this->playerService->hasCommandingStaff());
        $this->assertEquals(11725, $this->planetService->energyProduction()->get());
        $this->assertEquals(11725, $this->planetService->getObjectProduction('solar_plant', 30)->energy->get());

        foreach (Officer::cases() as $officer) {
            $user->{$officer->expiryColumn()} = null;
        }
    }

    /**
     * Fusion shut-off (kept as before): with no deuterium in storage, the reactor produces no energy when its
     * burn exceeds the planet's net deuterium production (burn included).
     * Speed 8: fusion 5 burns trunc(10 * 5 * 1.1^5 * 8) = 644; synthesizer 7 at Tavg 47 makes
     * trunc(10 * 7 * 1.1^7 * 1.172 * 8) = 1278; net 634 < 644 -> no fusion energy. With deuterium in storage
     * the reactor runs: floor(30 * 5 * 1.05^5) = 191.
     */
    public function testFusionShutOffWithoutDeuterium(): void
    {
        $this->setLiveVectorBaseline(8);
        $attributes = [
            'planet' => 8,
            'deuterium_synthesizer' => 7,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 5,
            'fusion_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ];

        $this->createAndSetPlanetModel($attributes + ['deuterium' => 0]);
        $this->assertEquals(0, $this->planetService->energyProduction()->get());

        $this->createAndSetPlanetModel($attributes + ['deuterium' => 1000]);
        $this->assertEquals(191, $this->planetService->energyProduction()->get());
    }

    /**
     * Speed and research baseline for the live vectors.
     */
    private function setLiveVectorBaseline(int $speed = 1): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', $speed);
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
            'energy_technology' => 0,
        ]);
    }
}
