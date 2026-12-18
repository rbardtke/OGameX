<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\BuildingQueue;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\UserTech;
use OGame\Services\BuildingQueueService;
use OGame\Services\ResearchQueueService;
use Tests\IsolatedAccountTestCase;

/**
 * The "+5" buttons: five levels of a building or research in one queue entry, paid up front.
 */
class MultiLevelBuildTest extends IsolatedAccountTestCase
{
    public function testBuildFiveLevels(): void
    {
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $cost = resolve(BuildingQueueService::class)->getLevelsCost($this->planetService, 'metal_mine', 5);
        $metal = $this->planetService->metal()->get();

        $this->get('/resources')->assertStatus(200)->assertSee('data-levels="5"', false);
        // The game's script sends the "+5" button as mode 4; it queues one entry only.
        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'amount' => 1, 'mode' => 4])
            ->assertJsonPath('status', 'success');

        $this->assertSame(1, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('processed', 0)->where('canceled', 0)->count());
        $item = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('processed', 0)->firstOrFail();
        $this->assertSame(5, $item->object_level_target);
        $this->assertSame($cost['duration'], $item->time_duration);
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metal - $cost['price']->metal->get(), $this->planetService->metal()->get(), 1000);

        // A second "+5" waits for an empty queue.
        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'levels' => 5])
            ->assertJsonPath('success', false);

        $this->travel($cost['duration'] + 1)->seconds();
        $this->get('/resources')->assertStatus(200);
        $this->planetService->reloadPlanet();
        $this->assertSame(5, $this->planetService->getObjectLevel('metal_mine'));
    }

    public function testResearchFiveLevels(): void
    {
        $this->planetSetObjectLevel('research_lab', 1);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $cost = resolve(ResearchQueueService::class)->getLevelsCost($player, $this->planetService, 'energy_technology', 5);

        $this->get('/research')->assertStatus(200)->assertSee('data-levels="5"', false);
        $this->post('/research/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 113, 'amount' => 1, 'mode' => 4])
            ->assertJsonPath('status', 'success');

        $item = ResearchQueue::where('planet_id', $this->planetService->getPlanetId())->where('processed', 0)->firstOrFail();
        $this->assertSame(5, $item->object_level_target);
        $this->assertSame($cost['duration'], $item->time_duration);

        $this->travel($cost['duration'] + 1)->seconds();
        $this->get('/research')->assertStatus(200);
        $this->assertSame(5, (int)UserTech::where('user_id', $this->currentUserId)->value('energy_technology'));
    }

    /**
     * With resources for three levels only, "+5" builds those three as one entry with their times added.
     */
    public function testBuildsAsManyLevelsAsAffordable(): void
    {
        $queue = resolve(BuildingQueueService::class);
        $three = $queue->getLevelsCost($this->planetService, 'metal_mine', 3);
        $four = $queue->getLevelsCost($this->planetService, 'metal_mine', 4);
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update([
            'metal' => $three['price']->metal->get() + 1,
            'crystal' => min($three['price']->crystal->get() + 1, $four['price']->crystal->get() - 1),
            'deuterium' => 0,
            'time_last_update' => (int)Date::now()->timestamp,
        ]);
        $this->planetService->reloadPlanet();
        $this->assertSame(3, $queue->affordableLevels($this->planetService, 'metal_mine', 5));

        $this->get('/resources')->assertStatus(200)->assertSee('data-levels="5"', false);
        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'levels' => 5])
            ->assertJsonPath('status', 'success');
        $item = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('processed', 0)->firstOrFail();
        $this->assertSame(3, $item->object_level_target);
        $this->assertSame($three['duration'], $item->time_duration);
    }
}
