<?php

namespace Tests\Feature\Lifeform;

use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Models\Resources;
use OGame\Services\LifeformQueueService;
use OGame\Services\LifeformService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * The plain lifeform page: species picker, buildings, research slots, XP; menu entry and overview boxes.
 */
class LifeformPageTest extends IsolatedAccountTestCase
{
    public function testPageAndMenuAreHiddenWhileLifeformsAreDisabled(): void
    {
        $this->get('/lifeform')->assertStatus(404);
        $this->post('/lifeform/species', ['_token' => csrf_token(), 'species' => 2])->assertStatus(404);
        $this->get('/overview')->assertStatus(200)
            ->assertDontSee(route('lifeform.index'))
            ->assertDontSee('productionboxlfbuildingcomponent');
    }

    public function testChooseSpeciesAndBuild(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));

        $this->get('/overview')->assertStatus(200)
            ->assertSee(route('lifeform.index'))
            ->assertSee('productionboxlfbuildingcomponent')
            ->assertSee('productionboxlfresearchcomponent');

        $this->get('/lifeform')->assertStatus(200)->assertSee("Rock'tal")->assertDontSee('lifeformBuildings');

        $this->post('/lifeform/species', ['_token' => csrf_token(), 'species' => LifeformSpecies::Rocktal->value])
            ->assertRedirect(route('lifeform.index'));
        $this->planetService->reloadPlanet();
        $this->assertSame(LifeformSpecies::Rocktal, $this->planetService->getLifeformSpecies());

        $this->get('/lifeform')->assertStatus(200)
            ->assertSee('lifeformBuildings')
            ->assertSee('Magma Forge')
            ->assertSee('Advanced Recycling Plant')
            ->assertSee('Volcanic Batteries')
            ->assertSee('Rock&#039;tal Collector Enhancement', false);

        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 12106])
            ->assertRedirect(route('lifeform.index'))
            ->assertSessionMissing('error');

        $queue = resolve(LifeformQueueService::class);
        $item = $queue->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($item);
        $this->assertSame(12106, $item->object_id);

        $this->get('/overview')->assertStatus(200)->assertSee('Magma Forge');

        $this->post('/lifeform/cancel-buildrequest', ['_token' => csrf_token(), 'queue_id' => $item->id])
            ->assertRedirect(route('lifeform.index'));
        $this->assertNull($queue->getCurrentItem($this->planetService, LifeformQueueKind::Building));
    }

    public function testErrorsAreShownOnThePage(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);

        // A Mecha building on a Rock'tal planet.
        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 13107])
            ->assertRedirect(route('lifeform.index'))
            ->assertSessionHas('error');
    }

    public function testPickResearchForASlot(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);

        $this->post('/lifeform/pick-research', ['_token' => csrf_token(), 'slot' => 1, 'object_id' => 13201])
            ->assertRedirect(route('lifeform.index'))
            ->assertSessionMissing('error');

        $this->planetService->reloadPlanet();
        $this->assertSame(13201, resolve(LifeformService::class)->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 1));
        $this->get('/lifeform')->assertStatus(200)->assertSee('Catalyser Technology');
    }

    public function testOnlyAdminsCanSetXp(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);

        $this->post('/lifeform/xp', ['_token' => csrf_token(), 'species' => 2, 'level' => 50])->assertStatus(403);
        $this->get('/lifeform')->assertStatus(200)->assertSee('lifeformXp')->assertDontSee(route('lifeform.xp'));
    }
}
