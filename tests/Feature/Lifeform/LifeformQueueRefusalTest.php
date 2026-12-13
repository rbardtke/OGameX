<?php

namespace Tests\Feature\Lifeform;

use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Models\LifeformQueue;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Services\LifeformQueueService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform upgrades that cannot be done are refused with a message, as on live: a tile the planet cannot pay is
 * shown as not possible, a click that gets through shows an error instead of queueing an item that is cancelled at
 * once, and a queued item cancelled later is reported by an in-game message.
 */
class LifeformQueueRefusalTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->deductResources($this->planetService->getResources());
    }

    public function testUnaffordableClickShowsAnErrorAndQueuesNothing(): void
    {
        $this->get('/lifeform')->assertStatus(200)->assertSee('Not enough resources.');

        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 12106])
            ->assertRedirect(route('lifeform.index'))
            ->assertSessionHas('error', 'Not enough resources.');

        $this->assertSame(0, LifeformQueue::where('planet_id', $this->planetService->getPlanetId())->count());
    }

    public function testOtherSpeciesBuildingAndResearchOutsideASlotShowErrors(): void
    {
        $this->planetAddResources(new Resources(100000000, 100000000, 100000000, 0));

        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 13107])
            ->assertSessionHas('error', 'This building belongs to another lifeform.');
        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 13201, 'return' => 'research'])
            ->assertRedirect(route('lifeform.research'))
            ->assertSessionHas('error', 'This research is not in one of the planet\'s research slots.');
    }

    public function testResearchWithoutPopulationShowsAnError(): void
    {
        resolve(SettingsService::class)->set('lifeform_population_required', 1);
        $this->planetAddResources(new Resources(100000000, 100000000, 100000000, 0));

        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 12201, 'return' => 'research'])
            ->assertSessionHas('error', 'The population of this research tier is too low for this slot.');
        $this->get('/lifeform/research')->assertStatus(200)->assertSee('The population of this research tier is too low for this slot.');
    }

    /**
     * The second Magma Forge level is paid when it would start; without the resources it is cancelled and the
     * player gets a message saying why.
     */
    public function testLaterCancellationIsReported(): void
    {
        $queue = resolve(LifeformQueueService::class);
        $this->planetAddResources(new Resources(10000, 8000, 1000, 0));
        $queue->add($this->planetService, 12106);
        $queue->add($this->planetService, 12106);
        $this->assertSame(2, $queue->retrieveQueueItems($this->planetService, LifeformQueueKind::Building)->count());

        $current = $queue->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($current);
        $this->travel($current->time_duration + 1)->seconds();
        $this->planetService->update();

        $this->assertSame(0, $queue->retrieveQueueItems($this->planetService, LifeformQueueKind::Building)->count());
        $message = Message::where('user_id', $this->currentUserId)->where('key', 'lifeform_queue_canceled')->latest('id')->first();
        $this->assertNotNull($message);
        $this->assertSame('Magma Forge', $message->params['object']);
        $this->assertSame('2', $message->params['level']);
        $this->assertSame('Not enough resources.', $message->params['reason']);
    }
}
