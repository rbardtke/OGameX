<?php

namespace Tests\Feature;

use Closure;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Http\Controllers\MerchantController;
use OGame\Models\BuildingQueue;
use OGame\Models\UnitQueue;
use OGame\Models\User;
use OGame\Models\UserDirectiveTask;
use OGame\Services\BuildingQueueService;
use OGame\Services\DirectiveService;
use OGame\Services\HalvingService;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use Tests\IsolatedAccountTestCase;

/**
 * What another request spends after this one loaded the planet stays spent when this one adds something to it.
 */
class ConcurrentSpendingTest extends IsolatedAccountTestCase
{
    private const string METAL_PACKAGE = '859d82d316b83848f7365d21949b3e1e63c7841f';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Date::create(2030, 1, 15, 12, 0, 0, 'UTC'));
        $this->store([
            'metal' => 100000, 'crystal' => 100000, 'deuterium' => 100000,
            'metal_max' => 10000000, 'crystal_max' => 10000000, 'deuterium_max' => 10000000,
            'metal_production' => 0, 'crystal_production' => 0, 'deuterium_production' => 0,
            'time_last_update' => (int)Date::now()->timestamp,
        ]);
        $this->planet()->reloadPlanet();
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        return $player;
    }

    private function planet(): PlanetService
    {
        return $this->player()->planets->current();
    }

    /**
     * Write to the planet row as another request would: the loaded planet does not notice.
     *
     * @param array<string, int> $values
     */
    private function store(array $values): void
    {
        DB::table('planets')->where('id', $this->planet()->getPlanetId())->update($values);
    }

    private function stored(string $column): int
    {
        return (int)DB::table('planets')->where('id', $this->planet()->getPlanetId())->value($column);
    }

    public function testCancelledBuildingPaysBackOnlyItsPrice(): void
    {
        $queue = resolve(BuildingQueueService::class);
        $queue->add($this->planet(), ObjectService::getObjectByMachineName('metal_mine')->id);
        $item = BuildingQueue::where('planet_id', $this->planet()->getPlanetId())->where('building', 1)->firstOrFail();

        $this->store(['metal' => 10]);
        $queue->cancel($this->planet(), $item->id, $item->object_id);
        $this->assertSame(10 + (int)$item->metal, $this->stored('metal'));

        // A later save of the same planet does not write the old amount either.
        $this->planet()->save();
        $this->assertSame(10 + (int)$item->metal, $this->stored('metal'));

        // Cancelled once only.
        $queue->cancel($this->planet(), $item->id, $item->object_id);
        $this->assertSame(10 + (int)$item->metal, $this->stored('metal'));
    }

    public function testCancelledResearchPaysBackOnlyItsPrice(): void
    {
        $this->store(['research_lab' => 1]);
        $this->planet()->reloadPlanet();
        $queue = resolve(ResearchQueueService::class);
        $queue->add($this->player(), $this->planet(), ObjectService::getObjectByMachineName('energy_technology')->id);
        $item = DB::table('research_queues')->where('planet_id', $this->planet()->getPlanetId())->where('building', 1)->first();
        $this->assertNotNull($item);
        $this->assertGreaterThan(0, (int)$item->crystal);

        $this->store(['crystal' => 10]);
        $queue->cancel($this->player(), $item->id, $item->object_id);
        $this->assertSame(10 + (int)$item->crystal, $this->stored('crystal'));
    }

    public function testDirectiveRewardIsAddedToWhatIsLeft(): void
    {
        $settings = resolve(SettingsService::class);
        $settings->set('directives_enabled', 1);
        $settings->set('directives_scale_economy', 0);
        $task = 5002;
        $directives = resolve(DirectiveService::class);
        $row = new UserDirectiveTask();
        $row->user_id = $this->currentUserId;
        $row->task_id = $task;
        $row->done_actions = range(0, 9);
        $row->save();

        $this->store(['metal' => 10, 'crystal' => 10, 'deuterium' => 10]);
        $reward = $directives->collectTask($this->player(), $task);
        $this->assertGreaterThan(0, ($reward['metal'] ?? 0) + ($reward['crystal'] ?? 0) + ($reward['deuterium'] ?? 0));
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            $this->assertSame(10 + ($reward[$resource] ?? 0), $this->stored($resource));
        }
    }

    public function testResourcePackageIsAddedToWhatIsLeft(): void
    {
        $this->store(['metal_mine' => 20, 'metal_store' => 10, 'metal_production' => 1000]);
        $this->planet()->reloadPlanet();
        resolve(ItemService::class)->add($this->currentUserId, self::METAL_PACKAGE, 1);
        $package = (int)resolve(ItemActivationService::class)->packageResources($this->player(), self::METAL_PACKAGE)->metal->get();
        $this->assertGreaterThan(0, $package);

        $this->store(['metal' => 10]);
        resolve(ItemActivationService::class)->activate($this->player(), $this->planet(), self::METAL_PACKAGE);
        $this->assertSame(10 + $package, $this->stored('metal'));
    }

    /**
     * The trade is planned with what the planet has now, and one merchant serves one trade.
     */
    public function testTradeUsesWhatIsLeft(): void
    {
        $key = 'active_merchant_' . $this->currentUserId;
        cache()->put($key, ['type' => 'metal', 'trade_rates' => ['receive' => ['crystal' => ['rate' => 2.0], 'deuterium' => ['rate' => 1.0]]]]);
        $trade = fn () => resolve(MerchantController::class)->executeTrade(Request::create('/merchant/trade', 'POST', [
            'give_resource' => 'metal', 'receive_resources' => ['crystal' => 1000], 'give_amount' => 100000,
        ]), $this->player());

        $this->store(['crystal' => 10]);
        $this->assertTrue($trade()->getData(true)['success']);
        $this->assertSame(1010, $this->stored('crystal'));
        $this->assertFalse($trade()->getData(true)['success']);
        $this->assertSame(1010, $this->stored('crystal'));
    }

    public function testScrappedShipsMustStillBeThere(): void
    {
        $this->store(['light_fighter' => 100]);
        $this->planet()->reloadPlanet();
        $scrap = fn (int $amount) => resolve(MerchantController::class)->scrapExecute(Request::create('/merchant/scrap/execute', 'POST', [
            'items' => [ObjectService::getObjectByMachineName('light_fighter')->id => $amount], 'confirmed' => true,
        ]), $this->player());

        // 60 of them left with a fleet, and the metal was spent.
        $this->store(['light_fighter' => 40, 'metal' => 10]);
        $this->assertFalse($scrap(100)->getData(true)['success']);
        $this->assertSame(40, $this->stored('light_fighter'));

        $result = $scrap(40)->getData(true);
        $this->assertTrue($result['success']);
        $this->assertSame(0, $this->stored('light_fighter'));
        $this->assertSame(10 + $result['returned']['metal'], $this->stored('metal'));
    }

    /**
     * Ships that were taken away are stored again when they come back in the same request.
     */
    public function testRemovedShipsCanBeAddedAgain(): void
    {
        $planet = $this->planet();
        $planet->addUnit('deathstar', 1);
        $planet->removeUnit('deathstar', 1);
        $this->assertSame(0, $this->stored('deathstar'));
        $planet->addUnit('deathstar', 1);
        $this->assertSame(1, $this->stored('deathstar'));

        $ships = new UnitCollection();
        $ships->addUnit(ObjectService::getUnitObjectByMachineName('deathstar'), 1);
        $planet->removeUnits($ships, true);
        $this->assertSame(0, $this->stored('deathstar'));
        // Ships another request added stay when this planet is saved for something else.
        $this->store(['deathstar' => 5]);
        $planet->save();
        $this->assertSame(5, $this->stored('deathstar'));

        $planet->reloadPlanet();
        $planet->removeUnits($ships, true);
        $planet->addUnits($ships);
        $this->assertSame(5, $this->stored('deathstar'));
    }

    public function testHalvedOrderAddsToTheShipsLeft(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 1000000;
        $user->save();
        $this->store(['light_fighter' => 1000]);
        $this->planet()->reloadPlanet();
        $order = $this->order((int)Date::now()->timestamp - 100);

        $this->store(['light_fighter' => 0]);
        resolve(HalvingService::class)->halveUnit($user, $order->id, $this->planet());
        // Half of the 2,000 seconds at 2 seconds each.
        $this->assertSame(500, $this->stored('light_fighter'));
    }

    /**
     * An order that waits behind another one can't be shortened: the orders behind it would start early.
     */
    public function testWaitingOrderCannotBeShortened(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 1000000;
        $user->save();
        $running = $this->order((int)Date::now()->timestamp - 100);
        $waiting = $this->order((int)$running->time_end);
        $last = $this->order((int)$waiting->time_end);

        foreach (['halveUnit', 'completeUnit'] as $method) {
            try {
                resolve(HalvingService::class)->{$method}($user, $waiting->id, $this->planet());
                $this->fail($method . ' accepted an order that has not started.');
            } catch (Exception $e) {
                $this->assertSame('Queue item has not started yet', $e->getMessage());
            }
        }
        $this->assertSame((int)$last->time_start, (int)$last->refresh()->time_start);
        $this->assertSame(1000000, (int)$user->refresh()->dark_matter);
    }

    private function order(int $start): UnitQueue
    {
        $order = new UnitQueue();
        $order->planet_id = $this->planet()->getPlanetId();
        $order->object_id = ObjectService::getObjectByMachineName('light_fighter')->id;
        $order->object_amount = 1000;
        $order->time_duration = 2000;
        $order->time_start = $start;
        $order->time_end = $start + 2000;
        $order->time_progress = 0;
        $order->object_amount_progress = 0;
        $order->metal = 0;
        $order->crystal = 0;
        $order->deuterium = 0;
        $order->processed = 0;
        $order->save();

        return $order;
    }

    /**
     * Orders given at the same moment wait for each other: the lock comes before the queue is read.
     */
    public function testQueuesAreReadUnderTheLock(): void
    {
        $this->store(['research_lab' => 1, 'shipyard' => 1, 'robot_factory' => 2]);
        $this->planet()->reloadPlanet();
        $id = fn (string $name): int => ObjectService::getObjectByMachineName($name)->id;

        $this->assertLockedBefore('planets', 'building_queues', fn () => resolve(BuildingQueueService::class)->add($this->planet(), $id('metal_mine')));
        $this->assertLockedBefore('users', 'research_queues', fn () => resolve(ResearchQueueService::class)->add($this->player(), $this->planet(), $id('energy_technology')));
        $this->assertLockedBefore('planets', 'unit_queues', fn () => resolve(UnitQueueService::class)->add($this->planet(), $id('rocket_launcher'), 1));
    }

    private function assertLockedBefore(string $lockedTable, string $queueTable, Closure $add): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $add();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $lock = $read = null;
        foreach ($queries as $index => $query) {
            if (str_contains($query, "from `{$lockedTable}`") && str_contains($query, 'for update')) {
                $lock ??= $index;
            }
            if (str_contains($query, "from `{$queueTable}`")) {
                $read ??= $index;
            }
        }
        $this->assertNotNull($lock, "No lock on {$lockedTable}.");
        $this->assertNotNull($read, "{$queueTable} was not read.");
        $this->assertLessThan($read, $lock, "{$queueTable} was read before {$lockedTable} was locked.");
        $this->assertDatabaseHas($queueTable, ['planet_id' => $this->planet()->getPlanetId()]);
    }

    /**
     * Graviton Technology costs nothing but the energy the planet must have.
     */
    public function testEnergyIsNeededToStart(): void
    {
        $this->store(['research_lab' => 12, 'energy_max' => 1000]);
        $this->planet()->reloadPlanet();
        $graviton = ObjectService::getObjectByMachineName('graviton_technology')->id;
        $running = fn (): bool => DB::table('research_queues')->where('object_id', $graviton)->where('planet_id', $this->planet()->getPlanetId())
            ->where('building', 1)->where('canceled', 0)->exists();

        resolve(ResearchQueueService::class)->add($this->player(), $this->planet(), $graviton);
        $this->assertFalse($running());

        $this->store(['energy_max' => 300000]);
        $this->planet()->reloadPlanet();
        resolve(ResearchQueueService::class)->add($this->player(), $this->planet(), $graviton);
        $this->assertTrue($running());
    }
}
