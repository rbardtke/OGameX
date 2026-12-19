<?php

namespace Tests\Feature\Items;

use OGame\Models\User;
use OGame\Services\ItemService;
use Tests\IsolatedAccountTestCase;

/**
 * The overview's buff bar + button opens "Items that can be activated" in the detail screen (overview.items),
 * not the overview page again.
 */
class OverviewItemPanelTest extends IsolatedAccountTestCase
{
    private const string PLATINUM_METAL_90D = 'ca7f903a65467b70411e513b0920d66c417aa3a2';

    public function testOverviewLoadsThePanelIntoTheDetailScreen(): void
    {
        $this->get('/overview')->assertStatus(200)
            ->assertSee('var detailUrl = "' . route('overview.items') . '"', false)
            ->assertSee('class="activate_item border3px tooltip" href="javascript:void(0);"', false);
    }

    public function testPanelListsHeldItemsFirstThenTheShop(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $user->dark_matter = 0;
        $user->save();
        resolve(ItemService::class)->add($this->currentUserId, self::PLATINUM_METAL_90D, 2);

        $response = $this->get('/overview/items?type=1')->assertStatus(200);
        $response->assertSee('id="activeBuffDetails"', false)
            ->assertSee(__('t_items.shop.activatable_title'), false)
            ->assertDontSee('id="planetdata"', false)
            ->assertSee('js_buffActivate', false)
            ->assertSee('js_buffBuy', false)
            ->assertSee(route('shop.index') . '#inventory', false);

        // The held item is the first one shown.
        $html = (string)$response->getContent();
        $this->assertMatchesRegularExpression('/data-index="0"[^>]*>\s*<div class="item_detail_content"[^>]*>\s*<h2>[^<]+<\/h2>/', $html);
        $this->assertStringContainsString('js_buffActivate', substr($html, strpos($html, 'js_buffItemDetails'), 2500));
    }
}
