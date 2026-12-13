<?php

namespace Tests\Unit;

use Exception;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Planet\Coordinate;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

/**
 * Fuel and drive follow the active drive (live OGame, confidence: sim).
 */
class DriveFuelTest extends UnitTestCase
{
    private string $previousFleetSpeed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAndSetPlanetModel([]);
        $this->previousFleetSpeed = $this->settingsService->get('fleet_speed', 1);
        $this->settingsService->set('fleet_speed', 1);
    }

    protected function tearDown(): void
    {
        $this->settingsService->set('fleet_speed', $this->previousFleetSpeed);
        parent::tearDown();
    }

    private function fuel(string $machineName): int
    {
        return ObjectService::getUnitObjectByMachineName($machineName)->properties->fuel->calculate($this->playerService)->totalValue;
    }

    private function speed(string $machineName): int
    {
        return ObjectService::getUnitObjectByMachineName($machineName)->properties->speed->calculate($this->playerService)->totalValue;
    }

    /**
     * Consumption of a fleet flying from 1:1:1 to 1:1:5 (distance 1,020) at 100% speed.
     *
     * @throws Exception
     */
    private function consumption(string $machineName, int $amount): int
    {
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName($machineName), $amount);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->playerService]);

        return (int)$fleetMissionService->calculateConsumption($this->planetService, $units, new Coordinate(1, 1, 5), 0, 10);
    }

    public function testSmallCargoFuelDoublesOnImpulse(): void
    {
        $this->createAndSetUserTechModel(['impulse_drive' => 4]);
        $this->assertEquals(10, $this->fuel('small_cargo'));
        $this->assertEquals(117, $this->consumption('small_cargo', 100));

        $this->createAndSetUserTechModel(['impulse_drive' => 5]);
        $this->assertEquals(20, $this->fuel('small_cargo'));
        $this->assertEquals(233, $this->consumption('small_cargo', 100));
    }

    public function testRecyclerFuelFollowsDrive(): void
    {
        $this->createAndSetUserTechModel(['impulse_drive' => 16, 'hyperspace_drive' => 14]);
        $this->assertEquals(300, $this->fuel('recycler'));

        $this->createAndSetUserTechModel(['impulse_drive' => 17, 'hyperspace_drive' => 14]);
        $this->assertEquals(600, $this->fuel('recycler'));
        $this->assertEquals(700, $this->consumption('recycler', 10));

        $this->createAndSetUserTechModel(['impulse_drive' => 17, 'hyperspace_drive' => 15]);
        $this->assertEquals(900, $this->fuel('recycler'));
        $this->assertEquals(1049, $this->consumption('recycler', 10));

        // Hyperspace 15 without Impulse 17 also switches to hyperspace.
        $this->createAndSetUserTechModel(['impulse_drive' => 0, 'hyperspace_drive' => 15]);
        $this->assertEquals(900, $this->fuel('recycler'));
    }

    public function testPathfinderAlwaysUsesHyperspaceDrive(): void
    {
        // Combustion and impulse levels do not change the Pathfinder's speed.
        $this->createAndSetUserTechModel(['combustion_drive' => 6, 'impulse_drive' => 5, 'hyperspace_drive' => 0]);
        $this->assertEquals(12000, $this->speed('pathfinder'));

        // Hyperspace Drive 2: 12,000 + 2 · 30% = 19,200.
        $this->createAndSetUserTechModel(['combustion_drive' => 6, 'impulse_drive' => 5, 'hyperspace_drive' => 2]);
        $this->assertEquals(19200, $this->speed('pathfinder'));

        // Hyperspace Drive 3: 12,000 + 3 · 30% = 22,800.
        $this->createAndSetUserTechModel(['combustion_drive' => 6, 'impulse_drive' => 5, 'hyperspace_drive' => 3]);
        $this->assertEquals(22800, $this->speed('pathfinder'));
        $this->assertEquals(300, $this->fuel('pathfinder'));
    }
}
