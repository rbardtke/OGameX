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

    private const string PLATINUM_DEUTERIUM = '4b51d903560edd102467b110586000bd64fdb954';

    public function testOverviewLoadsThePanelIntoTheDetailScreen(): void
    {
        $html = (string)$this->get('/overview')->assertStatus(200)
            ->assertSee('var detailUrl = "' . route('overview.items') . '"', false)
            ->assertSee('class="activate_item border3px tooltip" href="javascript:void(0);"', false)
            ->getContent();

        // The detail screen's slider is created while the page loads, before the layout's ready handler starts the
        // buff bar (which opens an item in the page address at once and needs it).
        $slider = strpos($html, 'gfSlider = new GFSlider(');
        $buffBar = strpos($html, 'id="buffBar"');
        $this->assertNotFalse($slider);
        $this->assertNotFalse($buffBar);
        $this->assertLessThan($buffBar, $slider);
        $this->assertStringNotContainsString('ready(function () {
            gfSlider', $html);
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
        $detailsAt = strpos($html, 'js_buffItemDetails');
        $this->assertNotFalse($detailsAt);
        $this->assertStringContainsString('js_buffActivate', substr($html, $detailsAt, 2500));
    }

    /**
     * A running item in the buff bar opens the panel on that item, with Buy and, only while one is held, Extend.
     */
    public function testRunningItemOpensThePanelToExtendIt(): void
    {
        $player = resolve(\OGame\Factories\PlayerServiceFactory::class)->make($this->currentUserId, true);
        resolve(ItemService::class)->add($this->currentUserId, self::PLATINUM_METAL_90D, 2);
        resolve(\OGame\Services\ItemActivationService::class)->activate($player, $player->planets->current(), self::PLATINUM_METAL_90D);

        $this->get('/overview')->assertSee('ref="' . self::PLATINUM_METAL_90D . '"', false);

        $html = (string)$this->get('/overview/items?type=' . self::PLATINUM_METAL_90D)->assertStatus(200)->getContent();
        // The selected tile is that item; one is still held: Buy and Extend.
        $this->assertMatchesRegularExpression('/js_buffItem active"[^>]*data-ref="' . self::PLATINUM_METAL_90D . '"/', $html);
        $this->assertStringContainsString('js_buffBuyOnly', $html);
        $this->assertStringContainsString('>' . __('t_items.shop.extend') . '<', $html);

        // None held any more: Buy only.
        resolve(ItemService::class)->takeOne($this->currentUserId, self::PLATINUM_METAL_90D);
        $html = (string)$this->get('/overview/items?type=' . self::PLATINUM_METAL_90D)->getContent();
        $this->assertStringContainsString('js_buffBuyOnly', $html);
        $this->assertStringNotContainsString('>' . __('t_items.shop.extend') . '<', $html);
    }

    /**
     * Several running items sit side by side in one slider page of the buff bar, as in the original game; one page per
     * item would show only the first of them.
     */
    public function testRunningItemsShareOneBuffBarPage(): void
    {
        $player = resolve(\OGame\Factories\PlayerServiceFactory::class)->make($this->currentUserId, true);
        $activation = resolve(\OGame\Services\ItemActivationService::class);
        foreach ([self::PLATINUM_METAL_90D, self::PLATINUM_DEUTERIUM] as $ref) {
            resolve(ItemService::class)->add($this->currentUserId, $ref, 1);
            $activation->activate($player, $player->planets->current(), $ref);
        }

        $html = (string)$this->get('/overview')->assertStatus(200)->getContent();
        $this->assertMatchesRegularExpression('~<ul class="active_items[^"]*"[^>]*>\s*(?:\{\{--.*?--\}\}\s*)?<li>~s', $html);
        $this->assertSame(1, preg_match_all('~<li>\s*<div class="active_item~', $html));
        $this->assertSame(2, substr_count($html, 'class="active_item '));
    }
}
