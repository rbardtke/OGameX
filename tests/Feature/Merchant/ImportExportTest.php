<?php

namespace Tests\Feature\Merchant;

use Illuminate\Support\Facades\Date;
use OGame\GameConstants\AuctionConstants;
use OGame\Models\ImportExportOffer;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ImportExportService;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * Import / Export: a container a day for resources, contents exchangeable twice for Dark Matter, then taken.
 */
class ImportExportTest extends IsolatedAccountTestCase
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

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        return $player;
    }

    /**
     * Buying takes only the price (metal first), reveals an item of the container's quality, and a second purchase
     * the same day is refused.
     */
    public function testBuyRevealsAnItemOfTheContainersQuality(): void
    {
        $service = resolve(ImportExportService::class);
        $offer = $service->offer($this->currentUserId);
        [$low, $high] = AuctionConstants::CONTAINER_PRICES[$offer->rarity];
        $this->assertGreaterThanOrEqual($low, $offer->price);
        $this->assertLessThanOrEqual($high, $offer->price);

        $this->planetAddResources(new Resources(2_000_000, 0, 0, 0));
        $this->planetService->reloadPlanet();
        $metalBefore = $this->planetService->metal()->get();
        $offer = $service->buy($this->player(), [$this->planetService->getPlanetId() => ['metal' => 2_000_000]]);

        $this->assertNotNull($offer->item_ref);
        $this->assertSame($offer->rarity, ItemService::items()[$offer->item_ref]['rarity']);
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metalBefore - $offer->price, $this->planetService->metal()->get(), 1);

        $this->expectException(RuntimeException::class);
        $service->buy($this->player(), [$this->planetService->getPlanetId() => ['metal' => 2_000_000]]);
    }

    /**
     * Not enough resources: nothing is bought or taken.
     */
    public function testTooLittleIsRefused(): void
    {
        $service = resolve(ImportExportService::class);
        $offer = $service->offer($this->currentUserId);
        $this->planetAddResources(new Resources(10_000, 0, 0, 0));

        try {
            $service->buy($this->player(), [$this->planetService->getPlanetId() => ['metal' => $offer->price - 1]]);
            $this->fail('Must be refused.');
        } catch (RuntimeException) {
        }
        $this->assertNull($offer->fresh()?->bought_at);
    }

    /**
     * The contents can be exchanged twice for the quality's Dark Matter cost; taking puts the item in the inventory.
     */
    public function testExchangeTwiceThenTake(): void
    {
        $service = resolve(ImportExportService::class);
        $offer = $service->offer($this->currentUserId);
        $this->planetAddResources(new Resources(2_000_000, 0, 0, 0));
        $service->buy($this->player(), [$this->planetService->getPlanetId() => ['metal' => 2_000_000]]);

        $user = User::query()->findOrFail($this->currentUserId);
        $user->dark_matter = 100_000;
        $user->save();
        $cost = AuctionConstants::CONTAINER_EXCHANGE_COSTS[$offer->rarity];

        $service->exchange($this->player());
        $offer = $service->exchange($this->player());
        $this->assertSame(2, $offer->exchanges);
        $this->assertSame(100_000 - 2 * $cost, $user->fresh()?->dark_matter);
        try {
            $service->exchange($this->player());
            $this->fail('A third exchange must be refused.');
        } catch (RuntimeException) {
        }

        $offer = $service->take($this->player());
        $this->assertNotNull($offer->item_ref);
        $this->assertSame(1, resolve(ItemService::class)->count($this->currentUserId, $offer->item_ref));
    }

    /**
     * A container bought and not taken goes into the inventory on the next day; the next day has a new offer.
     */
    public function testUntakenContainerIsDeliveredNextDay(): void
    {
        $service = resolve(ImportExportService::class);
        $service->offer($this->currentUserId);
        $this->planetAddResources(new Resources(2_000_000, 0, 0, 0));
        $offer = $service->buy($this->player(), [$this->planetService->getPlanetId() => ['metal' => 2_000_000]]);

        $next = (int)Date::create(2030, 1, 16, 1, 0, 0, 'UTC')->timestamp;
        $new = $service->offer($this->currentUserId, $next);
        $this->assertNotSame($offer->id, $new->id);
        $this->assertNull($new->bought_at);
        $this->assertNotNull(ImportExportOffer::query()->find($offer->id)?->taken_at);
        $this->assertSame(1, resolve(ItemService::class)->count($this->currentUserId, (string)$offer->item_ref));
    }

    /**
     * The page and the actions answer.
     */
    public function testPageAndActions(): void
    {
        $this->get('/merchant/import-export')->assertStatus(200)->assertSee('div_traderImportExport', false)
            ->assertSee('img\\/merchant\\/container-common.jpg', false);
        $this->planetAddResources(new Resources(2_000_000, 0, 0, 0));
        $this->post('/merchant/import-export', ['action' => 'trade', 'bid' => [$this->planetService->getPlanetId() => ['metal' => 2_000_000]]])
            ->assertStatus(200)->assertJsonPath('error', false)->assertJsonPath('offer.bought', true);
        $this->post('/merchant/import-export', ['action' => 'takeItem'])->assertStatus(200)->assertJsonPath('offer.taken', true);
        $this->post('/merchant/import-export', ['action' => 'takeItem'])->assertJsonPath('error', true);
    }

    /**
     * A container never holds an item without an effect in this universe, whatever its quality.
     */
    public function testItemsWithoutEffectAreNotInContainers(): void
    {
        // An Expedition Computer (rare) and an Energy Booster Silver.
        $booster = 'c2bad58fcec374d709099d11d0549e59ea7e233e';
        resolve(SettingsService::class)->set('auction_items', (string)json_encode(['221f38f81c21e36e67cd8ebbcc7562ef78da7a06', $booster]));
        $service = resolve(ImportExportService::class);
        $this->planetAddResources(new Resources(20_000_000, 0, 0, 0));
        $bid = [$this->planetService->getPlanetId() => ['metal' => 2_000_000]];

        $offer = $service->offer($this->currentUserId);
        $this->assertSame(ItemService::items()[$booster]['rarity'], $offer->rarity);
        // Also when the container of the day was made before the item was left out.
        $offer->rarity = 'rare';
        $offer->save();
        $this->assertSame($booster, $service->buy($this->player(), $bid)->item_ref);
    }
}
