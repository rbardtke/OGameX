<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\Officer;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use OGame\Models\UniverseRewardProgress;
use OGame\Models\User;
use OGame\Services\DarkMatterService;
use OGame\Services\HalvingService;
use OGame\Services\ItemPurchaseService;
use OGame\Services\ItemService;
use OGame\Services\SettingsService;
use OGame\Services\UniverseRewardsService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * Universe Rewards: tasks give Tritium, ranks are picked once, the Commanding Staff adds Tritium and extra rewards.
 */
class UniverseRewardsTest extends IsolatedAccountTestCase
{
    private const string KRAKEN_GOLD = '929d5e15709cc51a4500de4499e19763c879f7f7';
    private const string COMPLETE_RESOURCE_PACKAGE_EVENT = '4760ab92b523487d064790b0b230b1d64b08096e';

    protected function setUp(): void
    {
        parent::setUp();
        $this->service()->saveConfig([
            'start' => (int)Date::now()->timestamp - 3600,
            'end' => null,
            'staff_bonus' => 20,
            'tiers' => UniverseRewardsService::DEFAULT_TIERS,
            'days' => [],
        ]);
    }

    protected function tearDown(): void
    {
        $this->service()->reset();
        parent::tearDown();
    }

    private function service(): UniverseRewardsService
    {
        return resolve(UniverseRewardsService::class);
    }

    private function setStaff(bool $active): void
    {
        $user = User::findOrFail($this->currentUserId);
        foreach (Officer::cases() as $officer) {
            $user->{$officer->expiryColumn()} = $active ? Date::now()->addDays(7) : null;
        }
        $user->save();
    }

    /**
     * Visiting the highscore completes that task once; with the Commanding Staff a task pays 20% more.
     */
    public function testTasksPayTritium(): void
    {
        $this->setStaff(false);
        $this->get('/highscore')->assertStatus(200);
        $this->get('/highscore')->assertStatus(200);
        $this->assertSame(100, $this->service()->progress($this->currentUserId)->tritium);

        $this->setStaff(true);
        $this->service()->record($this->currentUserId, 'send_message');
        $this->assertSame(220, $this->service()->progress($this->currentUserId)->tritium);

        // Counted tasks need their target and amount.
        $this->service()->record($this->currentUserId, 'build_ships', 'light_fighter', 5000);
        $this->service()->record($this->currentUserId, 'build_ships', 'espionage_probe', 1000);
        $progress = $this->service()->progress($this->currentUserId);
        $this->assertSame(220, $progress->tritium);
        $this->assertSame(1000, $progress->tasks['d1t0']['progress'] ?? null);
        $this->service()->record($this->currentUserId, 'build_ships', 'espionage_probe', 500);
        $this->assertSame(340, $this->service()->progress($this->currentUserId)->tritium);

        $tasks = $this->get('/universe-rewards/tasks')->assertStatus(200)->json('content.rewards');
        $this->assertStringContainsString('You have 340', $tasks);
        $this->assertStringContainsString('Build&nbsp;1337x&nbsp;Espionage Probe in the Shipyard', $tasks);
        $this->assertStringContainsString('task_done.png', $tasks);
    }

    /**
     * A rank is picked once its Tritium is reached; one reward of the choice, plus the additional rewards with the
     * Commanding Staff (an officer, Dark Matter, a time-limited item).
     */
    public function testClaimRanks(): void
    {
        $this->setStaff(true);
        $items = resolve(ItemService::class);
        $user = User::findOrFail($this->currentUserId);
        $darkMatter = (int)$user->dark_matter;

        $response = $this->post('/universe-rewards/submit', ['selectedTier' => 1, 'selectedReward' => 0]);
        $this->assertSame('failure', json_decode((string)$response->getContent(), true)['status']);

        UniverseRewardProgress::query()->where('user_id', $this->currentUserId)->update(['tritium' => 2500]);
        $this->service()->progress($this->currentUserId)->update(['tritium' => 2500]);

        $this->get('/universe-rewards/rewards?tier=1')->assertStatus(200)->assertJsonPath('target', 'rewards');
        $data = json_decode((string)$this->post('/universe-rewards/submit', ['selectedTier' => 1, 'selectedReward' => 0])->getContent(), true);
        $this->assertSame('success', $data['status']);
        $this->assertTrue($data['allOfficers']);
        $this->assertSame(3, $items->count($this->currentUserId, self::KRAKEN_GOLD));
        $user->refresh();
        $this->assertSame($darkMatter + 14000, (int)$user->dark_matter);
        $this->assertGreaterThan(Date::now()->addDays(9)->timestamp, $user->officer_geologist_until?->timestamp);

        // Once per rank.
        $again = json_decode((string)$this->post('/universe-rewards/submit', ['selectedTier' => 1, 'selectedReward' => 1])->getContent(), true);
        $this->assertSame('failure', $again['status']);

        // Rank 2 without the Commanding Staff: no additional rewards.
        $this->setStaff(false);
        $data = json_decode((string)$this->post('/universe-rewards/submit', ['selectedTier' => 2, 'selectedReward' => 0])->getContent(), true);
        $this->assertSame('success', $data['status']);
        $this->assertFalse($data['allOfficers']);
        $this->assertSame(0, $items->count($this->currentUserId, self::COMPLETE_RESOURCE_PACKAGE_EVENT));
    }

    /**
     * An event started after a reset is a new one: nobody keeps Tritium, tasks or ranks of an earlier event. That also
     * holds when the stored setup, and the event number with it, is gone.
     */
    public function testEventAfterResetStartsWithFreshProgress(): void
    {
        $start = (int)Date::now()->timestamp - 3600;
        $events = [];
        foreach ([fn () => $this->service()->reset(), fn () => resolve(SettingsService::class)->set('universe_rewards', ''), fn () => null] as $i => $clear) {
            $progress = $this->service()->progress($this->currentUserId);
            $this->assertSame(0, $progress->tritium);
            $progress->update(['tritium' => 2500, 'claimed' => [1 => ['reward' => 0, 'staff' => false]]]);
            $events[] = $progress->event_id;

            $clear();
            $this->app->forgetInstance(UniverseRewardsService::class);
            $this->service()->saveConfig(['start' => $start + $i + 1, 'tiers' => UniverseRewardsService::DEFAULT_TIERS]);
        }
        $events[] = $this->service()->config()['event_id'];
        $this->assertSame($events, array_values(array_unique($events)));
    }

    /**
     * Time-limited items count until they expire and are used before permanent ones.
     */
    public function testTimeLimitedItems(): void
    {
        $items = resolve(ItemService::class);
        $items->add($this->currentUserId, self::KRAKEN_GOLD, 1);
        $items->add($this->currentUserId, self::KRAKEN_GOLD, 2, (int)Date::now()->timestamp + 86400);
        $this->assertSame(3, $items->count($this->currentUserId, self::KRAKEN_GOLD));
        $this->assertSame(2, $items->timeLimited($this->currentUserId)[self::KRAKEN_GOLD]['amount']);
        $this->get('/shop')->assertSeeHtml('Time-Limited Items (2)')->assertSeeHtml('all (3)')->assertSeeHtml('data-key="' . self::KRAKEN_GOLD . '-tl"');

        $this->assertTrue($items->takeOne($this->currentUserId, self::KRAKEN_GOLD));
        $this->assertSame(1, $items->timeLimited($this->currentUserId)[self::KRAKEN_GOLD]['amount']);

        $this->travel(2)->days();
        $this->assertSame(1, $items->count($this->currentUserId, self::KRAKEN_GOLD));
        $this->assertArrayNotHasKey(self::KRAKEN_GOLD, $items->timeLimited($this->currentUserId));
    }

    /**
     * The page, the admin page and the menu entry answer while the event runs; the admin saves the setup.
     */
    public function testPages(): void
    {
        $this->get('/universe-rewards')->assertStatus(200)->assertSee('Welcome to Universe Rewards')->assertSee('Rank 7');
        $this->get('/overview')->assertSeeHtml(route('universerewards.index'));

        User::findOrFail($this->currentUserId)->assignRole('admin');
        $this->get('/admin/universe-rewards')->assertStatus(200)->assertSeeHtml('name="tiers[0][threshold]"');
        $this->post('/admin/universe-rewards', [
            'start' => Date::now()->subHour()->format('Y-m-d\TH:i'),
            'staff_bonus' => 25,
            'tiers' => [['threshold' => 500, 'rewards' => [['reward' => 'dark_matter:', 'amount' => 1000, 'days' => '']], 'staff' => []]],
            'days' => [1 => [['type' => 'view_highscore', 'target' => '', 'amount' => 1, 'tritium' => 50]]],
        ])->assertRedirect(route('admin.universerewards.index'));
        $config = $this->service()->config();
        $this->assertSame(25, $config['staff_bonus']);
        $this->assertSame(500, $config['tiers'][0]['threshold']);
        $this->assertSame('dark_matter', $config['tiers'][0]['rewards'][0]['kind']);
        $this->assertSame('view_highscore', $config['days'][1][0]['type']);
    }

    /**
     * Day 2 has live's day-2 tasks: defence orders, opening the inventory and Speed Freak count; the page shows them.
     */
    public function testDayTwoTasks(): void
    {
        $this->setStaff(false);
        $this->service()->saveConfig([
            'start' => (int)Date::now()->timestamp - 86400 - 3600,
            'end' => null,
            'staff_bonus' => 20,
            'tiers' => UniverseRewardsService::DEFAULT_TIERS,
            'days' => [],
        ]);
        $this->assertSame(2, $this->service()->day());

        $this->service()->record($this->currentUserId, 'build_defense', 'rocket_launcher', 1337);
        $this->assertSame(100, $this->service()->progress($this->currentUserId)->tritium);

        $this->post(route('shop.inventoryopened'), ['_token' => csrf_token()])->assertOk();
        $this->assertSame(200, $this->service()->progress($this->currentUserId)->tritium);

        // Any building counts for day 2's Architect.
        $this->service()->record($this->currentUserId, 'start_building', 'metal_mine');
        $this->assertSame(400, $this->service()->progress($this->currentUserId)->tritium);

        // Speed Freak: a shipyard order finished with Dark Matter after running over a minute.
        $this->planetSetObjectLevel('shipyard', 2);
        $this->playerSetResearchLevel('combustion_drive', 1);
        $this->planetAddResources(new Resources(100_000, 100_000, 0, 0));
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 1_000_000;
        $user->save();
        $this->addShipyardBuildRequest('light_fighter', 20);
        $order = UnitQueue::where('planet_id', $this->currentPlanetId)->latest('id')->firstOrFail();
        // Only an order that was halved before can be finished.
        UnitQueue::whereKey($order->id)->update(['dm_halved' => 1]);
        $this->travel(2)->minutes();
        resolve(HalvingService::class)->completeUnit($user->fresh() ?? $user, $order->id, $this->planetService);
        $this->assertSame(700, $this->service()->progress($this->currentUserId)->tritium);

        // Recruitment: hiring an officer.
        $this->post(route('premium.hire'), ['_token' => csrf_token(), 'officer' => 'technocrat', 'duration' => 'week', 'detail' => 6]);
        $this->assertSame(800, $this->service()->progress($this->currentUserId)->tritium);

        $tasks = $this->get('/universe-rewards/tasks')->assertStatus(200)->json('content.rewards');
        $this->assertStringContainsString('Build&nbsp;1337x&nbsp;Rocket Launcher in Defence', $tasks);
        $this->assertStringContainsString('Build&nbsp;50x&nbsp;Heavy Laser in Defence', $tasks);
        $this->assertStringContainsString('Attack an inactive player', $tasks);
        $this->assertStringContainsString('Purchase something in Recruit Officers', $tasks);
        $this->assertStringContainsString('Begin construction on a building', $tasks);
        $this->assertStringContainsString('Speed Freak', $tasks);
    }

    /**
     * Day 3 has live's day-3 tasks: opening a techtree, logging in (once per day) and expedition hours count.
     */
    public function testDayThreeTasks(): void
    {
        $this->setStaff(false);
        $this->service()->saveConfig([
            'start' => (int)Date::now()->timestamp - 2 * 86400 - 3600,
            'end' => null,
            'staff_bonus' => 20,
            'tiers' => UniverseRewardsService::DEFAULT_TIERS,
            'days' => [],
        ]);
        $this->assertSame(3, $this->service()->day());

        // Any page counts as logging in, once.
        $this->get('/overview')->assertStatus(200);
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(100, $this->service()->progress($this->currentUserId)->tritium);

        // Technology Information: any techtree.
        $this->get('/ajax/techtree?object_id=1&tab=1')->assertStatus(200);
        $this->assertSame(200, $this->service()->progress($this->currentUserId)->tritium);

        // Expedition Frenzy counts expedition hours: 1 of 2, then done.
        $this->service()->record($this->currentUserId, 'expedition_hours', null, 1);
        $this->assertSame(200, $this->service()->progress($this->currentUserId)->tritium);
        $this->service()->record($this->currentUserId, 'expedition_hours', null, 1);
        $this->assertSame(400, $this->service()->progress($this->currentUserId)->tritium);

        $this->service()->record($this->currentUserId, 'build_ships', 'recycler', 20);
        $this->assertSame(500, $this->service()->progress($this->currentUserId)->tritium);

        $tasks = $this->get('/universe-rewards/tasks')->assertStatus(200)->json('content.rewards');
        $this->assertStringContainsString('Technology Information', $tasks);
        $this->assertStringContainsString('Call up any Techtree', $tasks);
        $this->assertStringContainsString('Log into OGame', $tasks);
        $this->assertStringContainsString('Build&nbsp;20x&nbsp;Recycler in the Shipyard', $tasks);
        $this->assertStringContainsString('Complete expeditions for 2 hours in total', $tasks);
    }

    /**
     * Day 4 has live's day-4 tasks: a shop purchase, the Scrap Merchant and metal transported to an own planet count.
     */
    public function testDayFourTasks(): void
    {
        $this->setStaff(false);
        $this->service()->saveConfig([
            'start' => (int)Date::now()->timestamp - 3 * 86400 - 3600,
            'end' => null,
            'staff_bonus' => 20,
            'tiers' => UniverseRewardsService::DEFAULT_TIERS,
            'days' => [],
        ]);
        $this->assertSame(4, $this->service()->day());

        // Shopping Spree: buying any item.
        $items = resolve(ItemService::class);
        $ref = null;
        foreach ($items->refs() as $candidate) {
            if ($items->get($candidate)['price'] !== null) {
                $ref = $candidate;
                break;
            }
        }
        $this->assertNotNull($ref);
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 10_000_000;
        $user->save();
        resolve(ItemPurchaseService::class)->buy($this->currentUserId, $ref);
        $this->assertSame(100, $this->service()->progress($this->currentUserId)->tritium);

        // Visit Scrap Merchant.
        $this->get(route('merchant.scrap'))->assertStatus(200);
        $this->assertSame(300, $this->service()->progress($this->currentUserId)->tritium);

        // Emergency Rations counts metal units: 1,000 of 1,337, then done.
        $this->service()->record($this->currentUserId, 'transport_metal', null, 1000);
        $this->assertSame(300, $this->service()->progress($this->currentUserId)->tritium);
        $this->service()->record($this->currentUserId, 'transport_metal', null, 337);
        $this->assertSame(500, $this->service()->progress($this->currentUserId)->tritium);

        $tasks = $this->get('/universe-rewards/tasks')->assertStatus(200)->json('content.rewards');
        $this->assertStringContainsString('Build&nbsp;1337x&nbsp;Espionage Probe in the Shipyard', $tasks);
        $this->assertStringContainsString('Build&nbsp;200x&nbsp;Light Laser in Defence', $tasks);
        $this->assertStringContainsString('Shopping Spree', $tasks);
        $this->assertStringContainsString('Purchase something in the shop', $tasks);
        $this->assertStringContainsString('Visit the Scrap Merchant', $tasks);
        $this->assertStringContainsString('Transport 1337 units of Metal to one of your planets', $tasks);
    }

    /**
     * Day 5 has live's day-5 tasks: any resources transported to an own planet count for Emergency Rations, and
     * starting an Alliance Depot counts for both Architect tasks.
     */
    public function testDayFiveTasks(): void
    {
        $this->setStaff(false);
        $this->service()->saveConfig([
            'start' => (int)Date::now()->timestamp - 4 * 86400 - 3600,
            'end' => null,
            'staff_bonus' => 20,
            'tiers' => UniverseRewardsService::DEFAULT_TIERS,
            'days' => [],
        ]);
        $this->assertSame(5, $this->service()->day());

        // Emergency Rations: any resources, once.
        $this->service()->record($this->currentUserId, 'transport_resources');
        $this->assertSame(200, $this->service()->progress($this->currentUserId)->tritium);

        // Architect: an Alliance Depot completes the any-building task and the Alliance Depot task.
        $this->service()->record($this->currentUserId, 'start_building', 'alliance_depot');
        $this->assertSame(600, $this->service()->progress($this->currentUserId)->tritium);

        // Visit Scrap Merchant.
        $this->get(route('merchant.scrap'))->assertStatus(200);
        $this->assertSame(800, $this->service()->progress($this->currentUserId)->tritium);

        $tasks = $this->get('/universe-rewards/tasks')->assertStatus(200)->json('content.rewards');
        $this->assertStringContainsString('Send a message in the game', $tasks);
        $this->assertStringContainsString('Build&nbsp;1337x&nbsp;Espionage Probe in the Shipyard', $tasks);
        $this->assertStringContainsString('Begin construction on a building', $tasks);
        $this->assertStringContainsString('Begin construction on: 1x Alliance Depot', $tasks);
        $this->assertStringContainsString('Complete expeditions for 2 hours in total', $tasks);
        $this->assertStringContainsString('Transport any resources to one of your planets', $tasks);
    }

    /**
     * Day 6 has live's day-6 tasks: opening the shop counts, and a Shipyard or Robotics Factory counts for its own
     * Architect task and for the any-building one.
     */
    public function testDaySixTasks(): void
    {
        $this->setStaff(false);
        $this->service()->saveConfig([
            'start' => (int)Date::now()->timestamp - 5 * 86400 - 3600,
            'end' => null,
            'staff_bonus' => 20,
            'tiers' => UniverseRewardsService::DEFAULT_TIERS,
            'days' => [],
        ]);
        $this->assertSame(6, $this->service()->day());

        // Architect: the first building also completes the any-building task, the second only its own.
        $this->service()->record($this->currentUserId, 'start_building', 'shipyard');
        $this->assertSame(400, $this->service()->progress($this->currentUserId)->tritium);
        $this->service()->record($this->currentUserId, 'start_building', 'robot_factory');
        $this->assertSame(600, $this->service()->progress($this->currentUserId)->tritium);

        // Visit Shop: once, and the inventory is a task of its own. Any page completes Log in.
        $this->get('/overview')->assertStatus(200);
        $this->assertSame(700, $this->service()->progress($this->currentUserId)->tritium);
        $this->get(route('shop.index'))->assertStatus(200);
        $this->get(route('shop.index'))->assertStatus(200);
        $this->assertSame(900, $this->service()->progress($this->currentUserId)->tritium);

        $tasks = $this->get('/universe-rewards/tasks')->assertStatus(200)->json('content.rewards');
        $this->assertStringContainsString('Open the inventory', $tasks);
        $this->assertStringContainsString('Log into OGame', $tasks);
        $this->assertStringContainsString('Begin construction on: 1x Shipyard', $tasks);
        $this->assertStringContainsString('Begin construction on: 1x Robotics Factory', $tasks);
        $this->assertStringContainsString('Visit the Shop', $tasks);
        $this->assertStringContainsString('Begin construction on a building', $tasks);
        $this->assertStringContainsString('Transport any resources to one of your planets', $tasks);
    }

    /**
     * The admin can give the event another number of days than live's 7 (1 to 30): the event ends that many days after
     * its start and days past live's known ones repeat day 1.
     */
    public function testVariableNumberOfDays(): void
    {
        $start = (int)Date::now()->timestamp - 8 * 86400 - 3600;
        $this->service()->saveConfig(['start' => $start, 'end' => null, 'day_count' => 10, 'tiers' => UniverseRewardsService::DEFAULT_TIERS, 'days' => [12 => [['type' => 'login', 'amount' => 1, 'tritium' => 100]]]]);
        $this->assertSame(10, $this->service()->dayCount());
        $this->assertSame(9, $this->service()->day());
        $this->assertTrue($this->service()->isActive());
        $this->assertSame($start + 10 * 86400, $this->service()->end());
        $this->assertCount(10, $this->service()->config()['days']);
        $this->assertSame(UniverseRewardsService::DEFAULT_TASKS, $this->service()->config()['days'][9]);

        // Fewer days: the event is over after 3.
        $this->service()->saveConfig(['start' => $start, 'end' => null, 'day_count' => 3, 'tiers' => UniverseRewardsService::DEFAULT_TIERS, 'days' => []]);
        $this->assertSame(3, $this->service()->day());
        $this->assertFalse($this->service()->isActive());

        // Out-of-range counts are clamped; a save without a count keeps the current one.
        $this->service()->saveConfig(['start' => $start, 'day_count' => 99, 'tiers' => [], 'days' => []]);
        $this->assertSame(UniverseRewardsService::MAX_EVENT_DAYS, $this->service()->dayCount());
        $this->service()->saveConfig(['start' => $start, 'tiers' => [], 'days' => []]);
        $this->assertSame(UniverseRewardsService::MAX_EVENT_DAYS, $this->service()->dayCount());

        // The admin form sends the count.
        User::findOrFail($this->currentUserId)->assignRole('admin');
        $this->post('/admin/universe-rewards', ['start' => '', 'day_count' => 5, 'tiers' => [], 'days' => []])->assertRedirect();
        $this->assertSame(5, $this->service()->dayCount());
    }

    /**
     * The page sends all tasks as one field, so the last days of the longest event arrive too; a day whose tasks were
     * all removed stays empty.
     */
    public function testLongEventKeepsTheTasksOfItsLastDays(): void
    {
        User::findOrFail($this->currentUserId)->assignRole('admin');
        $days = array_fill(1, UniverseRewardsService::MAX_EVENT_DAYS, [['type' => 'transport_metal', 'target' => '', 'amount' => '7', 'tritium' => '30']]);
        $days[29] = [];

        $this->post('/admin/universe-rewards', ['start' => '', 'day_count' => '30', 'tiers' => [], 'days_json' => (string)json_encode($days)])
            ->assertRedirect(route('admin.universerewards.index'));

        $saved = $this->service()->config()['days'];
        $this->assertSame([['type' => 'transport_metal', 'target' => null, 'amount' => 7, 'tritium' => 30]], $saved[30]);
        $this->assertSame([], $saved[29]);

        // Reset is a form of its own: it does not come after hundreds of other fields.
        $page = (string)$this->get('/admin/universe-rewards')->assertOk()->assertSee('days_json', false)->getContent();
        $this->assertMatchesRegularExpression('~<form[^>]*id="rewardsResetForm">\s*<input[^>]*name="_token"[^>]*>\s*<input type="hidden" name="reset" value="1">\s*</form>~', $page);
        $this->assertMatchesRegularExpression('~<button type="submit"[^>]*form="rewardsResetForm"~', $page);
    }

    /**
     * The classic page has no option for an item or building of a disabled module, but keeps the one that was set.
     */
    public function testClassicPageKeepsRewardsAndTargetsOfADisabledModule(): void
    {
        $item = 'item:' . str_repeat('ab', 20);
        $this->service()->saveConfig([
            'start' => null,
            'tiers' => [['threshold' => 1, 'rewards' => [['kind' => 'item', 'ref' => str_repeat('ab', 20), 'amount' => 1, 'days' => null]], 'staff' => []]],
            'days' => [1 => [['type' => 'start_building', 'target' => 'building_of_a_module', 'amount' => 1, 'tritium' => 5]]],
        ]);
        User::findOrFail($this->currentUserId)->assignRole('admin');

        $this->get('/admin/universe-rewards')->assertOk()
            ->assertSee('<option value="' . $item . '" selected>', false)
            ->assertSee('<option value="building_of_a_module" selected>', false);
    }

    /**
     * Claiming locks the player before the progress row, as a halving that counts for a task does.
     */
    public function testClaimLocksThePlayerFirst(): void
    {
        $this->service()->progress($this->currentUserId)->update(['tritium' => 2500]);

        DB::enableQueryLog();
        $this->service()->claim(User::findOrFail($this->currentUserId), 1, 0, resolve(ItemService::class), resolve(DarkMatterService::class));
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'for update')));
        DB::disableQueryLog();

        $this->assertStringContainsString('from `users`', $locks[0]);
        $this->assertStringContainsString('from `universe_reward_progress`', $locks[1]);
    }

    /**
     * A task reported inside a transaction is counted when it is committed, and not when it is rolled back: the
     * progress row is never locked while a mission still has to lock the player.
     */
    public function testTaskIsCountedAfterTheTransaction(): void
    {
        $this->setStaff(false);
        try {
            DB::transaction(function (): void {
                $this->service()->track($this->currentUserId, 'view_highscore');
                throw new RuntimeException('The mission failed.');
            });
        } catch (RuntimeException) {
            // Rolled back.
        }
        $this->assertSame(0, $this->service()->progress($this->currentUserId)->tritium);

        DB::transaction(function (): void {
            $this->service()->track($this->currentUserId, 'view_highscore');
            $this->assertSame(0, $this->service()->progress($this->currentUserId)->tritium);
        });
        $this->assertSame(100, $this->service()->progress($this->currentUserId)->tritium);
    }
}
