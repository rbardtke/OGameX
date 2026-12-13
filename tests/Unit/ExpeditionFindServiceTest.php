<?php

namespace Tests\Unit;

use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Services\ExpeditionFindService;
use OGame\Services\ObjectService;
use PHPUnit\Framework\Attributes\DataProvider;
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
     * Ship find: f × min(points, cap) / 2 × factor, floored once.
     */
    public function testShipFindValue(): void
    {
        $this->assertEquals(125_000, ExpeditionFindService::shipFindValue(10, 60_000, 25_000, 1.0));
        $this->assertEquals(2_500_000, ExpeditionFindService::shipFindValue(200, 60_000, 25_000, 1.0));
        $this->assertEquals(1_200, ExpeditionFindService::shipFindValue(10, 240, 25_000, 1.0));
        // Discoverer at speed 2 with a Pathfinder: × 1.5 × 2 × 2.
        $this->assertEquals(750_000, ExpeditionFindService::shipFindValue(10, 60_000, 25_000, 6.0));
    }

    /**
     * Ships are priced in metal + crystal for ship finds.
     */
    public function testShipFindPrice(): void
    {
        $this->assertEquals(4_000, ExpeditionFindService::shipFindPrice(ObjectService::getUnitObjectByMachineName('small_cargo')));
        $this->assertEquals(1_000, ExpeditionFindService::shipFindPrice(ObjectService::getUnitObjectByMachineName('espionage_probe')));
        // Battleship 45,000 metal + 15,000 crystal (+ 0 deuterium).
        $this->assertEquals(60_000, ExpeditionFindService::shipFindPrice(ObjectService::getUnitObjectByMachineName('battle_ship')));
        // Cruiser 20,000 metal + 7,000 crystal; its 2,000 deuterium is not counted.
        $this->assertEquals(27_000, ExpeditionFindService::shipFindPrice(ObjectService::getUnitObjectByMachineName('cruiser')));
    }

    /**
     * @return array<string, array{0: array<string, int>, 1: array<int, string>}>
     */
    public static function ladderProvider(): array
    {
        $ladder = ExpeditionFindService::SHIP_FIND_LADDER;

        return [
            'small cargo only' => [['small_cargo' => 10], ['espionage_probe', 'small_cargo', 'light_fighter']],
            'light fighter' => [['light_fighter' => 1], ['espionage_probe', 'small_cargo', 'light_fighter', 'large_cargo']],
            'large cargo and probe' => [['large_cargo' => 5, 'espionage_probe' => 1], array_slice($ladder, 0, 5)],
            'cruiser unlocks pathfinder' => [['cruiser' => 1], array_slice($ladder, 0, 7)],
            'heavy fighter does not reach pathfinder' => [['heavy_fighter' => 1], array_slice($ladder, 0, 6)],
            'pathfinder' => [['pathfinder' => 1], array_slice($ladder, 0, 8)],
            'bomber' => [['bomber' => 1], array_slice($ladder, 0, 11)],
            'destroyer unlocks reaper' => [['destroyer' => 1], $ladder],
            'reaper' => [['reaper' => 1], $ladder],
            'deathstar is the top step' => [['deathstar' => 1], $ladder],
            'deathstar with small cargo' => [['deathstar' => 1, 'small_cargo' => 100], $ladder],
            'recycler only falls back' => [['recycler' => 3], ['espionage_probe', 'small_cargo', 'light_fighter', 'large_cargo']],
            'recycler and small cargo' => [['recycler' => 3, 'small_cargo' => 1], ['espionage_probe', 'small_cargo', 'light_fighter']],
        ];
    }

    /**
     * The findable ships end one step after the fleet's highest step on the ship list.
     *
     * @param array<string, int> $fleet
     * @param array<int, string> $expected
     */
    #[DataProvider('ladderProvider')]
    public function testFindableShips(array $fleet, array $expected): void
    {
        $units = new UnitCollection();
        foreach ($fleet as $machineName => $amount) {
            $units->addUnit(ObjectService::getUnitObjectByMachineName($machineName), $amount);
        }

        $this->assertEquals($expected, ExpeditionFindService::findableShips($units));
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
