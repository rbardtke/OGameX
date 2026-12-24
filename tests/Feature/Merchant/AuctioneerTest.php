<?php

namespace Tests\Feature\Merchant;

use DOMDocument;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\GameConstants\AuctionConstants;
use OGame\Models\Auction;
use OGame\Models\AuctionBid;
use OGame\Models\Resources;
use OGame\Services\AuctionService;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * The Auctioneer: hourly auctions from 06:00 to 23:00, bids that add up and are never refunded.
 */
class AuctioneerTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Auction::query()->delete();
        $this->travelTo(Date::create(2030, 1, 15, 6, 10, 0, 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    private function at(int $hour, int $minute, int $day = 15): int
    {
        return (int)Date::create(2030, 1, $day, $hour, $minute, 0, 'UTC')->timestamp;
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        return $player;
    }

    /**
     * No auction before 06:00; at 06:10 the 06:00 auction runs, ending 30 to 45 minutes after its start, with an
     * item from the pool. The next auction after 23:xx starts at 06:00 the next day.
     */
    public function testAuctionsRunHourlyFromSixToTwentyThree(): void
    {
        $service = resolve(AuctionService::class);
        $service->sync($this->at(5, 30));
        $this->assertSame(0, Auction::query()->count());

        $service->sync($this->at(6, 10));
        $auction = $service->running($this->at(6, 10));
        $this->assertNotNull($auction);
        $this->assertSame($this->at(6, 0), $auction->starts_at);
        $this->assertGreaterThanOrEqual($this->at(6, 30), $auction->ends_at);
        $this->assertLessThanOrEqual($this->at(6, 45), $auction->ends_at);
        $this->assertContains($auction->item_ref, resolve(SettingsService::class)->auctionItemPool());

        $service->sync($this->at(6, 20));
        $this->assertSame(1, Auction::query()->count());

        $this->assertSame($this->at(6, 0, 16), $service->nextStart($this->at(23, 50)));
        $this->assertSame($this->at(6, 0), $service->nextStart($this->at(2, 0)));
        $this->assertSame($this->at(8, 0), $service->nextStart($this->at(7, 40)));
    }

    /**
     * A bid needs the minimum (1,000, then the current bid + 1,000); crystal counts 1.5 and deuterium 3; bids add up;
     * the resources leave the planet.
     */
    public function testBidsAddUpAndCountResourceValues(): void
    {
        $service = resolve(AuctionService::class);
        $service->sync($this->at(6, 10));
        $this->planetAddResources(new Resources(100_000, 100_000, 100_000, 0));
        $planetId = $this->planetService->getPlanetId();
        $metalBefore = $this->planetService->metal()->get();

        try {
            $service->bid($this->player(), [$planetId => ['metal' => 999]], $this->at(6, 11));
            $this->fail('A bid under 1,000 must be refused.');
        } catch (RuntimeException) {
        }

        // 400 crystal (600) + 200 deuterium (600) = 1,200.
        $auction = $service->bid($this->player(), [$planetId => ['crystal' => 400, 'deuterium' => 200]], $this->at(6, 11));
        $this->assertSame(1200, $auction->sum);
        $this->assertSame(1, $auction->bids);
        $this->assertSame($this->currentUserId, $auction->highest_user_id);

        // Another player leads with 3,000; raising by 3,000 brings ours to 4,200.
        $auction->sum = 3000;
        $auction->highest_user_id = null;
        $auction->bids = 2;
        $auction->save();
        try {
            $service->bid($this->player(), [$planetId => ['metal' => 2700]], $this->at(6, 12));
            $this->fail('3,900 does not reach the minimum of 4,000.');
        } catch (RuntimeException) {
        }
        $auction = $service->bid($this->player(), [$planetId => ['metal' => 3000]], $this->at(6, 12));
        $this->assertSame(4200, $auction->sum);
        $this->assertSame(4200, $service->playerBid($auction, $this->currentUserId));
        $this->assertSame(5200, $service->minimumBid($auction));

        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metalBefore - 3000, $this->planetService->metal()->get(), 1);
    }

    /**
     * Honour points count 100 each and are taken from the player; more than they hold is refused.
     */
    public function testHonourPointsCanBeBid(): void
    {
        $service = resolve(AuctionService::class);
        $service->sync($this->at(6, 10));
        DB::table('users')->where('id', $this->currentUserId)->update(['honour_points' => 25]);

        try {
            $service->bid($this->player(), ['honor' => 26], $this->at(6, 11));
            $this->fail('More honour points than held must be refused.');
        } catch (RuntimeException) {
        }
        $auction = $service->bid($this->player(), ['honor' => 12], $this->at(6, 11));
        $this->assertSame(1200, $auction->sum);
        $this->assertSame(13, (int)DB::table('users')->where('id', $this->currentUserId)->value('honour_points'));
    }

    /**
     * A bid with more resources than the planet holds is refused and takes nothing.
     */
    public function testBidBeyondThePlanetsResourcesIsRefused(): void
    {
        $service = resolve(AuctionService::class);
        $service->sync($this->at(6, 10));
        $planetId = $this->planetService->getPlanetId();
        $this->planetService->reloadPlanet();
        $metal = (int)$this->planetService->metal()->get();

        try {
            $service->bid($this->player(), [$planetId => ['metal' => $metal + 1_000_000]], $this->at(6, 11));
            $this->fail('The bid must be refused.');
        } catch (RuntimeException) {
        }
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metal, $this->planetService->metal()->get(), 1);
        $this->assertSame(0, AuctionBid::query()->count());
    }

    /**
     * When the auction ends the highest bidder gets the item; the bid is not refunded.
     */
    public function testHighestBidderGetsTheItem(): void
    {
        $service = resolve(AuctionService::class);
        $service->sync($this->at(6, 10));
        $this->planetAddResources(new Resources(10_000, 0, 0, 0));
        $auction = $service->bid($this->player(), [$this->planetService->getPlanetId() => ['metal' => 1000]], $this->at(6, 11));

        $service->sync($this->at(6, 50));
        $auction->refresh();
        $this->assertSame($auction->ends_at, $auction->finished_at);
        $this->assertSame(1, resolve(ItemService::class)->count($this->currentUserId, $auction->item_ref));

        $history = $service->history($this->currentUserId);
        $this->assertSame(1000, $history[0]['sum']);
        $this->assertNotNull($history[0]['player']);
        $this->assertNull($service->running($this->at(6, 50)));
    }

    /**
     * The admin list decides which items can come up: with one item left, every auction offers it.
     */
    public function testAdminListLimitsTheItems(): void
    {
        $only = 'c2bad58fcec374d709099d11d0549e59ea7e233e';
        resolve(SettingsService::class)->set('auction_items', (string)json_encode([$only]));

        $service = resolve(AuctionService::class);
        $service->sync($this->at(6, 10));
        $this->assertSame($only, $service->running($this->at(6, 10))?->item_ref);

        // By default the pool is the live auction items.
        resolve(SettingsService::class)->set('auction_items', '');
        $this->assertEqualsCanonicalizing(AuctionConstants::DEFAULT_POOL, resolve(SettingsService::class)->auctionItemPool());
    }

    /**
     * The pages and the bid endpoint answer.
     */
    public function testPagesAndBidEndpoint(): void
    {
        $this->planetAddResources(new Resources(10_000, 0, 0, 0));
        $this->get('/merchant/auctioneer')->assertStatus(200)->assertSee('div_traderAuctioneer', false)
            // The item's picture in the 140px frame, and the planet / moon / honour source icons.
            ->assertSee("background-image: url(&#039;/img/item-images/", false)
            ->assertSee('class="source planet selected js_source', false)
            ->assertSee('js_honourSource', false);
        $state = $this->get('/merchant/auctioneer/state')->assertStatus(200)->assertJsonPath('state.running', true)->json('state');
        $this->assertNotEmpty($state['item']['pictures']);

        $response = $this->post('/merchant/auctioneer/bid', ['bid' => [$this->planetService->getPlanetId() => ['metal' => 1000]]]);
        $response->assertStatus(200)->assertJsonPath('error', false)->assertJsonPath('state.sum', 1000);
    }

    /**
     * The admin server settings page lists the items and saves which can be auctioned.
     */
    public function testAdminSettingsSaveTheItemList(): void
    {
        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }
        $user->assignRole('admin');

        $page = $this->get('/admin/server-settings');
        $page->assertStatus(200)->assertSee('name="auction_items[]"', false);

        // Submit the page's own form with only two items ticked.
        $document = new DOMDocument();
        @$document->loadHTML((string)$page->getContent());
        $form = [];
        foreach ($document->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            $type = $input->getAttribute('type');
            if ($name === '' || str_ends_with($name, '[]') || ($type === 'checkbox' && !$input->hasAttribute('checked'))) {
                continue;
            }
            $form[$name] = $input->getAttribute('value');
        }
        foreach ($document->getElementsByTagName('select') as $select) {
            $form[$select->getAttribute('name')] = $select->getAttribute('data-value');
        }
        $allowed = ['c2bad58fcec374d709099d11d0549e59ea7e233e', '40f6c78e11be01ad3389b7dccd6ab8efa9347f3c'];
        $form['auction_items'] = $allowed;
        $this->post('/admin/server-settings', $form)->assertRedirect();

        $this->assertEqualsCanonicalizing($allowed, resolve(SettingsService::class)->auctionItemPool());
        $stored = json_decode((string)DB::table('settings')->where('key', 'auction_items')->value('value'), true);
        $this->assertEqualsCanonicalizing($allowed, $stored);
    }

    /**
     * Amounts no planet can hold are refused like any other bid beyond the planet's resources.
     */
    public function testHugeBidsAreRefused(): void
    {
        resolve(AuctionService::class)->sync();
        $planetId = $this->planetService->getPlanetId();
        $this->planetService->update();
        $before = DB::table('planets')->where('id', $planetId)->first(['metal', 'crystal', 'deuterium']);
        $max = (string)PHP_INT_MAX;
        $bids = [
            [$planetId => ['metal' => $max, 'crystal' => $max]],
            [$planetId => ['metal' => '1e30']],
            [$planetId => ['deuterium' => '1e999']],
        ];
        foreach ($bids as $bid) {
            $this->post('/merchant/auctioneer/bid', ['bid' => $bid])->assertStatus(200)
                ->assertJsonPath('error', true)->assertJsonPath('message', __('t_merchant.trader.error_not_enough_resources'));
        }
        foreach ([$max, '1e30', '1e999'] as $honour) {
            $this->post('/merchant/auctioneer/bid', ['bid' => ['honor' => $honour]])->assertStatus(200)
                ->assertJsonPath('error', true)->assertJsonPath('message', __('t_merchant.trader.error_not_enough_honour'));
        }
        $this->assertSame(0, AuctionBid::query()->count());
        $this->assertEquals($before, DB::table('planets')->where('id', $planetId)->first(['metal', 'crystal', 'deuterium']));
    }

    /**
     * A price below zero is never paid.
     */
    public function testNegativeCostsAreRefused(): void
    {
        $metal = $this->planetService->metal()->get();
        $this->assertFalse($this->planetService->deductResourcesAtomic(new Resources(-5, 0, 0, 0)));
        $this->assertFalse($this->planetService->deductResourcesAtomic(new Resources(5, -5, 0, 0)));
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metal, $this->planetService->metal()->get(), 0.001);
    }

    /**
     * Items without an effect in this universe never come up, and the admin's list keeps them.
     */
    public function testItemsWithoutEffectAreNotAuctioned(): void
    {
        $expeditionComputer = '221f38f81c21e36e67cd8ebbcc7562ef78da7a06';
        $settings = resolve(SettingsService::class);
        $service = resolve(AuctionService::class);
        $settings->set('auction_items', (string)json_encode([$expeditionComputer]));
        $service->sync($this->at(6, 10));
        $this->assertSame(0, Auction::query()->count());

        $booster = 'c2bad58fcec374d709099d11d0549e59ea7e233e';
        $settings->set('auction_items', (string)json_encode([$expeditionComputer, $booster]));
        for ($hour = 6; $hour <= 23; $hour++) {
            $service->sync($this->at($hour, 10));
        }
        $this->assertSame([$booster], Auction::query()->distinct()->pluck('item_ref')->all());
        $this->assertEqualsCanonicalizing([$expeditionComputer, $booster], $settings->auctionItemPool());
    }
}
