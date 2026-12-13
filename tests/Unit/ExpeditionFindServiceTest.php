<?php

namespace Tests\Unit;

use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Services\ExpeditionFindService;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

class ExpeditionFindServiceTest extends UnitTestCase
{
    /**
     * Expedition points per ship are structural integrity × 5 / 1000.
     */
    public function testShipExpeditionPoints(): void
    {
        $expected = [
            'small_cargo' => 20,
            'large_cargo' => 60,
            'light_fighter' => 20,
            'heavy_fighter' => 50,
            'cruiser' => 135,
            'battle_ship' => 300,
            'battlecruiser' => 350,
            'bomber' => 375,
            'destroyer' => 550,
            'deathstar' => 45000,
            'reaper' => 700,
            'pathfinder' => 115,
            'espionage_probe' => 5,
            'recycler' => 80,
            'colony_ship' => 150,
        ];

        foreach ($expected as $machineName => $points) {
            $this->assertEquals(
                $points,
                ExpeditionFindService::shipExpeditionPoints(ObjectService::getUnitObjectByMachineName($machineName)),
                'Expedition points of '.$machineName
            );
        }
    }

    /**
     * Defences are not ships and have no expedition points.
     */
    public function testDefenceHasNoExpeditionPoints(): void
    {
        $this->assertEquals(0, ExpeditionFindService::shipExpeditionPoints(ObjectService::getUnitObjectByMachineName('rocket_launcher')));
    }

    public function testFleetExpeditionPoints(): void
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 1000);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('pathfinder'), 3);
        $units->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 7);

        // 1000 × 60 + 3 × 115 + 7 × 5
        $this->assertEquals(60380, ExpeditionFindService::fleetExpeditionPoints($units));
    }

    /**
     * The expedition point cap by top score, at both sides of every tier bound.
     */
    public function testExpeditionPointsCap(): void
    {
        $cases = [
            0 => 200,
            9_999 => 200,
            10_000 => 2_500,
            99_999 => 2_500,
            100_000 => 6_000,
            999_999 => 6_000,
            1_000_000 => 9_000,
            4_999_999 => 9_000,
            5_000_000 => 12_000,
            24_999_999 => 12_000,
            25_000_000 => 15_000,
            49_999_999 => 15_000,
            50_000_000 => 18_000,
            74_999_999 => 18_000,
            75_000_000 => 21_000,
            99_999_999 => 21_000,
            100_000_000 => 25_000,
            2_000_000_000 => 25_000,
        ];

        foreach ($cases as $topScore => $cap) {
            $this->assertEquals($cap, ExpeditionFindService::expeditionPointsCap($topScore), 'Cap at top score '.$topScore);
        }
    }

    /**
     * The largest find at the cap (f = 200) equals the former per-tier maxima of OGameX
     * (40,000 metal below 10k points … 5,000,000 above 100M).
     */
    public function testLargestFindAtCapMatchesTierMaxima(): void
    {
        $tierMaxima = [1 => 40_000, 50_000 => 500_000, 500_000 => 1_200_000, 2_000_000 => 1_800_000, 10_000_000 => 2_400_000,
            30_000_000 => 3_000_000, 60_000_000 => 3_600_000, 80_000_000 => 4_200_000, 150_000_000 => 5_000_000];

        foreach ($tierMaxima as $topScore => $max) {
            $cap = ExpeditionFindService::expeditionPointsCap($topScore);
            $this->assertEquals($max, ExpeditionFindService::resourceFindMetalValue(200, 1_000_000, $cap, 1.0));
        }
    }

    /**
     * Resource find: f × min(points, cap) × factor, floored once.
     */
    public function testResourceFindMetalValue(): void
    {
        // Below the cap: the fleet's own points count. 4 large cargos = 240 points.
        $this->assertEquals(2_400, ExpeditionFindService::resourceFindMetalValue(10, 240, 25_000, 1.0));
        $this->assertEquals(12_000, ExpeditionFindService::resourceFindMetalValue(50, 240, 25_000, 1.0));

        // Above the cap: the cap counts.
        $this->assertEquals(250_000, ExpeditionFindService::resourceFindMetalValue(10, 60_000, 25_000, 1.0));
        $this->assertEquals(5_000_000, ExpeditionFindService::resourceFindMetalValue(200, 60_000, 25_000, 1.0));

        // Factors multiply before the single floor: Discoverer at speed 8 with a Pathfinder.
        $this->assertEquals(60_000_000, ExpeditionFindService::resourceFindMetalValue(100, 60_000, 25_000, 1.5 * 8 * 2));
        $this->assertEquals(3_666, ExpeditionFindService::resourceFindMetalValue(11, 1_000, 200, 1.6666));
    }

    /**
     * Every roll is a whole f inside the range of its find size.
     */
    public function testRollFindSizeStaysInRange(): void
    {
        for ($i = 0; $i < 2000; $i++) {
            $roll = ExpeditionFindService::rollFindSize();
            $this->assertArrayHasKey($roll['variant'], ExpeditionFindService::FIND_SIZES);
            $size = ExpeditionFindService::FIND_SIZES[$roll['variant']];
            $this->assertGreaterThanOrEqual($size['f_min'], $roll['f']);
            $this->assertLessThanOrEqual($size['f_max'], $roll['f']);
        }
    }

    /**
     * Find size odds are 89 / 10 / 1 % with f ranges 10–50 / 50–100 / 100–200.
     */
    public function testFindSizeTable(): void
    {
        $this->assertEquals([
            'normal' => ['weight' => 89, 'f_min' => 10, 'f_max' => 50],
            'rare' => ['weight' => 10, 'f_min' => 50, 'f_max' => 100],
            'exceptional' => ['weight' => 1, 'f_min' => 100, 'f_max' => 200],
        ], ExpeditionFindService::FIND_SIZES);
    }
}
