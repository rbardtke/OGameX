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
}
