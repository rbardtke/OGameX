<?php

namespace Tests\Unit;

use Exception;
use OGame\Models\Planet\Coordinate;
use OGame\Services\FleetMissionService;
use Tests\UnitTestCase;

class FleetDistanceWrapAroundTest extends UnitTestCase
{
    /**
     * Settings changed by these tests, with their values before the test.
     *
     * @var array<string, string>
     */
    private array $originalSettings = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['donut_galaxy' => '1', 'donut_system' => '1', 'number_of_systems' => '499', 'number_of_galaxies' => '9', 'ignore_empty_systems_on' => '0', 'ignore_inactive_systems_on' => '0'] as $key => $default) {
            $this->originalSettings[$key] = $this->settingsService->get($key, $default);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->originalSettings as $key => $value) {
            $this->settingsService->set($key, $value);
        }

        parent::tearDown();
    }

    /**
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return int
     * @throws Exception
     */
    private function distanceFromHome(int $galaxy, int $system, int $position): int
    {
        $this->createAndSetPlanetModel(['galaxy' => 1, 'system' => 1, 'planet' => 1]);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->playerService]);

        return $fleetMissionService->calculateFleetMissionDistance($this->planetService, new Coordinate($galaxy, $system, $position));
    }

    /**
     * Galaxies 1 to 9 of 9 are 1 galaxy apart with wrap-around (20,000), 8 without (160,000).
     *
     * @throws Exception
     */
    public function testGalaxyWrapAround(): void
    {
        $this->settingsService->set('number_of_galaxies', 9);
        $this->settingsService->set('donut_galaxy', 1);
        $this->assertEquals(20000, $this->distanceFromHome(9, 1, 1));

        $this->settingsService->set('donut_galaxy', 0);
        $this->assertEquals(160000, $this->distanceFromHome(9, 1, 1));
    }

    /**
     * Systems 1 to 499 are 1 system apart with wrap-around (2,700 + 95), 498 without
     * (2,700 + 498 × 95). With 300 systems, 1 to 299 wraps to 2 systems.
     *
     * @throws Exception
     */
    public function testSystemWrapAroundAndSystemCount(): void
    {
        $this->settingsService->set('ignore_empty_systems_on', 0);
        $this->settingsService->set('ignore_inactive_systems_on', 0);

        $this->settingsService->set('donut_system', 1);
        $this->assertEquals(2795, $this->distanceFromHome(1, 499, 1));

        $this->settingsService->set('donut_system', 0);
        $this->assertEquals(50010, $this->distanceFromHome(1, 499, 1));

        $this->settingsService->set('donut_system', 1);
        $this->settingsService->set('number_of_systems', 300);
        $this->assertEquals(2890, $this->distanceFromHome(1, 299, 1));
    }
}
