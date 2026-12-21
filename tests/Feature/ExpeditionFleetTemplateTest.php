<?php

namespace Tests\Feature;

use OGame\Http\Controllers\ExpeditionFleetTemplateController;
use OGame\Models\ExpeditionFleetTemplate;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ObjectService;
use Tests\IsolatedAccountTestCase;

/**
 * Expedition fleet templates (Admiral): saved from the galaxy's "Expedition Fleet" overlay, listed in the deep space
 * row's dropdown and sent from there.
 */
class ExpeditionFleetTemplateTest extends IsolatedAccountTestCase
{
    private function hireAdmiral(): void
    {
        User::whereKey($this->currentUserId)->update(['officer_admiral_until' => self::TEST_COMMANDER_UNTIL]);
    }

    private function save(array $data): array
    {
        return $this->post('/ajax/galaxy/expedition-templates', $data + ['_token' => csrf_token(), 'action' => 'saveExpeditionTemplate'])->json();
    }

    public function testNeedsAnAdmiral(): void
    {
        User::whereKey($this->currentUserId)->update(['officer_admiral_until' => null]);
        $largeCargo = ObjectService::getShipObjectByMachineName('large_cargo')->id;

        $response = $this->save(['name' => 'A', 'ship' => [$largeCargo => 5], 'speed' => 100, 'expeditionTime' => 1]);
        $this->assertSame('failure', $response['status']);
        $this->assertSame(0, ExpeditionFleetTemplate::where('user_id', $this->currentUserId)->count());

        $this->get('/galaxy')->assertStatus(200)
            ->assertSee('class="tooltip hideTooltipOnMouseenter disabled"', false)
            ->assertDontSee('data-overlay-inline="#expeditionFleetOverlay"', false);
    }

    public function testSaveEditListAndDelete(): void
    {
        $this->hireAdmiral();
        $this->playerSetResearchLevel('astrophysics', 4);
        $largeCargo = ObjectService::getShipObjectByMachineName('large_cargo')->id;
        $pathfinder = ObjectService::getShipObjectByMachineName('pathfinder')->id;

        $response = $this->save(['name' => 'Cargo run', 'ship' => [$largeCargo => 500, $pathfinder => 1], 'speed' => 50, 'expeditionTime' => 2]);
        $this->assertSame('success', $response['status'], json_encode($response) ?: '');
        $this->assertCount(1, $response['expeditionFleetTemplates']);
        $template = $response['expeditionFleetTemplates'][0];
        $this->assertSame('Cargo run', $template['name']);
        $this->assertSame([(string)$largeCargo => 500, (string)$pathfinder => 1], $template['ships']);
        $this->assertSame(50, $template['fleetSpeed']);
        $this->assertSame(2, $template['expeditionTime']);

        // Editing keeps the same template.
        $response = $this->save(['expeditionFleetTemplateId' => $template['id'], 'name' => 'Cargo run 2', 'ship' => [$largeCargo => 300], 'speed' => 100, 'expeditionTime' => 4]);
        $this->assertSame('success', $response['status']);
        $this->assertCount(1, $response['expeditionFleetTemplates']);
        $this->assertSame('Cargo run 2', $response['expeditionFleetTemplates'][0]['name']);

        // Refused: no ships, a speed not on offer, longer than Astrophysics allows.
        $this->assertSame('failure', $this->save(['name' => 'x', 'ship' => [], 'speed' => 100, 'expeditionTime' => 1])['status']);
        $this->assertSame('failure', $this->save(['name' => 'x', 'ship' => [$largeCargo => 1], 'speed' => 55, 'expeditionTime' => 1])['status']);
        $this->assertSame('failure', $this->save(['name' => 'x', 'ship' => [$largeCargo => 1], 'speed' => 100, 'expeditionTime' => 5])['status']);

        // The galaxy page offers it in the deep space row; the overlay lists it.
        $this->get('/galaxy')->assertStatus(200)
            ->assertSee('<option value="' . $template['id'] . '">Cargo run 2</option>', false)
            ->assertSee('data-overlay-inline="#expeditionFleetOverlay"', false)
            ->assertSee('id="expeditionFleetTemplateForm"', false);
        // The fleet page offers it under the standard fleets (shown when the planet has ships).
        $this->planetAddUnit('large_cargo', 1);
        $this->get('/fleet')->assertStatus(200)
            ->assertSee('<option value="' . $template['id'] . '">Cargo run 2</option>', false);
        // The component the game's script reloads after a save lists the template in its slot.
        $component = $this->get('/ajax/galaxy/expedition-templates/component')->assertStatus(200)->json();
        $this->assertSame('expeditionfleettemplatecomponent', $component['id']);
        $this->assertStringContainsString('Cargo run 2', $component['html']);
        $this->assertSame(ExpeditionFleetTemplateController::MAX_TEMPLATES - 1, substr_count($component['html'], 'class="free"'));

        $response = $this->post('/ajax/galaxy/expedition-templates', ['_token' => csrf_token(), 'action' => 'deleteExpeditionTemplate', 'expeditionFleetTemplateId' => $template['id']])->json();
        $this->assertSame('success', $response['status']);
        $this->assertSame([], $response['expeditionFleetTemplates']);
    }

    public function testSendExpeditionFromTemplate(): void
    {
        $this->hireAdmiral();
        $this->playerSetResearchLevel('astrophysics', 4);
        $this->planetAddUnit('large_cargo', 10);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));
        $largeCargo = ObjectService::getShipObjectByMachineName('large_cargo')->id;
        $coordinates = $this->planetService->getPlanetCoordinates();

        $response = $this->post('/ajax/fleet/dispatch/send-mini-fleet', [
            '_token' => csrf_token(),
            'mission' => 15,
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
            'position' => 16,
            'type' => 1,
            'shipCount' => 0,
            'speed' => 5,
            'holdingtime' => 3,
            'am' . $largeCargo => 10,
        ])->json();
        $this->assertTrue($response['response']['success'], $response['response']['message'] ?? '');

        $mission = FleetMission::where('user_id', $this->currentUserId)->where('mission_type', 15)->latest('id')->first();
        $this->assertNotNull($mission);
        $this->assertSame(10, (int)$mission->large_cargo);
        $this->assertSame(3 * 3600, (int)$mission->time_holding);

        // Without an Admiral the template send is refused.
        User::whereKey($this->currentUserId)->update(['officer_admiral_until' => null]);
        $this->planetAddUnit('large_cargo', 10);
        $response = $this->post('/ajax/fleet/dispatch/send-mini-fleet', [
            '_token' => csrf_token(), 'mission' => 15, 'galaxy' => $coordinates->galaxy, 'system' => $coordinates->system,
            'position' => 16, 'type' => 1, 'speed' => 10, 'holdingtime' => 1, 'am' . $largeCargo => 10,
        ])->json();
        $this->assertFalse($response['response']['success']);
    }
}
