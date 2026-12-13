<?php

namespace Tests\Unit;

use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Services\ObjectService;
use OGame\Services\WreckFieldService;
use Tests\UnitTestCase;

class WreckFieldEligibilityTest extends UnitTestCase
{
    /**
     * Probes, satellites, crawlers and all defences never enter a wreck field.
     */
    public function testWreckFieldUnits(): void
    {
        foreach (['espionage_probe', 'solar_satellite', 'crawler', 'rocket_launcher', 'plasma_turret', 'small_shield_dome'] as $machineName) {
            $this->assertFalse(WreckFieldService::isWreckFieldUnit(ObjectService::getUnitObjectByMachineName($machineName)), $machineName);
        }
        foreach (['small_cargo', 'cruiser', 'recycler', 'pathfinder', 'reaper', 'deathstar'] as $machineName) {
            $this->assertTrue(WreckFieldService::isWreckFieldUnit(ObjectService::getUnitObjectByMachineName($machineName)), $machineName);
        }
    }

    /**
     * The threshold value counts only wreck field ships: 10 cruisers (29,000 each) count,
     * 100 rocket launchers, 50 crawlers, 20 probes and 10 satellites do not.
     */
    public function testWreckFieldValue(): void
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), 10);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('rocket_launcher'), 100);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('crawler'), 50);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 20);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('solar_satellite'), 10);

        $this->assertEquals(290000, WreckFieldService::wreckFieldValue($units));
    }

    /**
     * Crawlers no longer enter the wreck field.
     */
    public function testCrawlersExcludedFromWreckFieldContents(): void
    {
        $this->createAndSetPlanetModel([]);
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('crawler'), 1000);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), 100);

        $service = new WreckFieldService($this->playerService, $this->settingsService);
        $ships = $service->calculateShipsForWreckField($units, 1);

        $this->assertEquals(['cruiser'], array_column($ships, 'machine_name'));
    }
}
