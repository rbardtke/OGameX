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
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));

        $this->get('/overview')->assertStatus(200)
            ->assertSee(route('lifeform.index'))
            ->assertSee(route('lifeform.research'))
            ->assertSee('productionboxlfbuildingcomponent')
            ->assertSee('productionboxlfresearchcomponent');

        $this->get('/lifeform')->assertStatus(200)->assertDontSee('lifeformBuildings')->assertSee(route('lifeform.settings'));
        $this->get('/lifeform/settings')->assertStatus(200)->assertSee('Rock&#039;tal', false)->assertSee('lifeformSpecies');

        $this->post('/lifeform/species', ['_token' => csrf_token(), 'species' => LifeformSpecies::Rocktal->value])
            ->assertRedirect(route('lifeform.index'));
        $this->planetService->reloadPlanet();
        $this->assertSame(LifeformSpecies::Rocktal, $this->planetService->getLifeformSpecies());

        // Lifeform Buildings: the 12 buildings in slot order, with links to the other two pages.
        $this->get('/lifeform')->assertStatus(200)
            ->assertSee('lifeformBuildings')
            ->assertSeeInOrder(['Meditation Enclave', 'Crystal Farm', 'Rune Technologium', 'Rune Forge', 'Oriktorium', 'Magma Forge',
                'Disruption Chamber', 'Megalith', 'Crystal Refinery', 'Deuterium Synthesiser', 'Mineral Research Centre', 'Advanced Recycling Plant'])
            ->assertSee(route('lifeform.research'))
            ->assertSee(route('lifeform.settings'))
            ->assertDontSee('Volcanic Batteries');

        // Lifeform Research: three tiers of six slots.
        $this->get('/lifeform/research')->assertStatus(200)
            ->assertSeeInOrder(['Tier 1 Research', 'Volcanic Batteries', 'Tier 2 Research', 'Tier 3 Research', 'Rock&#039;tal Collector Enhancement'], false)
            ->assertSee('lifeformResearchTier3');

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
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);

        // A Mecha building on a Rock'tal planet.
        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 13107])
            ->assertRedirect(route('lifeform.index'))
            ->assertSessionHas('error');
    }

    public function testPickResearchForASlot(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        // Mechas discovered, artefacts for the pick, tier 1 reset.
        $user = $this->planetService->getPlayer()?->getUser();
        $this->assertNotNull($user);
        $user->lifeforms_discovered = [LifeformSpecies::Rocktal->value, LifeformSpecies::Mechas->value];
        $user->artefacts = 1000;
        $user->save();
        $this->post('/lifeform/reset-tier', ['_token' => csrf_token(), 'tier' => 1, 'return' => 'research'])->assertSessionMissing('error');

        $this->post('/lifeform/pick-research', ['_token' => csrf_token(), 'slot' => 1, 'object_id' => 13201, 'return' => 'research'])
            ->assertRedirect(route('lifeform.research'))
            ->assertSessionMissing('error');

        $this->planetService->reloadPlanet();
        $this->assertSame(13201, resolve(LifeformService::class)->getSlotPick($this->planetService, LifeformSpecies::Rocktal, 1));
        // Marked as another species' research.
        $this->get('/lifeform/research')->assertStatus(200)->assertSee('Catalyser Technology')->assertSee('otherSpecies');
    }

    public function testOnlyAdminsCanSetXp(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        resolve(SettingsService::class)->set('lifeform_population_required', 0);

        $this->post('/lifeform/xp', ['_token' => csrf_token(), 'species' => 2, 'level' => 50])->assertStatus(403);
        $this->get('/lifeform/settings')->assertStatus(200)->assertSee('lifeformXp')->assertDontSee(route('lifeform.xp'));
    }

    /**
     * The "+10" button builds ten levels of a lifeform building in one queue entry: all ten paid up front, the
     * summed construction time, level +10 when it ends; it needs an empty building queue.
     */
    public function testBuildTenLevels(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetAddResources(new Resources(100000000, 100000000, 100000000, 0));
        $queue = resolve(LifeformQueueService::class);
        $cost = $queue->getLevelsCost($this->planetService, 12101, 10);

        $this->get('/lifeform')->assertStatus(200)->assertSee('data-levels="10"', false);
        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 12101, 'levels' => 10])
            ->assertRedirect(route('lifeform.index'))
            ->assertSessionMissing('error');

        $item = $queue->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($item);
        $this->assertSame(10, $item->object_level_target);
        $this->assertSame($cost['duration'], $item->time_duration);
        $this->assertEquals($cost['price']->metal->get(), $item->metal);

        // A second "+10" waits for an empty queue.
        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 12101, 'levels' => 10])
            ->assertSessionHas('error');

        $this->travel($cost['duration'] + 1)->seconds();
        $this->get('/lifeform')->assertStatus(200);
        $this->planetService->reloadPlanet();
        $this->assertSame(10, $this->planetService->getLifeformLevel(12101));
    }
}
