<?php

namespace Modules\Lifeform\Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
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

    public function testNothingCanBeQueuedInVacationMode(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $player->getUser()->vacation_mode = true;

        $this->expectException(Exception::class);
        $this->queue->add($this->planetService, 12106);
    }
}
