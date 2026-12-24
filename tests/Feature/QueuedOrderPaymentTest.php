<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\BuildingQueue;
use OGame\Models\ResearchQueue;
use OGame\Services\BuildingQueueService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use Tests\IsolatedAccountTestCase;

/**
 * An order that waited in a queue is paid with what the planet had when the order before it ended: production up to
 * that moment counts, also while the player was away, and what came in later does not.
 */
class QueuedOrderPaymentTest extends IsolatedAccountTestCase
{
    private const int HOUR = 3600;

    private int $start;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Date::create(2030, 1, 15, 12, 0, 0, 'UTC'));
        $this->start = (int)Date::now()->timestamp;
        foreach ([$this->planetService, $this->second()] as $planet) {
            $this->store($planet, [
                'metal' => 100000, 'crystal' => 100000, 'deuterium' => 100000,
                'metal_max' => 10000000, 'crystal_max' => 10000000, 'deuterium_max' => 10000000,
                'metal_store' => 12, 'crystal_store' => 12, 'deuterium_store' => 12,
                'metal_production' => 0, 'crystal_production' => 0, 'deuterium_production' => 0,
                'metal_mine' => 20, 'research_lab' => 1, 'time_last_update' => $this->start,
            ]);
        }
        $this->playerSetResearchLevel('computer_technology', 8);
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    private function second(): PlanetService
    {
        $this->assertNotNull($this->secondPlanetService);

        return $this->secondPlanetService;
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        return $player;
    }

    /**
     * @param array<string, int> $values
     */
    private function store(PlanetService $planet, array $values): void
    {
        DB::table('planets')->where('id', $planet->getPlanetId())->update($values);
        $planet->reloadPlanet();
    }

    private function id(string $machine_name): int
    {
        return ObjectService::getObjectByMachineName($machine_name)->id;
    }

    private function build(string $machine_name): BuildingQueue
    {
        resolve(BuildingQueueService::class)->add($this->planetService, $this->id($machine_name));

        return BuildingQueue::where('planet_id', $this->planetService->getPlanetId())->orderByDesc('id')->firstOrFail();
    }

    private function research(PlanetService $planet, string $machine_name): ResearchQueue
    {
        resolve(ResearchQueueService::class)->add($this->player(), $planet, $this->id($machine_name));

        return ResearchQueue::where('planet_id', $planet->getPlanetId())->orderByDesc('id')->firstOrFail();
    }

    private function endsAfter(BuildingQueue|ResearchQueue $order, int $seconds): void
    {
        $this->assertSame(1, (int)$order->building);
        $order->time_end = $this->start + $seconds;
        $order->time_duration = $seconds;
        $order->save();
    }

    private function comeBackAfter(int $seconds): void
    {
        $this->travelTo(Date::createFromTimestamp($this->start + $seconds));
        $this->get('/overview')->assertStatus(200);
    }

    private function assertStarted(BuildingQueue|ResearchQueue $order, int $seconds): void
    {
        $order->refresh();
        $this->assertSame(0, (int)$order->canceled, 'The order was canceled.');
        $this->assertSame($this->start + $seconds, (int)$order->time_start);
    }

    public function testBuildingIsPaidWithProductionUntilThePreviousOneEnded(): void
    {
        $this->endsAfter($this->build('robot_factory'), self::HOUR);
        // Level 21 costs about 200,000 metal.
        $mine = $this->build('metal_mine');
        $this->store($this->planetService, ['metal_production' => 150000]);

        $this->comeBackAfter(8 * self::HOUR);
        $this->assertStarted($mine, self::HOUR);
        $this->assertGreaterThan(190000, (int)$mine->metal);
    }

    public function testBuildingIsNotPaidWithLaterProduction(): void
    {
        $this->endsAfter($this->build('robot_factory'), self::HOUR);
        $mine = $this->build('metal_mine');
        $next = $this->build('crystal_mine');
        $this->store($this->planetService, ['metal_production' => 50000, 'crystal_production' => 50000]);

        $this->comeBackAfter(8 * self::HOUR);
        $this->assertSame(1, (int)$mine->refresh()->canceled);
        // The one behind it takes its place at once, not only when the player is back.
        $this->assertStarted($next, self::HOUR);
    }

    public function testResearchIsPaidWithProductionUntilThePreviousOneEnded(): void
    {
        $this->endsAfter($this->research($this->planetService, 'energy_technology'), self::HOUR);
        // Level 9 costs 102,400 crystal and 153,600 deuterium.
        $computer = $this->research($this->planetService, 'computer_technology');
        $this->store($this->planetService, ['crystal_production' => 100000, 'deuterium_production' => 100000]);

        $this->comeBackAfter(8 * self::HOUR);
        $this->assertStarted($computer, self::HOUR);
        $this->assertSame([102400, 153600], [(int)$computer->crystal, (int)$computer->deuterium]);
    }

    public function testResearchIsNotPaidWithLaterProduction(): void
    {
        $this->endsAfter($this->research($this->planetService, 'energy_technology'), self::HOUR);
        $computer = $this->research($this->planetService, 'computer_technology');
        $next = $this->research($this->planetService, 'energy_technology');
        $this->store($this->planetService, ['crystal_production' => 20000, 'deuterium_production' => 20000]);

        $this->comeBackAfter(8 * self::HOUR);
        $this->assertSame(1, (int)$computer->refresh()->canceled);
        $this->assertStarted($next, self::HOUR);
    }

    public function testResearchOnAnotherPlanetIsPaidWithItsProduction(): void
    {
        $this->endsAfter($this->research($this->planetService, 'energy_technology'), self::HOUR);
        $computer = $this->research($this->second(), 'computer_technology');
        $this->store($this->second(), ['crystal_production' => 100000, 'deuterium_production' => 100000]);

        $this->comeBackAfter(8 * self::HOUR);
        $this->assertStarted($computer, self::HOUR);
        $this->second()->reloadPlanet();
        $this->assertEqualsWithDelta(200000 - 153600, $this->second()->deuterium()->get(), 1);
    }

    /**
     * Buildings that ended before the research come first: with the resources of their time, and their successor pays
     * before the next research does.
     */
    public function testBuildingsThatEndedEarlierArePaidBeforeTheResearch(): void
    {
        $this->endsAfter($this->research($this->planetService, 'energy_technology'), 2 * self::HOUR);
        $computer = $this->research($this->planetService, 'computer_technology');
        $this->endsAfter($this->build('robot_factory'), self::HOUR);
        $mine = $this->build('metal_mine');
        $this->store($this->planetService, ['metal_production' => 150000, 'crystal_production' => 100000, 'deuterium_production' => 100000]);

        $this->comeBackAfter(8 * self::HOUR);
        $this->assertStarted($mine, self::HOUR);
        $this->assertStarted($computer, 2 * self::HOUR);
    }

    /**
     * Another player's fleet can bring a planet up to date before its owner is back.
     */
    public function testPlanetUpdatedInTheMeantime(): void
    {
        $this->endsAfter($this->research($this->planetService, 'energy_technology'), self::HOUR);
        $computer = $this->research($this->planetService, 'computer_technology');
        $next = $this->research($this->planetService, 'energy_technology');
        $this->store($this->planetService, ['crystal_production' => 20000, 'deuterium_production' => 20000]);
        $this->travelTo(Date::createFromTimestamp($this->start + 6 * self::HOUR));
        resolve(PlanetServiceFactory::class)->make($this->planetService->getPlanetId(), true)?->update();
        // The update counts with the production of the mines from now on.
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update(['crystal_production' => 20000, 'deuterium_production' => 20000]);

        $this->comeBackAfter(8 * self::HOUR);
        // After one hour it was not enough, after six it was: too late.
        $this->assertSame(1, (int)$computer->refresh()->canceled);
        $this->assertStarted($next, self::HOUR);
    }

    /**
     * A full storage stopped the production, so what the mines would have made since says nothing about the past.
     */
    public function testFullStorageDoesNotCancelAnOrder(): void
    {
        $this->endsAfter($this->research($this->planetService, 'energy_technology'), self::HOUR);
        $computer = $this->research($this->planetService, 'computer_technology');
        $full = ['crystal' => 20000000, 'deuterium' => 20000000, 'crystal_production' => 10000000, 'deuterium_production' => 10000000];
        $this->store($this->planetService, $full);
        $this->travelTo(Date::createFromTimestamp($this->start + 6 * self::HOUR));
        resolve(PlanetServiceFactory::class)->make($this->planetService->getPlanetId(), true)?->update();
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update(['crystal_production' => 10000000, 'deuterium_production' => 10000000]);

        $this->comeBackAfter(8 * self::HOUR);
        $this->assertStarted($computer, self::HOUR);
    }

    public function testPlanetUpdatedInTheMeantimeDoesNotDelayWhatWasAffordable(): void
    {
        $this->endsAfter($this->research($this->planetService, 'energy_technology'), self::HOUR);
        $computer = $this->research($this->planetService, 'computer_technology');
        $this->store($this->planetService, ['crystal' => 500000, 'deuterium' => 500000, 'crystal_production' => 20000, 'deuterium_production' => 20000]);
        $this->travelTo(Date::createFromTimestamp($this->start + 6 * self::HOUR));
        resolve(PlanetServiceFactory::class)->make($this->planetService->getPlanetId(), true)?->update();

        $this->comeBackAfter(8 * self::HOUR);
        $this->assertStarted($computer, self::HOUR);
    }

    /**
     * Canceling the running research starts the next one now, with what its planet has now.
     */
    public function testNextResearchAfterACancelIsPaidWithTheProductionUntilNow(): void
    {
        $running = $this->research($this->planetService, 'energy_technology');
        $this->endsAfter($running, 10 * self::HOUR);
        $computer = $this->research($this->second(), 'computer_technology');
        $this->store($this->second(), ['crystal_production' => 20000, 'deuterium_production' => 20000]);

        $this->comeBackAfter(5 * self::HOUR);
        $this->post('/research/cancel-buildrequest', ['_token' => csrf_token(), 'technologyId' => $running->object_id, 'listId' => $running->id])->assertStatus(200);
        $this->assertSame(1, (int)$running->refresh()->canceled);
        $this->assertStarted($computer, 5 * self::HOUR);
    }

    /**
     * The planets are locked before the player when research is due, because one of them pays for the next one.
     */
    public function testPlanetsAreLockedBeforeThePlayer(): void
    {
        $this->endsAfter($this->research($this->planetService, 'energy_technology'), self::HOUR);
        $this->travelTo(Date::createFromTimestamp($this->start + 2 * self::HOUR));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->player()->update();
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'for update')));
        DB::disableQueryLog();

        $this->assertStringContainsString('from `planets`', $locks[0]);
        $this->assertStringContainsString('from `users`', $locks[1]);
    }
}
