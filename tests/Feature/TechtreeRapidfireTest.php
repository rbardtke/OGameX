<?php

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use OGame\Services\ObjectService;
use Tests\IsolatedAccountTestCase;

/**
 * The techtree info popup lists rapidfire "from" and "against" for ships and defences.
 */
class TechtreeRapidfireTest extends IsolatedAccountTestCase
{
    private function techinfo(string $machineName): TestResponse
    {
        $object = ObjectService::getObjectByMachineName($machineName);
        $response = $this->get('ajax/techtree?tab=2&object_id=' . $object->id);
        $response->assertStatus(200);

        return $response;
    }

    public function testIonCannonShowsRapidfireAgainstReaper(): void
    {
        $response = $this->techinfo('ion_cannon');
        $response->assertSee('rapid_fire_against reaper', false);
        $response->assertSee('data-value="2"', false);
    }

    public function testReaperShowsRapidfireFromIonCannonAndAgainstCapitalShips(): void
    {
        $response = $this->techinfo('reaper');
        $response->assertSee('rapid_fire_from ionCannon', false);
        $response->assertSee('rapid_fire_against battleship', false);
        $response->assertSee('rapid_fire_against bomber', false);
        $response->assertSee('rapid_fire_against destroyer', false);
        $response->assertDontSee('rapid_fire_against fighterLight', false);
        $response->assertDontSee('rapid_fire_against transporterSmall', false);
    }

    public function testPathfinderShowsRapidfireFromBattleship(): void
    {
        $response = $this->techinfo('pathfinder');
        $response->assertSee('rapid_fire_from battleship', false);
        $response->assertSee('rapid_fire_against cruiser', false);
        $response->assertSee('rapid_fire_against fighterLight', false);
        $response->assertSee('rapid_fire_against fighterHeavy', false);
        $response->assertDontSee('rapid_fire_against transporterSmall', false);
    }
}
