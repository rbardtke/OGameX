<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Models\FleetMission;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Missile launches use the war fleet speed and the game clock (live OGame, confidence: sim).
 */
class MissileFlightTimeTest extends IsolatedAccountTestCase
{
    public function testMissileFlightTimeUsesWarFleetSpeed(): void
    {
        $settingsService = resolve(SettingsService::class);
        $previous = [
            'fleet_speed_war' => $settingsService->get('fleet_speed_war', 1),
            'ignore_empty_systems_on' => $settingsService->get('ignore_empty_systems_on', 0),
            'ignore_inactive_systems_on' => $settingsService->get('ignore_inactive_systems_on', 0),
        ];
        $settingsService->set('fleet_speed_war', 4);
        $settingsService->set('ignore_empty_systems_on', 0);
        $settingsService->set('ignore_inactive_systems_on', 0);

        try {
            $this->playerSetResearchLevel('impulse_drive', 5);
            $this->planetAddUnit('interplanetary_missile', 1);

            $target = $this->createForeignPlanet();
            $coordinates = $target->getPlanetCoordinates();
            $systems = abs($coordinates->system - $this->planetService->getPlanetCoordinates()->system);

            $response = $this->post(route('galaxy.missile-attack'), [
                'galaxy' => $coordinates->galaxy,
                'system' => $coordinates->system,
                'position' => $coordinates->position,
                'type' => 1,
                'missile_count' => 1,
                'target_priority' => 0,
            ]);
            $response->assertStatus(200);
            $response->assertJson(['success' => true]);

            $mission = FleetMission::where('id', (int)$response->json('mission_id'))->first();
            $this->assertInstanceOf(FleetMission::class, $mission);
            $this->assertEquals((int)Date::now()->timestamp, $mission->time_departure);
            // round((30 + 60 · systems) / 4): 8, 23, 38, 53, ... seconds.
            $this->assertEquals((int)round((30 + 60 * $systems) / 4), $mission->time_arrival - $mission->time_departure);
        } finally {
            foreach ($previous as $key => $value) {
                $settingsService->set($key, $value);
            }
        }
    }
}
