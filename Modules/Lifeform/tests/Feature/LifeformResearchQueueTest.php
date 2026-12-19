<?php

namespace Modules\Lifeform\Tests\Feature;

use Exception;
use Modules\Lifeform\Services\LifeformQueueService;
use Modules\Lifeform\Services\LifeformService;
use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform research queue: own queue per planet, parallel to the normal research queue, the lifeform building queue
 * and other planets' lifeform research. Time L * base * factor^L / economy speed.
 */
class LifeformResearchQueueTest extends IsolatedAccountTestCase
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

    /**
     * @return array<string, array{int, int, int, int}>
     */
    public static function timeProvider(): array
    {
        return [
            // [research id, level, economy speed, seconds]
            'depth sounding 1' => [12207, 1, 8, 812],
            'depth sounding 10' => [12207, 10, 8, 86161],
            'depth sounding 20' => [12207, 20, 1, 19004963],
            'catalyser 1' => [13201, 1, 8, 162],
            'catalyser 10' => [13201, 10, 8, 17232],
            'catalyser 20' => [13201, 20, 8, 475124],
            'collector enhancement 10' => [12218, 10, 1, 3181801],
        ];
    }

    #[DataProvider('timeProvider')]
    public function testResearchTime(int $objectId, int $level, int $speed, int $expected): void
    {
        resolve(SettingsService::class)->set('economy_speed', $speed);
        // The research lab and robotics do not shorten lifeform research.
        $this->planetSetObjectLevel('research_lab', 12);
        $this->planetSetObjectLevel('robot_factory', 10);

        $this->assertSame($expected, resolve(LifeformService::class)->getResearchTime($this->planetService, $objectId, $level));
    }

    public function testRunsInParallelWithEveryOtherQueue(): void
    {
        // Normal research and a lifeform building are in progress on the same planet.
        $this->planetSetObjectLevel('research_lab', 1);
        resolve(ResearchQueueService::class)->add(resolve(PlayerService::class, ['player_id' => $this->currentUserId]), $this->planetService, ObjectService::getObjectByMachineName('energy_technology')->id);
        $this->queue->add($this->planetService, 12101);

        $this->queue->add($this->planetService, 12201);

        $research = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Research);
        $this->assertNotNull($research);
        $this->assertSame(12201, $research->object_id);
        $this->assertSame(10000.0, $research->metal);
        $this->assertNotNull($this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Building));
        $this->assertSame(1, ResearchQueue::where('planet_id', $this->planetService->getPlanetId())->where('building', 1)->count());

        // The second planet researches the same technology at the same time.
        $this->assertNotNull($this->secondPlanetService);
        $this->secondPlanetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->secondPlanetService->addResources(new Resources(1000000, 1000000, 1000000, 0));
        $this->queue->add($this->secondPlanetService, 12201);
        $this->assertNotNull($this->queue->getCurrentItem($this->secondPlanetService, LifeformQueueKind::Research));
    }

    public function testFinishedResearchSetsTheLevelOnThatPlanet(): void
    {
        $this->queue->add($this->planetService, 12207);
        $item = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Research);
        $this->assertNotNull($item);
        $this->assertSame(812, $item->time_duration);

        $this->travel(813)->seconds();
        $this->planetService->update();

        $this->assertSame(1, $this->planetService->getLifeformLevel(12207));
        $this->assertNotNull($this->secondPlanetService);
        $this->assertSame(0, $this->secondPlanetService->getLifeformLevel(12207));
    }

    public function testOnlyResearchInAnActiveSlotCanBeQueued(): void
    {
        $this->expectException(Exception::class);
        $this->queue->add($this->planetService, 13201);
    }

    public function testPickedResearchOfAnotherSpeciesCanBeQueued(): void
    {
        resolve(LifeformService::class)->placeResearch($this->planetService, 1, 13201);

        $this->queue->add($this->planetService, 13201);

        $this->assertNotNull($this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Research));
    }

    public function testQueuedResearchCannotBeSwappedOut(): void
    {
        $this->queue->add($this->planetService, 12201);

        $this->expectException(Exception::class);
        resolve(LifeformService::class)->placeResearch($this->planetService, 1, 13201);
    }

    /**
     * Lifeform research has "+5" only: one research queue entry for five levels, summed price and research time,
     * level +5 when it ends; the building queue stays free. A "+10" request adds a single level.
     */
    public function testResearchFiveLevelsOnly(): void
    {
        $cost = $this->queue->getLevelsCost($this->planetService, 12201, 5);
        $this->assertGreaterThan($this->queue->getLevelsCost($this->planetService, 12201, 1)['duration'], $cost['duration']);

        $this->get('/lifeform/research')->assertStatus(200)->assertSee('data-levels="5"', false)->assertDontSee('data-levels="10"', false);
        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 12201, 'levels' => 5, 'return' => 'research'])
            ->assertSessionMissing('error');
        $item = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Research);
        $this->assertNotNull($item);
        $this->assertSame(5, $item->object_level_target);
        $this->assertSame($cost['duration'], $item->time_duration);
        $this->assertNull($this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Building));

        $this->travel($cost['duration'] + 1)->seconds();
        $this->get('/lifeform/research')->assertStatus(200);
        $this->planetService->reloadPlanet();
        $this->assertSame(5, $this->planetService->getLifeformLevel(12201));

        // "+10" is not offered for research: the request adds one level.
        $this->post('/lifeform/add-buildrequest', ['_token' => csrf_token(), 'object_id' => 12201, 'levels' => 10, 'return' => 'research'])
            ->assertSessionMissing('error');
        $item = $this->queue->getCurrentItem($this->planetService, LifeformQueueKind::Research);
        $this->assertNotNull($item);
        $this->assertSame(6, $item->object_level_target);
    }
}
