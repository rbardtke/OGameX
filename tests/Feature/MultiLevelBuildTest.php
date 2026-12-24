<?php

namespace Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use OGame\Facades\AppUtil;
use OGame\Models\BuildingQueue;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\UserTech;
use OGame\Services\BuildingQueueService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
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

    /**
     * With the Commander the next level waits behind a "+5" order: one level above its last one, at that level's price
     * and time, also in what the page shows.
     */
    public function testNextLevelWaitsBehindFiveLevels(): void
    {
        $this->planetSetObjectLevel('metal_mine', 3);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'mode' => 4])->assertJsonPath('status', 'success');

        $this->planetService->reloadPlanet();
        $price = ObjectService::getObjectPriceForLevel('metal_mine', $this->planetService, 9);
        $time = $this->planetService->getBuildingConstructionTime('metal_mine', 9);
        $energy = $this->planetService->getObjectProduction('metal_mine', 8)->energy->get() - $this->planetService->getObjectProduction('metal_mine', 9)->energy->get();
        $this->assertGreaterThan(0, $energy);
        $details = $this->assertDetails('/ajax/resources?technology=1', 9, $price, $time);
        $this->assertMatchesRegularExpression('/additional_energy_consumption.*?data-value="' . (int)$energy . '"/s', $details);

        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1])->assertJsonPath('status', 'success');
        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1])->assertJsonPath('status', 'success');
        [$five, $next, $last] = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->orderBy('id')->get()->all();
        $this->assertSame([8, 9, 10], [$five->object_level_target, $next->object_level_target, $last->object_level_target]);
        // The three orders take 5 + 1 + 1 fields.
        $this->assertSame($this->planetService->getBuildingCount() + 7, resolve(BuildingQueueService::class)->usedFieldsAfterQueue($this->planetService));

        $this->travelTo(Date::createFromTimestamp((int)$five->time_end + 1));
        $this->get('/resources')->assertStatus(200);
        $next->refresh();
        $this->assertSame([0, 1, (int)$five->time_end, $time], [(int)$next->canceled, (int)$next->building, (int)$next->time_start, (int)$next->time_duration]);
        $this->assertSame((int)$price->metal->get(), (int)$next->metal);

        // The last one needs the one before it.
        $this->post('/resources/cancel-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'listId' => $next->id])->assertStatus(200);
        $this->assertSame([1, 1], [(int)$next->refresh()->canceled, (int)$last->refresh()->canceled]);
    }

    public function testNextResearchLevelWaitsBehindFiveLevels(): void
    {
        $this->planetSetObjectLevel('research_lab', 1);
        $this->playerSetResearchLevel('energy_technology', 2);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $this->post('/research/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 113, 'mode' => 4])->assertJsonPath('status', 'success');
        $this->get('/research')->assertStatus(200)->assertSee('class="targetlevel" data-value="7"', false);

        $this->planetService->reloadPlanet();
        $price = ObjectService::getObjectPriceForLevel('energy_technology', $this->planetService, 8);
        $time = (int)$this->planetService->getTechnologyResearchTime('energy_technology', 8);
        $this->assertDetails('/ajax/research?technology=113', 8, $price, $time);

        $this->post('/research/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 113])->assertJsonPath('status', 'success');
        $this->post('/research/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 113])->assertJsonPath('status', 'success');
        [$five, $next, $last] = ResearchQueue::where('planet_id', $this->planetService->getPlanetId())->orderBy('id')->get()->all();
        $this->assertSame([7, 8, 9], [$five->object_level_target, $next->object_level_target, $last->object_level_target]);

        $this->travelTo(Date::createFromTimestamp((int)$five->time_end + 1));
        $this->get('/research')->assertStatus(200);
        $next->refresh();
        $this->assertSame([0, 1, (int)$five->time_end, $time], [(int)$next->canceled, (int)$next->building, (int)$next->time_start, (int)$next->time_duration]);
        $this->assertSame((int)$price->crystal->get(), (int)$next->crystal);
    }

    /**
     * Without the "+5" order underway nothing brings the level the waiting one builds on.
     */
    public function testCancelingFiveLevelsCancelsTheNextLevel(): void
    {
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $queue = resolve(BuildingQueueService::class);
        $queue->addLevels($this->planetService, 1, 5);
        $queue->add($this->planetService, 1);
        [$five, $next] = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->orderBy('id')->get()->all();

        $this->post('/resources/cancel-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'listId' => $five->id])->assertStatus(200);
        $this->assertSame([1, 1], [(int)$five->refresh()->canceled, (int)$next->refresh()->canceled]);
    }

    /**
     * A "+5" order underway also brings the levels below its last one that other buildings need.
     */
    public function testFiveLevelsMeetTheRequirementsOfAWaitingBuilding(): void
    {
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $queue = resolve(BuildingQueueService::class);
        $queue->addLevels($this->planetService, ObjectService::getObjectByMachineName('robot_factory')->id, 5);
        // The Shipyard needs Robotics Factory 2.
        $shipyard = ObjectService::getObjectByMachineName('shipyard')->id;
        $queue->add($this->planetService, $shipyard);
        $this->assertSame(1, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', $shipyard)->where('canceled', 0)->count());
    }

    /**
     * The details of a building or research: what the next order costs, how long it takes and which level it brings.
     */
    private function assertDetails(string $url, int $level, Resources $price, int $time): string
    {
        $details = (string)$this->get($url)->assertStatus(200)->json('content.technologydetails');
        $this->assertStringContainsString(__('t_ingame.ajax_object.required_to_improve') . ' ' . $level . ':', $details);
        $this->assertStringContainsString(AppUtil::formatTimeDuration($time), $details);
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            $amount = $price->{$resource}->get();
            if ($amount > 0) {
                $this->assertMatchesRegularExpression('/class="resource ' . $resource . ' [^"]*" data-value="' . $amount . '"/', $details);
            }
        }

        return $details;
    }

    /**
     * Canceling a construction leaves "+5" research alone that is underway.
     */
    public function testCancelingAConstructionKeepsResearchUnderway(): void
    {
        $this->planetSetObjectLevel('research_lab', 1);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $this->post('/research/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 113, 'amount' => 1, 'mode' => 4])
            ->assertJsonPath('status', 'success');
        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1])->assertJsonPath('status', 'success');
        $research = ResearchQueue::where('planet_id', $this->planetService->getPlanetId())->firstOrFail();
        $mine = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->firstOrFail();

        $this->post('/resources/cancel-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'listId' => $mine->id])->assertStatus(200);

        $this->assertSame(1, (int)$mine->refresh()->canceled);
        $research->refresh();
        $this->assertSame([0, 1, 5], [(int)$research->canceled, (int)$research->building, (int)$research->object_level_target]);
    }

    /**
     * Canceling research leaves a "+5" construction alone that is underway.
     */
    public function testCancelingResearchKeepsAConstructionUnderway(): void
    {
        $this->planetSetObjectLevel('research_lab', 1);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'amount' => 1, 'mode' => 4])
            ->assertJsonPath('status', 'success');
        $this->post('/research/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 113])->assertJsonPath('status', 'success');
        $mine = BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->firstOrFail();
        $research = ResearchQueue::where('planet_id', $this->planetService->getPlanetId())->firstOrFail();

        $this->post('/research/cancel-buildrequest', ['_token' => csrf_token(), 'technologyId' => 113, 'listId' => $research->id])->assertStatus(200);

        $this->assertSame(1, (int)$research->refresh()->canceled);
        $mine->refresh();
        $this->assertSame([0, 1, 5], [(int)$mine->canceled, (int)$mine->building, (int)$mine->object_level_target]);
    }

    /**
     * Waiting research is checked on its own planet, not on the one a construction is canceled on.
     */
    public function testCancelingOnAnotherPlanetKeepsWaitingResearch(): void
    {
        $this->planetSetObjectLevel('research_lab', 1);
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $queue = resolve(ResearchQueueService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $queue->add($player, $this->planetService, 113);
        $queue->add($player, $this->planetService, 113);
        $waiting = ResearchQueue::where('planet_id', $this->planetService->getPlanetId())->where('building', 0)->firstOrFail();

        $second = $this->secondPlanetService;
        $this->assertNotNull($second);
        $second->addResources(new Resources(100000, 100000, 100000, 0));
        $buildings = resolve(BuildingQueueService::class);
        $buildings->add($second, 1);
        $mine = BuildingQueue::where('planet_id', $second->getPlanetId())->firstOrFail();
        $buildings->cancel($second, $mine->id, 1);

        $this->assertSame(1, (int)$mine->refresh()->canceled);
        $this->assertSame(0, (int)$waiting->refresh()->canceled);
    }

    /**
     * The levels start at once, so a requirement that is still being researched is not enough.
     */
    public function testFiveLevelsNeedFinishedResearch(): void
    {
        $this->planetSetObjectLevel('robot_factory', 10);
        $this->planetSetObjectLevel('research_lab', 1);
        $this->playerSetResearchLevel('computer_technology', 9);
        $this->planetAddResources(new Resources(100000000, 100000000, 100000000, 0));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        resolve(ResearchQueueService::class)->add($player, $this->planetService, ObjectService::getObjectByMachineName('computer_technology')->id);
        $this->assertSame(1, ResearchQueue::where('planet_id', $this->planetService->getPlanetId())->where('building', 1)->where('processed', 0)->count());

        $queue = resolve(BuildingQueueService::class);
        $factory = ObjectService::getObjectByMachineName('nano_factory')->id;
        try {
            $queue->addLevels($this->planetService, $factory, 5);
            $this->fail('Computer Technology 10 is not finished.');
        } catch (Exception $e) {
            $this->assertSame('Requirements not met to build this object.', $e->getMessage());
        }
        $this->playerSetResearchLevel('computer_technology', 10);
        $queue->addLevels($this->planetService, $factory, 5);
        $this->assertSame(1, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', $factory)->where('building', 1)->count());
    }

    /**
     * Energy is needed, not spent: the energy production has to reach what the highest level asks for.
     */
    public function testFiveLevelsNeedTheEnergyOfTheHighestOne(): void
    {
        $this->planetSetObjectLevel('nano_factory', 1);
        $this->playerSetResearchLevel('energy_technology', 12);
        $this->planetAddResources(new Resources(100000000, 100000000, 100000000, 0));
        // Levels 1 to 4 need 1,000, 2,000, 4,000 and 8,000 energy.
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update(['energy_max' => 5000, 'energy_used' => 4900]);
        $this->planetService->reloadPlanet();

        $queue = resolve(BuildingQueueService::class);
        $this->assertSame(3, $queue->affordableLevels($this->planetService, 'terraformer', 5));
        $queue->addLevels($this->planetService, ObjectService::getObjectByMachineName('terraformer')->id, 5);
        $this->assertSame(3, (int)BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->firstOrFail()->object_level_target);
    }

    /**
     * Energy is only needed for a research, not spent, so the levels do not add it up.
     */
    public function testSeveralLevelsOfAResearchNeedTheEnergyOfTheLastOne(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $second = ObjectService::getObjectPriceForLevel('graviton_technology', $this->planetService, $player->getResearchLevel('graviton_technology') + 2);
        /** @var PlanetService&MockInterface $planet */
        $planet = Mockery::mock($this->planetService)->makePartial();
        $planet->shouldReceive('hasResources')->andReturnUsing(fn (Resources $price): bool => $price->energy->get() <= $second->energy->get());

        $this->assertSame(2, resolve(ResearchQueueService::class)->affordableLevels($player, $planet, 'graviton_technology', 5));
    }

    /**
     * An order held for a building that does not exist now (its module is off) does not fill the queue.
     */
    public function testHeldOrderDoesNotBlockFiveLevels(): void
    {
        $this->planetAddResources(new Resources(10000000, 10000000, 10000000, 0));
        $held = new BuildingQueue();
        $held->planet_id = $this->planetService->getPlanetId();
        $held->object_id = 999999;
        $held->object_level_target = 1;
        $held->is_downgrade = false;
        $held->save();

        $this->get('/resources')->assertStatus(200)->assertSee('data-levels="5"', false);
        $this->post('/resources/add-buildrequest', ['_token' => csrf_token(), 'technologyId' => 1, 'mode' => 4])->assertJsonPath('status', 'success');
        $this->assertSame(5, (int)BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('object_id', 1)->firstOrFail()->object_level_target);
        $held->refresh();
        $this->assertSame([0, 0, 0], [(int)$held->building, (int)$held->processed, (int)$held->canceled]);
    }
}
