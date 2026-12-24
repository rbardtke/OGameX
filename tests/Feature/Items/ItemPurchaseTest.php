<?php

namespace Tests\Feature\Items;

use Illuminate\Support\Facades\DB;
use OGame\Models\User;
use OGame\Services\ItemPurchaseService;
use OGame\Services\ItemService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * Buying catalogue items with Dark Matter in the shop.
 */
class ItemPurchaseTest extends IsolatedAccountTestCase
{
    private const string PLATINUM_METAL_1W = 'a83cfdc15b8dba27c82962d57e50d8101d263cfb'; // 30,000 DM
    private const string KRAKEN_GOLD = '929d5e15709cc51a4500de4499e19763c879f7f7';
    private const string BRONZE_METAL_BOOSTER = 'de922af379061263a56d7204d1c395cefcfb7d75'; // not sold

    private function setDarkMatter(int $amount): void
    {
        $user = User::query()->findOrFail($this->currentUserId);
        $user->dark_matter = $amount;
        $user->save();
    }

    private function darkMatter(): int
    {
        return (int)User::query()->findOrFail($this->currentUserId)->dark_matter;
    }

    /**
     * Buying puts the item in the inventory for its price; too little Dark Matter or an unsold item is refused.
     */
    public function testBuy(): void
    {
        $service = resolve(ItemPurchaseService::class);
        $this->setDarkMatter(50_000);
        $service->buy($this->currentUserId, self::PLATINUM_METAL_1W);
        $this->assertSame(20_000, $this->darkMatter());
        $this->assertSame(1, resolve(ItemService::class)->count($this->currentUserId, self::PLATINUM_METAL_1W));

        try {
            $service->buy($this->currentUserId, self::PLATINUM_METAL_1W);
            $this->fail('Too little Dark Matter must be refused.');
        } catch (RuntimeException) {
        }
        $this->assertSame(20_000, $this->darkMatter());

        $this->expectException(RuntimeException::class);
        $service->buy($this->currentUserId, self::BRONZE_METAL_BOOSTER);
    }

    /**
     * Buy & Activate activates at once; when the item cannot act, nothing is paid or kept.
     */
    public function testBuyAndActivate(): void
    {
        $service = resolve(ItemPurchaseService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $this->setDarkMatter(50_000);

        try {
            $service->buyAndActivate($player, $this->planetService, self::KRAKEN_GOLD);
            $this->fail('KRAKEN without a building in progress must be refused.');
        } catch (RuntimeException) {
        }
        $this->assertSame(50_000, $this->darkMatter());
        $this->assertSame(0, resolve(ItemService::class)->count($this->currentUserId, self::KRAKEN_GOLD));

        $service->buyAndActivate($player, $this->planetService, self::PLATINUM_METAL_1W);
        $this->assertSame(20_000, $this->darkMatter());
        $this->assertSame(0, resolve(ItemService::class)->count($this->currentUserId, self::PLATINUM_METAL_1W));
        $this->assertSame(1, DB::table('item_activations')->where('user_id', $this->currentUserId)->count());
    }

    /**
     * The shop lists the catalogue and the buy endpoint answers.
     */
    public function testShopPageAndEndpoint(): void
    {
        $this->setDarkMatter(50_000);
        $this->get('/shop')->assertStatus(200)->assertSee('Platinum Metal Booster')->assertSee('js_buyItem', false);
        $this->post('/shop/buy', ['ref' => self::PLATINUM_METAL_1W, 'activate' => 0])->assertStatus(200)->assertJsonPath('error', false);
        $this->post('/shop/buy', ['ref' => self::PLATINUM_METAL_1W, 'activate' => 0])->assertJsonPath('error', true);
    }

    /**
     * The inventory lists live's categories with the amounts they hold, and one tile per held item.
     */
    public function testInventoryCategoriesAndTiles(): void
    {
        $this->setDarkMatter(100_000);
        $service = resolve(ItemPurchaseService::class);
        $service->buy($this->currentUserId, self::PLATINUM_METAL_1W);
        $service->buy($this->currentUserId, self::PLATINUM_METAL_1W);
        $service->buy($this->currentUserId, self::KRAKEN_GOLD);

        $response = $this->get('/shop');
        $response->assertSee('Resources (2)', false);
        $response->assertSee('Construction (1)', false);
        $response->assertSee('Special offers (<span class="amount">0</span>)', false);
        $response->assertSee('Booster (30 Days) (<span class="amount">24</span>)', false);
        $response->assertSee('Buy for:', false);
        $response->assertSee('all (3)', false);
        $response->assertSee('Booster (90 Days) (0)', false);
        $response->assertSee('js_inventorySlider_all', false);
        $response->assertSee('ref="' . self::PLATINUM_METAL_1W . '"', false);

        // The shop lists what it sells in the same categories, as tiles with their price.
        $response->assertSee('js_shopSlider_all', false);
        $response->assertSee('30K DM', false);
    }

    /**
     * Items that cannot be activated in this universe stay in the shop but cannot be bought.
     */
    public function testItemsThatCannotBeActivatedAreNotSold(): void
    {
        $this->setDarkMatter(10_000_000);
        $message = __('t_items.activation.error_not_built');
        $refs = array_keys(array_filter(ItemService::items(), fn (array $item): bool => $item['price'] !== null
            && in_array(ItemService::types()[$item['type']]['category'], ['moons', 'expedition_computer', 'alliance_class'], true)));
        $this->assertCount(9, $refs);
        foreach ($refs as $ref) {
            foreach ([0, 1] as $activate) {
                $this->post('/shop/buy', ['ref' => $ref, 'activate' => $activate])->assertStatus(200)
                    ->assertJsonPath('error', true)->assertJsonPath('message', $message);
            }
            $this->assertSame(0, resolve(ItemService::class)->count($this->currentUserId, $ref));
        }
        $this->assertSame(10_000_000, $this->darkMatter());

        // Shown with both buttons disabled; an item for the other kind of body can still be bought for later.
        $html = (string)$this->get('/shop')->getContent();
        foreach ($refs as $ref) {
            $this->assertSame(['build-it_disabled', 'build-it_disabled'], $this->shopButtons($html, $ref));
        }
        $moonFields = (string)array_find_key(ItemService::items(), fn (array $item): bool => $item['type'] === 'bronze_moon_fields' && $item['price'] !== null);
        $this->assertSame(['build-it', 'build-it_disabled'], $this->shopButtons($html, $moonFields));
    }

    /**
     * The button classes of an item's "Buy" and "Buy & Activate" in the shop.
     *
     * @return array<int, string>
     */
    private function shopButtons(string $html, string $ref): array
    {
        preg_match_all('/class="(build-it(?:_disabled)?)[^"]*js_buyItem" data-ref="' . $ref . '"/', $html, $matches);

        return $matches[1];
    }

    /**
     * Buying locks the player before anything is read: what follows sees what a purchase at the same moment left.
     */
    public function testBuyLocksThePlayerFirst(): void
    {
        $this->setDarkMatter(50_000);
        DB::flushQueryLog();
        DB::enableQueryLog();
        resolve(ItemPurchaseService::class)->buy($this->currentUserId, self::PLATINUM_METAL_1W);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $first = array_find($queries, fn (string $query): bool => str_contains($query, 'from `users`') || str_contains($query, 'from `user_items`'));
        $this->assertNotNull($first);
        $this->assertStringContainsString('from `users`', $first);
        $this->assertStringContainsString('for update', $first);
    }

    /**
     * The buying pages send one request at a time.
     */
    public function testBuyButtonsWaitForTheAnswer(): void
    {
        foreach (['/shop', '/overview/items', '/merchant/import-export'] as $page) {
            $this->get($page)->assertStatus(200)->assertSee('if (requestRunning) { return; }', false);
        }
    }
}
