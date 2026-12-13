<?php

namespace Tests\Unit;

use Exception;
use OGame\Enums\CharacterClass;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Planet\Coordinate;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

/**
 * General fuel cut per ship and consumption rounding per ship type (live OGame, confidence: sim;
 * the 50% default is the serverData value warriorBonusFuelConsumption).
 */
class GeneralFuelTest extends UnitTestCase
{
    /** @var array<string, string> */
    private array $previous = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAndSetPlanetModel([]);
        $this->createAndSetUserTechModel([]);
        foreach (['fleet_speed' => 1, 'general_fuel_consumption_reduction' => '0.5'] as $key => $default) {
            $this->previous[$key] = $this->settingsService->get($key, $default);
        }
        $this->settingsService->set('fleet_speed', 1);
        $this->settingsService->set('general_fuel_consumption_reduction', '0.5');
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $key => $value) {
            $this->settingsService->set($key, $value);
        }
        parent::tearDown();
    }

    private function setClass(CharacterClass|null $class): void
    {
        $this->playerService->getUser()->character_class = $class?->value;
    }

    private function fuel(string $machineName): int
    {
        return ObjectService::getUnitObjectByMachineName($machineName)->properties->fuel->calculate($this->playerService)->totalValue;
    }

    /**
     * Consumption from 1:1:1 to 1:1:5 (distance 1,020) at 100% speed.
     *
     * @param array<string, int> $ships
     * @throws Exception
     */
    private function consumption(array $ships, int $holdingHours = 0): int
    {
        $units = new UnitCollection();
        foreach ($ships as $machineName => $amount) {
            $units->addUnit(ObjectService::getUnitObjectByMachineName($machineName), $amount);
        }
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->playerService]);

        return (int)$fleetMissionService->calculateConsumption($this->planetService, $units, new Coordinate(1, 1, 5), $holdingHours, 10);
    }

    public function testGeneralFuelIsCutPerShipAndFloored(): void
    {
        $this->setClass(CharacterClass::GENERAL);

        // Heavy Fighter 75 → floor(37.5) = 37; Light Fighter 20 → 10.
        $this->assertEquals(37, $this->fuel('heavy_fighter'));
        $this->assertEquals(10, $this->fuel('light_fighter'));
        // Minimum 1 per ship.
        $this->assertEquals(1, $this->fuel('solar_satellite'));
        // Espionage Probe and Deathstar are exempt.
        $this->assertEquals(1, $this->fuel('espionage_probe'));
        $this->assertEquals(1, $this->fuel('deathstar'));
    }

    public function testOtherClassesKeepFullFuel(): void
    {
        $this->setClass(CharacterClass::COLLECTOR);
        $this->assertEquals(75, $this->fuel('heavy_fighter'));
    }

    public function testGeneralFuelCutFollowsUniverseSetting(): void
    {
        $this->setClass(CharacterClass::GENERAL);
        $this->settingsService->set('general_fuel_consumption_reduction', '0.25');

        // 75 · 75 / 100 = 56.25 → 56.
        $this->assertEquals(56, $this->fuel('heavy_fighter'));
    }

    /**
     * @throws Exception
     */
    public function testGeneralConsumptionUsesTheCutFuelPerShip(): void
    {
        $this->setClass(CharacterClass::GENERAL);

        // 1,000 Heavy Fighters at 37 fuel each (General speed 20,000): 4,314. Halving the fleet total
        // (8,745 · 0.5) would give 4,372.
        $this->assertEquals(4314, $this->consumption(['heavy_fighter' => 1000]));

        // Holding costs use the cut fuel too: 431 + floor(37 · 100 · 2 / 10) = 1,171.
        $this->assertEquals(1171, $this->consumption(['heavy_fighter' => 100], 2));
    }

    /**
     * @throws Exception
     */
    public function testConsumptionIsRoundedPerShipType(): void
    {
        $this->setClass(null);

        // 1 Light Fighter uses 1.55 and 4 Small Cargos 4.66: rounded per type 2 + 5 = 7 (round of the sum is 6).
        $this->assertEquals(7, $this->consumption(['light_fighter' => 1, 'small_cargo' => 4]));
    }

    public function testShortProbeFlightCostsAtLeastOneDeuterium(): void
    {
        $this->setClass(null);

        // One probe over 1,020 units rounds to 0 per ship type; the flight still costs 1.
        $this->assertEquals(1, $this->consumption(['espionage_probe' => 1]));
    }
}
