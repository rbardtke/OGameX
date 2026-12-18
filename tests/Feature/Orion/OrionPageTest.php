<?php

namespace Tests\Feature\Orion;

use OGame\GameConstants\OrionConstants;
use OGame\Models\BuildingQueue;
use OGame\Models\Enums\ResourceType;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ControlCentreService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * The Interstellar Anomaly Scanner page.
 */
class OrionPageTest extends IsolatedAccountTestCase
{
    /**
     * Without Orion the page and its menu entry do not exist.
     */
    public function test_page_needs_orion(): void
    {
        $this->get('/orion')->assertRedirect(route('overview.index'));
        $this->get('/overview')->assertDontSee(route('orion.index'), false);
    }

    /**
     * The page shows Lithium / storage and the scanner of each planet.
     */
    public function test_page_shows_lithium_and_scanners(): void
    {
        $settings = resolve(SettingsService::class);
        $settings->set('orion_enabled', 1);
        $settings->set('economy_speed', 1);
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        User::where('id', $this->currentUserId)->update(['lithium' => 1234]);

        $this->get('/overview')->assertSee(route('orion.index'), false);

        $response = $this->get('/orion');
        $response->assertStatus(200);
        // No page title above the tabs, as on live.
        $response->assertSee('Anomaly missions');
        // 168 × 398 = 66,864.
        $response->assertSeeText('Lithium: 1,234 / 66,864');
        // Tabs as on live; the conversion of each planet is on Lithium Production, the buildings on Control Centre.
        $response->assertSeeInOrder(['Missions', 'Lithium Production', 'Scanner', 'Control Centre']);
        $this->get('/orion?tab=production')->assertStatus(200)
            ->assertSee('data-planet-id="'.$this->planetService->getPlanetId().'"', false)
            ->assertSee('Conversion Overview');
        $this->get('/orion?tab=controlcentre')->assertStatus(200)
            ->assertSee('Catalytic Convertor')
            ->assertSee('Resource Transformation Costs');
    }

    /**
     * The conversion form saves resource, workload and on/off per planet.
     */
    public function test_save_conversion(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 3);
        $planetId = $this->planetService->getPlanetId();

        $foreign = Planet::where('user_id', '!=', $this->currentUserId)->first();

        $request = [
            '_token' => csrf_token(),
            'conversion' => [
                $planetId => ['resource' => 'crystal', 'percent' => '7', 'active' => '1'],
            ],
        ];
        if ($foreign !== null) {
            $request['conversion'][$foreign->id] = ['resource' => 'deuterium', 'percent' => '10', 'active' => '1'];
        }

        $this->post('/orion/conversion', $request)->assertRedirect(route('orion.index'));

        $this->planetService->reloadPlanet();
        $this->assertSame(ResourceType::Crystal, $this->planetService->getLithiumConversionResource());
        $this->assertSame(7, $this->planetService->getLithiumConversionPercent());
        $this->assertTrue($this->planetService->isLithiumConversionActive());

        if ($foreign !== null) {
            $foreign->refresh();
            $this->assertFalse((bool) $foreign->lithium_conversion_active);
        }
    }

    /**
     * Lithium can be bought on the page.
     */
    public function test_buy_lithium(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        User::where('id', $this->currentUserId)->update(['dark_matter' => 100, 'lithium' => 0]);

        $this->post('/orion/buy-lithium', ['_token' => csrf_token(), 'dark_matter' => '2'])
            ->assertRedirect(route('orion.index'));

        $this->assertSame(1092, User::findOrFail($this->currentUserId)->lithium);
    }

    /**
     * Control Centre levels are queued from the page once unlocked.
     */
    public function test_build_control_centre(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        $this->planetAddResources(new Resources(500000, 500000, 500000, 0));

        $this->post('/orion/control-centre/build', ['_token' => csrf_token(), 'technologyId' => 4006]);
        $this->assertFalse(BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 4006)->exists());

        User::where('id', $this->currentUserId)->update(['orion_max_completed_mission_level' => 300]);
        $this->post('/orion/control-centre/build', ['_token' => csrf_token(), 'technologyId' => 4006])
            ->assertRedirect(route('orion.index'));
        $this->assertTrue(BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 4006)->exists());

        // Only Control Centre buildings can be queued here.
        $this->post('/orion/control-centre/build', ['_token' => csrf_token(), 'technologyId' => 1]);
        $this->assertFalse(BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 1)->exists());
    }

    /**
     * The "+10" button builds ten Control Centre levels in one queue entry that pays all ten up front.
     */
    public function test_build_ten_control_centre_levels(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        User::where('id', $this->currentUserId)->update(['orion_max_completed_mission_level' => 300]);
        $this->planetAddResources(new Resources(50000000, 50000000, 50000000, 0));
        $price = resolve(ControlCentreService::class)->getLevelsPrice($this->planetService, 'high_pressure_deuterium_tanks', 10);
        $metalBefore = $this->planetService->metal()->get();

        $this->post('/orion/control-centre/build', ['_token' => csrf_token(), 'technologyId' => 4006, 'levels' => 10])
            ->assertRedirect(route('orion.index'));

        $item = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 4006)->firstOrFail();
        $this->assertSame(10, $item->object_level_target);
        $this->assertSame(10, $item->time_duration);
        $this->assertEquals($price->metal->get(), $item->metal);
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metalBefore - $price->metal->get(), $this->planetService->metal()->get(), 1000);

        // A second "+10" waits for an empty queue.
        $this->post('/orion/control-centre/build', ['_token' => csrf_token(), 'technologyId' => 4006, 'levels' => 10]);
        $this->assertSame(1, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 4006)->count());

        $this->travel(11)->seconds();
        $this->get('/orion');
        $this->planetService->reloadPlanet();
        $this->assertSame(10, $this->planetService->getObjectLevel('high_pressure_deuterium_tanks'));
    }

    /**
     * A click on a Control Centre tile opens the standard details panel; its "Improve" queues one level.
     * Other objects, and tearing down, are refused here.
     */
    public function test_control_centre_details_panel_and_improve(): void
    {
        resolve(SettingsService::class)->set('orion_enabled', 1);
        User::where('id', $this->currentUserId)->update(['orion_max_completed_mission_level' => 300]);
        $this->planetAddResources(new Resources(500000, 500000, 500000, 0));

        $this->get('/ajax/orion/control-centre?technology=4006')
            ->assertJsonPath('target', 'technologydetails')
            ->assertSee('High-Pressure Deuterium Tanks');
        $this->get('/ajax/orion/control-centre?technology=1')->assertJsonPath('status', 'failure');

        $this->post('/orion/control-centre/build-request', ['_token' => csrf_token(), 'technologyId' => 1])
            ->assertJsonPath('status', 'failure');
        $this->post('/orion/control-centre/build-request', ['_token' => csrf_token(), 'technologyId' => 4006, 'mode' => 3])
            ->assertJsonPath('status', 'failure');
        $this->assertFalse(BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->exists());

        $this->post('/orion/control-centre/build-request', ['_token' => csrf_token(), 'technologyId' => 4006])
            ->assertJsonPath('status', 'success');
        $this->assertSame(1, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 4006)->value('object_level_target'));
    }
}
