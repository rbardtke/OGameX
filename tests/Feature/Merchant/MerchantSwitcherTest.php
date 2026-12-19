<?php

namespace Tests\Feature\Merchant;

use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;

/**
 * The merchant page switches between the overview and the four merchants in place: a direct visit renders the
 * full page with the header in the merchant's state, the in-place switch loads only the merchant's content.
 */
class MerchantSwitcherTest extends IsolatedAccountTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Date::create(2030, 1, 15, 12, 0, 0, 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * The merchant URLs with the content box of the merchant and the part of the header picture it shows.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function merchants(): array
    {
        return [
            'resource market' => ['/merchant/resource-market', 'div_traderResources', 'background-position: 0px 0px; height: 250px;'],
            'auctioneer' => ['/merchant/auctioneer', 'div_traderAuctioneer', 'background-position: -546px 0px; height: 250px;'],
            'scrap merchant' => ['/merchant/scrap', 'div_traderScrap', 'background-position: 0px -220px; height: 250px;'],
            'import / export' => ['/merchant/import-export', 'div_traderImportExport', 'background-position: -546px -220px; height: 250px;'],
        ];
    }

    /**
     * The overview shows the four quadrants linking to the merchants' URLs and the container the content is loaded into.
     */
    public function testOverviewShowsTheFourMerchants(): void
    {
        $response = $this->get('/merchant');
        $response->assertOk();
        $response->assertSee('id="planetList"', false);
        $response->assertSee('background-position: -273px 0px; height: 470px;', false);
        $response->assertSee('id="js_traderContent"', false);
        foreach (['resource-market' => 'traderResources', 'auctioneer' => 'traderAuctioneer', 'scrap' => 'traderScrap', 'import-export' => 'traderImportExport'] as $path => $id) {
            $response->assertSee('href="' . route('merchant.' . $path) . '" id="js_' . $id . '"', false);
        }
        $response->assertDontSee('class="div_trader"', false);
    }

    /**
     * Import / Export as live lays it out: the offer of the day in a framed tile with price and total below it, the
     * trade box with the payment or, once bought, the purchased item and the exchange / take choice.
     */
    public function testImportExportUsesLiveLayout(): void
    {
        $response = $this->get('/merchant/import-export?ajax=1');
        $response->assertOk();
        $response->assertSeeInOrder(['class="left_box"', 'Offer of the day', 'class="image_140px"', 'detail_button', 'Price:', 'Total:', 'class="right_box"', 'Trade', 'bargain_overlay', 'got_item_text', 'class="payment js_payArea"'], false);
    }

    /**
     * A direct visit renders the whole page with the header already in the merchant's state.
     */
    #[DataProvider('merchants')]
    public function testDirectVisitRendersFullPageInMerchantState(string $url, string $box, string $header): void
    {
        $response = $this->get($url);
        $response->assertOk();
        $response->assertSee('id="planetList"', false);
        $response->assertSee('id="traderOverviewcomponent"', false);
        $response->assertSee($header, false);
        $response->assertSee('class="c-left c-small"', false);
        $response->assertSee('id="' . $box . '"', false);
    }

    /**
     * The in-place switch (?ajax=1, or an AJAX request) gets only the merchant's content, without the layout or header.
     */
    #[DataProvider('merchants')]
    public function testInPlaceSwitchGetsOnlyTheContent(string $url, string $box, string $header): void
    {
        foreach ([$this->get($url . '?ajax=1'), $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])] as $response) {
            $response->assertOk();
            $response->assertSee('id="' . $box . '"', false);
            $response->assertDontSee('<html', false);
            $response->assertDontSee('id="planetList"', false);
            $response->assertDontSee('id="traderOverviewcomponent"', false);
            $response->assertDontSee('id="header_text"', false);
            $response->assertDontSee($header, false);
        }
    }
}
