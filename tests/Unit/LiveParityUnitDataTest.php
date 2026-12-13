<?php

namespace Tests\Unit;

use Exception;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

/**
 * Unit data that follows the live OGame values (confidence: sim).
 */
class LiveParityUnitDataTest extends UnitTestCase
{
    /**
     * Returns the rapidfire table of a unit as [target machine name => amount], sorted by target.
     *
     * @param string $machineName
     * @return array<string, int>
     */
    private function rapidfireTable(string $machineName): array
    {
        $table = [];
        foreach (ObjectService::getUnitObjectByMachineName($machineName)->rapidfire as $rapidfire) {
            $table[$rapidfire->object_machine_name] = $rapidfire->amount;
        }
        ksort($table);

        return $table;
    }

    public function testIonCannonPrice(): void
    {
        $ionCannon = ObjectService::getUnitObjectByMachineName('ion_cannon');
        $this->assertEquals(5000, $ionCannon->price->resources->metal->get());
        $this->assertEquals(3000, $ionCannon->price->resources->crystal->get());
        $this->assertEquals(0, $ionCannon->price->resources->deuterium->get());
    }

    public function testAntiBallisticMissilePrice(): void
    {
        $abm = ObjectService::getUnitObjectByMachineName('anti_ballistic_missile');
        $this->assertEquals(8000, $abm->price->resources->metal->get());
        $this->assertEquals(0, $abm->price->resources->crystal->get());
        $this->assertEquals(2000, $abm->price->resources->deuterium->get());
    }

    public function testColonyShipFuel(): void
    {
        $this->assertEquals(1000, ObjectService::getUnitObjectByMachineName('colony_ship')->properties->fuel->rawValue);
    }

    public function testSolarSatelliteWeapon(): void
    {
        $this->assertEquals(1, ObjectService::getUnitObjectByMachineName('solar_satellite')->properties->attack->rawValue);
    }

    public function testReaperRapidfire(): void
    {
        $this->assertSame([
            'battle_ship' => 7,
            'bomber' => 4,
            'crawler' => 5,
            'destroyer' => 3,
            'espionage_probe' => 5,
            'solar_satellite' => 5,
        ], $this->rapidfireTable('reaper'));
    }

    public function testPathfinderRapidfire(): void
    {
        $this->assertSame([
            'crawler' => 5,
            'cruiser' => 3,
            'espionage_probe' => 5,
            'heavy_fighter' => 2,
            'light_fighter' => 3,
            'solar_satellite' => 5,
        ], $this->rapidfireTable('pathfinder'));
    }

    public function testBattleshipRapidfire(): void
    {
        $this->assertSame([
            'crawler' => 5,
            'espionage_probe' => 5,
            'pathfinder' => 5,
            'solar_satellite' => 5,
        ], $this->rapidfireTable('battle_ship'));
    }

    public function testIonCannonRapidfire(): void
    {
        $this->assertSame(['reaper' => 2], $this->rapidfireTable('ion_cannon'));
    }

    /**
     * Unit build time follows metal + crystal (the structural integrity), so the ABM's deuterium
     * price does not change it: 8,000 / (2,500 · (1 + 2) · 1 · 2^0) h = 3,840 s.
     *
     * @throws Exception
     */
    public function testBuildTimeStaysOnMetalAndCrystal(): void
    {
        $previousSpeed = $this->settingsService->economySpeed();
        $this->settingsService->set('economy_speed', 1);
        try {
            $this->createAndSetPlanetModel([
                'shipyard' => 2,
                'nano_factory' => 0,
            ]);

            $this->assertEquals(3840, $this->planetService->getUnitConstructionTime('anti_ballistic_missile'));
            $this->assertEquals(3840, $this->planetService->getUnitConstructionTime('ion_cannon'));
        } finally {
            $this->settingsService->set('economy_speed', $previousSpeed);
        }
    }
}
