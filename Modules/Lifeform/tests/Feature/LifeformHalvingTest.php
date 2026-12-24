<?php

namespace Modules\Lifeform\Tests\Feature;

use Modules\Lifeform\Models\LifeformQueue;
use Modules\Lifeform\Services\LifeformQueueService;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform buildings and research in the production box: halved once with Dark Matter (priced on the full time),
 * then completed for the same price.
 */
class LifeformHalvingTest extends IsolatedAccountTestCase
{
    private LifeformQueueService $queue;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetAddResources(new Resources(100000000000, 100000000000, 100000000000, 0));
        $this->queue = resolve(LifeformQueueService::class);

        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 10000000;
        $user->save();
    }

    public function testResearchHalvedOnceThenCompleted(): void
    {
        // A research that takes hours; a halving removes half of it, so it does not finish it.
        $this->planetService->setLifeformLevel(12207, 9);
        $this->queue->add($this->planetService, 12207);
        $item = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Research);
        $this->assertNotNull($item);
        $this->assertGreaterThan(3600, (int)$item->time_duration);

        $page = $this->get('/lifeform/research')->assertStatus(200);
        $page->assertSee('productionboxlfresearchcomponent', false)
            ->assertSee(route('lifeform.halve') . '?queue_id=' . $item->id, false)
            ->assertSee('var pricelfresearch', false);

        $halve = $this->post('/ajax/lifeform/halve', ['_token' => csrf_token(), 'queue_id' => $item->id])->json();
        $this->assertTrue($halve['success'], $halve['message'] ?? '');
        $item->refresh();
        $this->assertSame(1, (int)$item->dm_halved);

        // Priced on the full research time: 750 per started half hour, research cap 108,000.
        $this->assertSame(min(108000, 750 * (int)ceil((int)$item->time_duration / 1800)), $halve['cost']);

        $again = $this->post('/ajax/lifeform/halve', ['_token' => csrf_token(), 'queue_id' => $item->id])->json();
        $this->assertFalse($again['success'], 'A lifeform research is halved only once');

        $this->get('/lifeform/research')->assertSee(route('lifeform.complete') . '?queue_id=' . $item->id, false);

        $complete = $this->post('/ajax/lifeform/complete', ['_token' => csrf_token(), 'queue_id' => $item->id])->json();
        $this->assertTrue($complete['success'], $complete['message'] ?? '');
        $this->assertSame($halve['cost'], $complete['cost'], 'Completing costs the same as halving');

        $this->travel(1)->seconds();
        $this->get('/lifeform/research')->assertStatus(200);
        $this->planetService->reloadPlanet();
        $this->assertSame(10, $this->planetService->getLifeformLevel(12207));
        $this->assertSame(1, (int)LifeformQueue::findOrFail($item->id)->dm_completed);
    }

    public function testBuildingBoxOffersHalving(): void
    {
        $this->queue->add($this->planetService, LifeformSpecies::Rocktal->buildingId(1));
        $item = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($item);

        $this->get('/lifeform')->assertStatus(200)
            ->assertSee('productionboxlfbuildingcomponent', false)
            ->assertSee(route('lifeform.halve') . '?queue_id=' . $item->id, false)
            ->assertSee('var pricelfbuilding', false);
    }

    /**
     * Complete follows the halving: a building or research that was not halved is refused and nothing is paid.
     */
    public function testCompleteIsRefusedBeforeTheHalving(): void
    {
        $this->queue->add($this->planetService, LifeformSpecies::Rocktal->buildingId(1));
        $this->queue->add($this->planetService, 12207);
        foreach ([LifeformQueueKind::Building, LifeformQueueKind::Research] as $kind) {
            $item = $this->queue->getCurrentItem($this->planetService, $kind);
            $this->assertNotNull($item);
            $response = $this->post('/ajax/lifeform/complete', ['_token' => csrf_token(), 'queue_id' => $item->id])->json();
            $this->assertFalse($response['success'], $kind->name);
            $this->assertStringContainsString('has not been halved', $response['message']);
            $this->assertSame(0, (int)LifeformQueue::findOrFail($item->id)->dm_completed);
        }
        $this->assertSame(10000000, (int)User::findOrFail($this->currentUserId)->dark_matter);
    }
}
