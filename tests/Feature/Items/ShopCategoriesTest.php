<?php

namespace Tests\Feature\Items;

use OGame\Contracts\Orion;
use OGame\Models\User;
use OGame\Services\ShopCategoryService;
use Tests\IsolatedAccountTestCase;

/**
 * Admin setup of the shop and inventory categories.
 */
class ShopCategoriesTest extends IsolatedAccountTestCase
{
    private const string PLATINUM_METAL_1W = 'a83cfdc15b8dba27c82962d57e50d8101d263cfb';
    private const string RESOURCE_BOOSTER_15_30D = '302b246f44585109ca5b3ed94178707d7d4c32c0';

    protected function tearDown(): void
    {
        resolve(ShopCategoryService::class)->reset();
        parent::tearDown();
    }

    /**
     * Live defaults: the all-resource booster of 30 days sits in Booster (30 Days), a 7-day metal booster in
     * Resources.
     */
    public function testLiveDefaults(): void
    {
        $service = resolve(ShopCategoryService::class);
        $this->assertSame('booster_30', $service->categoryOf(['ref' => self::RESOURCE_BOOSTER_15_30D, 'category' => 'production_booster', 'duration' => 30 * 86400]));
        $this->assertSame('resources', $service->categoryOf(['ref' => self::PLATINUM_METAL_1W, 'category' => 'production_booster', 'duration' => 7 * 86400]));
        $this->assertSame(['special_offers', 'class_selection', 'construction', 'resources', 'booster_30', 'booster_90', 'all'], array_keys($service->categoriesFor('shop')));
        $this->assertArrayHasKey('time_limited', $service->categoriesFor('inventory'));

        // Avatars are left out everywhere.
        $this->assertTrue($service->isHidden(['category' => 'avatar']));
        // 171 items for sale with the Orion module's 48 items, 123 without.
        $this->get('/shop')->assertDontSee('Profile (', false)
            ->assertSee('all (<span class="amount">' . (resolve(Orion::class)->enabled() ? 171 : 123) . '</span>)', false);
    }

    /**
     * The admin adds a category, moves an item into it and hides Special offers; the shop follows.
     */
    public function testAdminAddsCategoryAndMovesItem(): void
    {
        User::findOrFail($this->currentUserId)->assignRole('admin');
        $this->get('/admin/shop-categories')->assertStatus(200)->assertSee('name="new[label]"', false);

        $categories = [];
        $i = 0;
        foreach (ShopCategoryService::DEFAULT_CATEGORIES as $key => $where) {
            $categories[] = ['order' => ++$i * 10, 'key' => $key, 'label' => '', 'shop' => $where['shop'] && $key !== 'special_offers' ? '1' : '', 'inventory' => $where['inventory'] ? '1' : ''];
        }
        $this->post('/admin/shop-categories', [
            '_token' => csrf_token(),
            'categories' => $categories,
            'new' => ['label' => 'Mine Boosters', 'key' => '', 'shop' => '1', 'inventory' => '1'],
            'items' => [self::PLATINUM_METAL_1W => 'mine_boosters'],
        ])->assertRedirect(route('admin.shopcategories.index'));

        $service = resolve(ShopCategoryService::class);
        $this->assertSame('mine_boosters', $service->categoryOf(['ref' => self::PLATINUM_METAL_1W, 'category' => 'production_booster', 'duration' => 7 * 86400]));
        $this->assertArrayNotHasKey('special_offers', $service->categoriesFor('shop'));

        $response = $this->get('/shop');
        $response->assertSee('Mine Boosters (<span class="amount">1</span>)', false);
        $response->assertSee('js_shopSlider_mine_boosters', false);
        $response->assertDontSee('Special offers', false);
    }
}
