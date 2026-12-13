<?php

namespace Tests\Unit;

use OGame\Models\Planet\Coordinate;
use OGame\Services\CoordinateDistanceCalculator;
use OGame\Services\SettingsService;
use Tests\TestCase;

/**
 * Interplanetary missile range distance and flight time (live OGame, confidence: sim).
 */
class MissileFlightTest extends TestCase
{
    private SettingsService $settingsService;
    private CoordinateDistanceCalculator $calculator;

    /** @var array<string, string> */
    private array $previous = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settingsService = app(SettingsService::class);
        foreach (['fleet_speed_war', 'ignore_empty_systems_on', 'ignore_inactive_systems_on'] as $key) {
            $this->previous[$key] = $this->settingsService->get($key, $key === 'fleet_speed_war' ? 1 : 0);
        }
        $this->settingsService->set('ignore_empty_systems_on', 0);
        $this->settingsService->set('ignore_inactive_systems_on', 0);
        $this->calculator = new CoordinateDistanceCalculator($this->settingsService);
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $key => $value) {
            $this->settingsService->set($key, $value);
        }
        parent::tearDown();
    }

    public function testSystemDistanceWrapsAroundTheGalaxy(): void
    {
        $this->assertEquals(3, $this->calculator->getMissileSystemDistance(new Coordinate(1, 498, 4), new Coordinate(1, 2, 7)));
        $this->assertEquals(5, $this->calculator->getMissileSystemDistance(new Coordinate(1, 100, 4), new Coordinate(1, 105, 7)));
        $this->assertEquals(0, $this->calculator->getMissileSystemDistance(new Coordinate(1, 100, 4), new Coordinate(1, 100, 7)));
        $this->assertEquals(PHP_INT_MAX, $this->calculator->getMissileSystemDistance(new Coordinate(1, 100, 4), new Coordinate(2, 100, 7)));
    }

    public function testFlightTimeAtWarSpeedOne(): void
    {
        $this->settingsService->set('fleet_speed_war', 1);
        // (30 + 60 · 3) / 1 = 210 s across the wrap.
        $this->assertEquals(210, $this->calculator->getMissileFlightDuration(new Coordinate(1, 498, 4), new Coordinate(1, 2, 7)));
        // Same system: 30 s.
        $this->assertEquals(30, $this->calculator->getMissileFlightDuration(new Coordinate(1, 100, 4), new Coordinate(1, 100, 7)));
    }

    public function testFlightTimeIsRoundedAndDividedByWarSpeed(): void
    {
        $this->settingsService->set('fleet_speed_war', 4);
        // (30 + 60 · 1) / 4 = 22.5, rounded to 23.
        $this->assertEquals(23, $this->calculator->getMissileFlightDuration(new Coordinate(1, 100, 4), new Coordinate(1, 101, 7)));
        // (30 + 60 · 3) / 4 = 52.5, rounded to 53.
        $this->assertEquals(53, $this->calculator->getMissileFlightDuration(new Coordinate(1, 498, 4), new Coordinate(1, 2, 7)));
    }
}
