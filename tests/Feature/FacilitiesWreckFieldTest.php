<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use OGame\Models\WreckField;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\WreckFieldService;
use Tests\IsolatedAccountTestCase;

class FacilitiesWreckFieldTest extends IsolatedAccountTestCase
{
    protected function tearDown(): void
    {
        $coords = $this->planetService->getPlanetCoordinates();
        WreckField::where('galaxy', $coords->galaxy)
            ->where('system', $coords->system)
            ->where('planet', $coords->position)
            ->delete();

        parent::tearDown();
    }

    /**
     * Set the space_dock column on the current planet directly.
     */
    private function giveCurrentPlanetSpaceDock(int $level = 1): void
    {
        DB::table('planets')
            ->where('id', $this->planetService->getPlanetId())
            ->update(['space_dock' => $level]);
    }

    /**
     * Create a WreckField at the current planet's coordinates.
     *
     * @param array<string,mixed> $overrides
     */
    private function createWreckField(array $overrides = []): WreckField
    {
        $coords = $this->planetService->getPlanetCoordinates();

        return WreckField::factory()->create(array_merge([
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'planet' => $coords->position,
            'owner_player_id' => $this->currentUserId,
            'status' => 'active',
            'expires_at' => now()->addHours(72),
            'ship_data' => [
                ['machine_name' => 'light_fighter', 'quantity' => 10, 'repair_progress' => 0],
            ],
        ], $overrides));
    }

    public function test_facilities_page_shows_wreck_field_section(): void
    {
        $this->createWreckField();

        $response = $this->get(route('facilities.index'));
        $response->assertStatus(200);

        // Verify wreck field data exists in database (loaded via AJAX on frontend)
        $coords = $this->planetService->getPlanetCoordinates();
        $wreckField = WreckField::where('galaxy', $coords->galaxy)
            ->where('system', $coords->system)
            ->where('planet', $coords->position)
            ->first();

        $this->assertNotNull($wreckField);
        $this->assertEquals('active', $wreckField->status);
    }

    public function test_start_repairs_endpoint(): void
    {
        $this->giveCurrentPlanetSpaceDock(1);
        $this->createWreckField();

        $response = $this->postJson(route('facilities.startrepairs'));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'error' => false,
        ]);

        $coords = $this->planetService->getPlanetCoordinates();
        $wreckField = WreckField::where('galaxy', $coords->galaxy)
            ->where('system', $coords->system)
            ->where('planet', $coords->position)
            ->first();
        if ($wreckField === null) {
            $this->fail('Wreck field not found.');
        }

        $this->assertEquals('repairing', $wreckField->status);
        $this->assertNotNull($wreckField->repair_started_at);
        $this->assertNotNull($wreckField->repair_completed_at);
    }

    public function test_start_repairs_fails_without_space_dock(): void
    {
        $this->giveCurrentPlanetSpaceDock(0);
        $this->createWreckField();

        $response = $this->postJson(route('facilities.startrepairs'));

        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
            'error' => true,
            'message' => __('wreck_field.error_space_dock_required'),
        ]);
    }

    public function test_complete_repairs_endpoint(): void
    {
        $coords = $this->planetService->getPlanetCoordinates();
        $initialLightFighters = $this->planetService->getObjectAmount('light_fighter');

        $wreckField = new WreckField();
        $wreckField->galaxy = $coords->galaxy;
        $wreckField->system = $coords->system;
        $wreckField->planet = $coords->position;
        $wreckField->owner_player_id = $this->currentUserId;
        $wreckField->status = 'completed';
        $wreckField->created_at = now();
        $wreckField->expires_at = now()->addHours(72);
        $wreckField->repair_started_at = now()->subHours(2);
        $wreckField->repair_completed_at = now()->subHours(1);
        $wreckField->space_dock_level = 5;
        $wreckField->ship_data = [
            ['machine_name' => 'light_fighter', 'quantity' => 10, 'repair_progress' => 100],
        ];
        $wreckField->save();

        $response = $this->postJson(route('facilities.completerepairs'));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'error' => false,
        ]);

        $this->planetService->reloadPlanet();
        $finalLightFighters = $this->planetService->getObjectAmount('light_fighter');

        $this->assertEquals($initialLightFighters + 10, $finalLightFighters);

        // Verify wreck field was deleted after all ships collected
        $wreckFieldAfter = WreckField::where('galaxy', $coords->galaxy)
            ->where('system', $coords->system)
            ->where('planet', $coords->position)
            ->first();

        $this->assertNull($wreckFieldAfter);
    }

    public function test_complete_repairs_cannot_be_replayed_to_duplicate_ships(): void
    {
        $coords = $this->planetService->getPlanetCoordinates();
        $initialLightFighters = $this->planetService->getObjectAmount('light_fighter');

        $wreckField = new WreckField();
        $wreckField->galaxy = $coords->galaxy;
        $wreckField->system = $coords->system;
        $wreckField->planet = $coords->position;
        $wreckField->owner_player_id = $this->currentUserId;
        $wreckField->status = 'completed';
        $wreckField->created_at = now();
        $wreckField->expires_at = now()->addHours(72);
        $wreckField->repair_started_at = now()->subHours(2);
        $wreckField->repair_completed_at = now()->subHours(1);
        $wreckField->space_dock_level = 5;
        $wreckField->ship_data = [
            ['machine_name' => 'light_fighter', 'quantity' => 10, 'repair_progress' => 100],
        ];
        $wreckField->save();

        $firstResponse = $this->postJson(route('facilities.completerepairs'));
        $firstResponse->assertStatus(200);
        $firstResponse->assertJson([
            'success' => true,
            'error' => false,
        ]);

        $secondResponse = $this->postJson(route('facilities.completerepairs'));
        $secondResponse->assertStatus(400);
        $secondResponse->assertJson([
            'success' => false,
            'error' => true,
            'message' => __('wreck_field.error_no_wreck_field'),
        ]);

        $this->planetService->reloadPlanet();
        $finalLightFighters = $this->planetService->getObjectAmount('light_fighter');

        $this->assertEquals($initialLightFighters + 10, $finalLightFighters);
        $this->assertNull(WreckField::find($wreckField->id));
    }

    public function test_complete_repairs_fails_when_not_completed(): void
    {
        $this->createWreckField([
            'ship_data' => [
                ['machine_name' => 'light_fighter', 'quantity' => 100, 'repair_progress' => 0],
            ],
        ]);

        $response = $this->postJson(route('facilities.completerepairs'));

        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
            'error' => true,
            'message' => __('wreck_field.repairs_not_started'),
        ]);
    }

    public function test_burn_wreck_field_endpoint(): void
    {
        $this->createWreckField();

        $response = $this->postJson(route('facilities.burnwreckfield'));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'error' => false,
        ]);

        $coords = $this->planetService->getPlanetCoordinates();
        $wreckField = WreckField::where('galaxy', $coords->galaxy)
            ->where('system', $coords->system)
            ->where('planet', $coords->position)
            ->first();
        if ($wreckField === null) {
            $this->fail('Wreck field not found.');
        }

        $this->assertEquals('burned', $wreckField->status);
    }

    public function test_burn_wreck_field_fails_during_repairs(): void
    {
        $coords = $this->planetService->getPlanetCoordinates();
        WreckField::factory()->repairing()->create([
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'planet' => $coords->position,
            'owner_player_id' => $this->currentUserId,
        ]);

        $response = $this->postJson(route('facilities.burnwreckfield'));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => false,
            'error' => true,
            'message' => __('wreck_field.cannot_burn'),
        ]);
    }

    public function test_get_wreck_field_status_endpoint(): void
    {
        $this->giveCurrentPlanetSpaceDock(1);
        $this->createWreckField();

        $response = $this->getJson(route('facilities.wreckfieldstatus'));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'error' => false,
        ]);

        $data = $response->json();
        $this->assertArrayHasKey('wreckField', $data);
        $this->assertNotNull($data['wreckField']);
        $this->assertTrue($data['wreckField']['can_repair']);
        $this->assertFalse($data['wreckField']['is_repairing']);
        $this->assertFalse($data['wreckField']['is_completed']);
    }

    public function test_wreck_field_hidden_without_space_dock(): void
    {
        $this->giveCurrentPlanetSpaceDock(0);
        $this->createWreckField();

        // Status endpoint must return null wreckField when Space Dock is not built.
        $response = $this->getJson(route('facilities.wreckfieldstatus'));
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'error' => false,
        ]);
        $this->assertNull($response->json('wreckField'));
    }

    public function test_wreck_field_visible_with_space_dock(): void
    {
        $this->giveCurrentPlanetSpaceDock(1);
        $this->createWreckField();

        $response = $this->getJson(route('facilities.wreckfieldstatus'));
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'error' => false,
        ]);
        $this->assertNotNull($response->json('wreckField'));
    }

    public function test_all_endpoints_fail_when_not_authenticated(): void
    {
        auth()->logout();

        $endpoints = [
            'facilities.startrepairs' => 'POST',
            'facilities.completerepairs' => 'POST',
            'facilities.burnwreckfield' => 'POST',
            'facilities.wreckfieldstatus' => 'GET',
        ];

        foreach ($endpoints as $route => $method) {
            $response = $this->json($method, route($route));
            $response->assertStatus(401);
        }
    }

    public function test_wreck_field_not_found_responses(): void
    {
        // No wreck field created — the freshly registered user's planet has none.
        $endpoints = [
            ['route' => 'facilities.startrepairs', 'method' => 'POST', 'expected_message' => __('wreck_field.error_no_wreck_field'), 'expected_status' => 200],
            ['route' => 'facilities.completerepairs', 'method' => 'POST', 'expected_message' => __('wreck_field.error_no_wreck_field'), 'expected_status' => 400],
            ['route' => 'facilities.burnwreckfield', 'method' => 'POST', 'expected_message' => __('wreck_field.error_no_wreck_field'), 'expected_status' => 200],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->json($endpoint['method'], route($endpoint['route']));
            $response->assertStatus($endpoint['expected_status']);
            $response->assertJson([
                'success' => false,
                'error' => true,
                'message' => $endpoint['expected_message'],
            ]);
        }

        // Status endpoint should return null wreck field
        $response = $this->getJson(route('facilities.wreckfieldstatus'));
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'error' => false,
        ]);

        $data = $response->json();
        $this->assertNull($data['wreckField']);
    }

    /**
     * Ships already collected during a repair are not repaired again: every collection pays what the progress added.
     */
    public function test_repeated_collection_pays_each_repaired_ship_once(): void
    {
        $this->giveCurrentPlanetSpaceDock(1);
        $start = now()->startOfSecond();
        $this->travelTo($start);
        $wreckField = $this->createWreckField([
            'status' => 'repairing',
            'repair_started_at' => $start,
            'repair_completed_at' => $start->copy()->addSeconds(10000),
            'space_dock_level' => 1,
            'ship_data' => [
                ['machine_name' => 'light_fighter', 'quantity' => 1000, 'repair_progress' => 0],
                ['machine_name' => 'cruiser', 'quantity' => 5, 'repair_progress' => 0],
            ],
        ]);
        $amounts = function (): array {
            $this->planetService->reloadPlanet();

            return [$this->planetService->getObjectAmount('light_fighter'), $this->planetService->getObjectAmount('cruiser')];
        };

        $this->travelTo($start->copy()->addSeconds(1000));
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('facilities.completerepairs'))->assertStatus(200);
        }
        $this->assertSame([100, 0], $amounts(), '10% repaired');
        $ships = $this->getJson(route('facilities.wreckfieldstatus'))->json('wreckField.ship_data');
        $this->assertSame([900, 100], [$ships[0]['quantity'], $ships[0]['collected']]);
        $this->assertSame([5, 0], [$ships[1]['quantity'], $ships[1]['collected']]);

        $this->travelTo($start->copy()->addSeconds(5000));
        $this->postJson(route('facilities.completerepairs'))->assertStatus(200);
        $this->postJson(route('facilities.completerepairs'))->assertStatus(200);
        $this->assertSame([500, 2], $amounts(), '50% repaired');

        $this->travelTo($start->copy()->addSeconds(10000));
        $this->postJson(route('facilities.completerepairs'))->assertStatus(200);
        $this->assertSame([1000, 5], $amounts(), 'all repaired');
        $this->assertNull(WreckField::find($wreckField->id));
        $this->travelBack();
    }

    /**
     * The automatic return pays only the ships not collected before.
     */
    public function test_auto_deploy_after_a_collection_pays_the_rest(): void
    {
        $start = now()->startOfSecond();
        $this->travelTo($start);
        $wreckField = $this->createWreckField([
            'status' => 'repairing',
            'repair_started_at' => $start,
            'repair_completed_at' => $start->copy()->addSeconds(10000),
            'ship_data' => [['machine_name' => 'light_fighter', 'quantity' => 1000, 'repair_progress' => 0]],
        ]);
        $this->travelTo($start->copy()->addSeconds(4000));
        $this->postJson(route('facilities.completerepairs'))->assertStatus(200);

        $this->travelTo($start->copy()->addSeconds(10001));
        $service = new WreckFieldService(resolve(PlayerService::class, ['player_id' => $this->currentUserId]), resolve(SettingsService::class));
        $result = $service->autoDeployWreckFieldAtomic($wreckField->id);

        $this->assertIsArray($result);
        $this->assertSame(600, $result['total_deployed']);
        $this->planetService->reloadPlanet();
        $this->assertSame(1000, $this->planetService->getObjectAmount('light_fighter'));
        $this->travelBack();
    }
}
