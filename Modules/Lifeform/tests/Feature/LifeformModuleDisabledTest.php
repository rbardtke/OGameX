<?php

namespace Modules\Lifeform\Tests\Feature;

use OGame\Contracts\Lifeforms;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\GameMissionFactory;
use OGame\Services\NullLifeforms;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The Lifeform module disabled (its code still present): the game plays as a universe without lifeforms. No lifeform
 * pages, menu entries, overview boxes, resource settings rows or galaxy discovery; core falls back to NullLifeforms.
 */
class LifeformModuleDisabledTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    protected function moduleStatuses(): array
    {
        return ['Lifeform' => false];
    }

    public function testCoreFallsBackToNullLifeforms(): void
    {
        $this->assertInstanceOf(NullLifeforms::class, app(Lifeforms::class));
        $this->assertFalse(resolve(SettingsService::class)->lifeformsEnabled());
        $this->assertSame([], ObjectService::getLifeformBuildingObjects());
        $this->assertSame([], ObjectService::getLifeformResearchObjects());
        $this->assertFalse(GameMissionFactory::isRegistered(18));
        $this->assertFalse(GameMessageFactory::isRegistered('lifeform_discovery'));
        $this->assertFalse(GameMessageFactory::isRegistered('lifeform_queue_canceled'));
    }

    public function testLifeformPagesAreGone(): void
    {
        $this->get('/lifeform')->assertStatus(404);
        $this->get('/lifeform/research')->assertStatus(404);
        $this->post('/lifeform/species', ['_token' => csrf_token(), 'species' => 2])->assertStatus(404);
        $this->get('/resources/lifeform-bonuses')->assertStatus(404);
        $this->get('/artefact-shop')->assertStatus(404);
        $this->post('/ajax/galaxy/discover-system', ['_token' => csrf_token(), 'galaxy' => 1, 'system' => 1])->assertStatus(404);
    }

    public function testCorePagesShowNoLifeforms(): void
    {
        $this->get('/overview')->assertStatus(200)
            ->assertDontSee('/lifeform', false)
            ->assertDontSee('id="lifeform"', false)
            ->assertDontSee('productionboxlfbuildingcomponent')
            ->assertDontSee('productionboxlfresearchcomponent')
            ->assertDontSee('resources_population', false)
            ->assertSee('"lifeformEnabled": false', false);

        $response = $this->get('/resources/settings')->assertStatus(200);
        $this->assertSame([], $response->viewData('lifeform_rows'));
        $response->assertDontSee('Lifeform Tech Bonus', false)->assertDontSee('lifeform-bonuses', false);

        $this->get('/galaxy')->assertStatus(200)
            ->assertDontSee('discoverSystemBtn', false)
            ->assertDontSee('galaxyHeaderDiscoveryCount', false)
            ->assertDontSee('discover-system', false);

        foreach (['/resources', '/facilities', '/research', '/shipyard', '/defense', '/fleet', '/highscore'] as $page) {
            $this->get($page)->assertStatus(200);
        }
    }
}
