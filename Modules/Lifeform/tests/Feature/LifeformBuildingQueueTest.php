<?php

namespace Modules\Lifeform\Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Lifeform\Models\LifeformQueue;
use Modules\Lifeform\Services\LifeformQueueService;
use Modules\Lifeform\Services\LifeformService;
use OGame\Contracts\Lifeforms;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Models\BuildingQueue;
use OGame\Models\Resources;
use OGame\Services\BuildingQueueService;
use OGame\Services\NullLifeforms;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform building queue: own queue per planet, parallel to the normal building queue, cancel with refund.
 */
class LifeformBuildingQueueTest extends IsolatedAccountTestCase
{
    private LifeformQueueService $queue;

    private int $startedAt = 0;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetAddResources(new Resources(100000000, 100000000, 100000000, 0));
        $this->queue = resolve(LifeformQueueService::class);
    }

    public function testAddStartsTheItemAndPaysTheLevelPrice(): void
    {
        $metalBefore = $this->planetService->metal()->get();
        $expectedDuration = resolve(LifeformService::class)->getBuildingConstructionTime($this->planetService, 12106, 1);

        $this->queue->add($this->planetService, 12106);

        $item = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($item);
        $this->assertSame(12106, $item->object_id);
        $this->assertSame(1, $item->object_level_target);
        $this->assertSame((int)Date::now()->timestamp, $item->time_start);
        $this->assertSame($expectedDuration, $item->time_duration);
        $this->assertSame(10000.0, $item->metal);
        $this->assertSame(8000.0, $item->crystal);
        $this->assertSame(1000.0, $item->deuterium);
        $this->assertSame($metalBefore - 10000, $this->planetService->metal()->get());
    }

    public function testRunsInParallelWithTheNormalBuildingQueue(): void
    {
        resolve(BuildingQueueService::class)->add($this->planetService, ObjectService::getObjectByMachineName('metal_mine')->id);
        $this->queue->add($this->planetService, 12106);

        $this->assertSame(1, BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->where('building', 1)->count());
        $this->assertNotNull($this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Building));
    }

    public function testFinishedItemsSetTheLevelAndStartTheNextOne(): void
    {
        $this->queue->add($this->planetService, 12106);
        $this->queue->add($this->planetService, 12106);

        $items = $this->queue->retrieveQueueItems($this->planetService, LifeformQueueKind::Building);
        $this->assertCount(2, $items);
        $this->assertSame([1, 2], $items->pluck('object_level_target')->all());
        $first = $items->first();
        $this->assertNotNull($first);

        $this->travel($first->time_duration + 1)->seconds();
        $this->planetService->update();

        $this->assertSame(1, $this->planetService->getLifeformLevel(12106));
        $current = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($current);
        $this->assertSame(2, $current->object_level_target);
        // The next level starts when the previous one finished and pays the level 2 price.
        $this->assertSame($first->time_end, $current->time_start);
        $this->assertSame(28000.0, $current->metal);
        $this->assertSame(22400.0, $current->crystal);
        $this->assertSame(2800.0, $current->deuterium);
    }

    public function testCancelRefundsAndDropsLaterLevels(): void
    {
        $metalBefore = $this->planetService->metal()->get();

        $this->queue->add($this->planetService, 12106);
        $this->queue->add($this->planetService, 12106);
        $first = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($first);

        $this->queue->cancel($this->planetService, $first->id);

        $this->assertSame($metalBefore, $this->planetService->metal()->get());
        $this->assertCount(0, $this->queue->retrieveQueueItems($this->planetService, LifeformQueueKind::Building));
        $this->assertSame(0, $this->planetService->getLifeformLevel(12106));
    }

    public function testQueueHoldsAtMostFiveItems(): void
    {
        for ($i = 0; $i < LifeformQueueService::MAX_ITEMS; $i++) {
            $this->queue->add($this->planetService, 12101);
        }

        $this->expectException(Exception::class);
        $this->queue->add($this->planetService, 12101);
    }

    public function testItemWithoutEnoughResourcesIsRefused(): void
    {
        $this->planetService->deductResources(new Resources($this->planetService->metal()->get(), 0, 0, 0));

        try {
            $this->queue->add($this->planetService, 12106);
            $this->fail('An item the planet cannot pay was queued.');
        } catch (Exception $e) {
            $this->assertSame('Not enough resources.', $e->getMessage());
        }

        $this->assertNull($this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Building));
        $this->assertSame(0, LifeformQueue::where('planet_id', $this->planetService->getPlanetId())->count());
    }

    public function testOnlyBuildingsOfTheActiveSpeciesCanBeQueued(): void
    {
        $this->expectException(Exception::class);
        $this->queue->add($this->planetService, 13107);
    }

    public function testNothingCanBeQueuedWhileLifeformsAreDisabled(): void
    {
        // The Lifeform module disabled: core's NullLifeforms.
        $this->app->bind(Lifeforms::class, NullLifeforms::class);

        $this->expectException(Exception::class);
        $this->queue->add($this->planetService, 12106);
    }

    public function testNothingCanBeQueuedWithoutSpecies(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::None);

        $this->expectException(Exception::class);
        $this->queue->add($this->planetService, 12106);
    }

    /**
     * The next level is paid with what the planet had when the one before it ended, while the player was away.
     */
    public function testNextLevelIsPaidWithProductionUntilThePreviousOneEnded(): void
    {
        $next = $this->queueTwoLevels(0.4, 0.7);

        $this->assertSame([0, 1, $this->startedAt + 3600], [(int)$next->canceled, (int)$next->building, (int)$next->time_start]);
    }

    public function testNextLevelIsNotPaidWithLaterProduction(): void
    {
        $next = $this->queueTwoLevels(0.4, 0.2);

        $this->assertSame([1, 0], [(int)$next->canceled, (int)$next->building]);
    }

    /**
     * A normal building that ends later than the lifeform building does not bring its later resources along.
     */
    public function testLaterBuildingDoesNotPayForTheNextLevel(): void
    {
        $next = $this->queueTwoLevels(0.4, 0.2, 5 * 3600);

        $this->assertSame([1, 0], [(int)$next->canceled, (int)$next->building]);
        $this->planetService->reloadPlanet();
        $this->assertSame(1, $this->planetService->getObjectLevel('robot_factory'));
    }

    /**
     * Two levels of a lifeform building of which the first ends after an hour, and the player back after eight hours.
     * Stored resources and hourly production are parts of the price of the second level.
     */
    private function queueTwoLevels(float $stored, float $production, int $buildingEnds = 0): LifeformQueue
    {
        $this->startedAt = (int)Date::now()->timestamp;
        $this->queue->add($this->planetService, 12106);
        $this->queue->add($this->planetService, 12106);
        [$first, $next] = $this->queue->retrieveQueueItems($this->planetService, LifeformQueueKind::Building)->all();
        $first->time_end = $this->startedAt + 3600;
        $first->save();
        if ($buildingEnds > 0) {
            resolve(BuildingQueueService::class)->add($this->planetService, ObjectService::getObjectByMachineName('robot_factory')->id);
            BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->update(['time_end' => $this->startedAt + $buildingEnds]);
        }

        $price = resolve(LifeformService::class)->getPrice($this->planetService, 12106, 2);
        $values = ['time_last_update' => $this->startedAt];
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            $values[$resource] = $price->{$resource}->get() * $stored;
            $values[$resource . '_production'] = $price->{$resource}->get() * $production;
            $values[$resource . '_max'] = 1000000000;
        }
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update($values);

        $this->travel(8)->hours();
        $this->get('/overview')->assertStatus(200);

        return $next->refresh();
    }

    public function testNothingCanBeQueuedInVacationMode(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $player->getUser()->vacation_mode = true;

        $this->expectException(Exception::class);
        $this->queue->add($this->planetService, 12106);
    }
}
