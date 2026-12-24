<?php

namespace Modules\Lifeform\Tests\Feature\Items;

use Illuminate\Support\Facades\Date;
use Modules\Lifeform\GameConstants\ArtefactShopConstants;
use Modules\Lifeform\Services\ArtefactShopService;
use OGame\Enums\Officer;
use OGame\Models\User;
use OGame\Services\EventRegistry;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * The Artefact Shop: one item per tier bought with artefacts, tiers opening day by day, Commanding Staff bonus items.
 */
class ArtefactShopTest extends IsolatedAccountTestCase
{
    private int $start;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Date::create(2030, 1, 15, 12, 0, 0, 'UTC'));
        $this->start = (int)Date::now()->timestamp - 3600;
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

    private function startEvent(): ArtefactShopService
    {
        $shop = resolve(ArtefactShopService::class);
        $shop->saveConfig(['start' => $this->start, 'end' => $this->start + 10 * 86400, 'cap' => 3600, 'tiers' => ArtefactShopConstants::DEFAULT_TIERS]);

        return $shop;
    }

    private function setArtefacts(int $amount): void
    {
        $user = User::query()->findOrFail($this->currentUserId);
        $user->artefacts = $amount;
        $user->save();
    }

    /**
     * Without an event nothing can be bought; the default setup is the live event's eight tiers.
     */
    public function testNoEventByDefault(): void
    {
        $shop = resolve(ArtefactShopService::class);
        $this->assertFalse($shop->isActive());
        $this->assertCount(8, $shop->config()['tiers']);
        $this->setArtefacts(1000);

        $this->expectException(RuntimeException::class);
        $shop->buy($this->player(), 1, 0);
    }

    /**
     * The event is known to the game's event list (event banners) and runs there with the shop.
     */
    public function testShopIsARegisteredEvent(): void
    {
        $events = resolve(EventRegistry::class);
        $this->assertTrue($events->has('artefact_shop'));
        $this->assertFalse($events->isActive('artefact_shop'));
        $this->startEvent();
        $this->assertTrue($events->isActive('artefact_shop'));
        $this->assertFalse($events->isActive('artefact_shop', $this->start - 1));
        $this->assertStringEndsWith('/artefact-shop', (string)$events->url('artefact_shop'));
    }

    /**
     * Buying a tier's item costs its price and gives its amount; the player moves on; tier 2 opens on day 2.
     */
    public function testBuyOneItemPerTier(): void
    {
        $shop = $this->startEvent();
        $this->setArtefacts(1000);
        $tier1 = ArtefactShopConstants::DEFAULT_TIERS[0];

        $shop->buy($this->player(), 1, 1);
        $this->assertSame(1000 - $tier1['price'], $shop->artefacts($this->currentUserId));
        $this->assertSame($tier1['items'][1]['amount'], resolve(ItemService::class)->count($this->currentUserId, $tier1['items'][1]['ref']));
        $this->assertSame(2, $shop->currentTier($this->currentUserId));

        try {
            $shop->buy($this->player(), 1, 0);
            $this->fail('A second item of tier 1 must be refused.');
        } catch (RuntimeException) {
        }
        try {
            $shop->buy($this->player(), 2, 0);
            $this->fail('Tier 2 opens on day 2.');
        } catch (RuntimeException) {
        }

        $this->travel(1)->days();
        $this->setArtefacts(100);
        try {
            $shop->buy($this->player(), 2, 0);
            $this->fail('Too few artefacts must be refused.');
        } catch (RuntimeException) {
        }
        $this->setArtefacts(1000);
        $shop->buy($this->player(), 2, 0);
        $this->assertSame(3, $shop->currentTier($this->currentUserId));
    }

    /**
     * Bonus items need the Commanding Staff and are free; a new event start resets the progress.
     */
    public function testBonusItemsAndNewEvent(): void
    {
        $shop = $this->startEvent();
        try {
            $shop->claimBonus($this->player(), 1);
            $this->fail('Bonus items need the Commanding Staff.');
        } catch (RuntimeException) {
        }

        $player = $this->player();
        foreach ([Officer::COMMANDER, Officer::ADMIRAL, Officer::ENGINEER, Officer::GEOLOGIST, Officer::TECHNOCRAT] as $officer) {
            $player->setOfficerUntil($officer, Date::now()->addMonth());
        }
        $shop->claimBonus($player, 1);
        $bonus = ArtefactShopConstants::DEFAULT_TIERS[0]['bonus'][0];
        $this->assertSame($bonus['amount'], resolve(ItemService::class)->count($this->currentUserId, $bonus['ref']));
        $this->assertSame(0, $shop->artefacts($this->currentUserId));

        $this->setArtefacts(1000);
        $shop->buy($player, 1, 0);
        $this->start += 3600;
        $this->startEvent();
        $this->assertSame(1, $shop->currentTier($this->currentUserId));
    }

    /**
     * Artefact Packages add artefacts: nothing once at the cap, but one package may pass it (live).
     */
    public function testArtefactPackageRespectsTheCap(): void
    {
        $this->startEvent();
        $this->setArtefacts(3000);
        $package = ArtefactShopConstants::DEFAULT_TIERS[3]['bonus'][0]['ref']; // Artefact Package (2,000)
        resolve(ItemService::class)->add($this->currentUserId, $package);
        resolve(ItemActivationService::class)->activate($this->player(), $this->planetService, $package);
        $this->assertSame(5000, resolve(ArtefactShopService::class)->artefacts($this->currentUserId));
        // At the cap a package would give nothing: it is refused and kept.
        resolve(ItemService::class)->add($this->currentUserId, $package);
        try {
            resolve(ItemActivationService::class)->activate($this->player(), $this->planetService, $package);
            $this->fail('A package that gives nothing must be refused.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('t_items.activation.error_artefact_cap'), $e->getMessage());
        }
        $this->assertSame(1, resolve(ItemService::class)->count($this->currentUserId, $package));
        $this->assertSame(5000, resolve(ArtefactShopService::class)->artefacts($this->currentUserId));
    }

    /**
     * A reward that cannot be activated in this universe is shown but cannot be bought; the tier's others can.
     */
    public function testRewardsThatCannotBeActivatedAreNotSold(): void
    {
        $shop = $this->startEvent();
        $this->setArtefacts(1000);
        $shop->buy($this->player(), 1, 0);
        $this->travel(1)->days();
        $artefacts = $shop->artefacts($this->currentUserId);
        $computer = ArtefactShopConstants::DEFAULT_TIERS[1]['items'][1]['ref']; // Expedition Computer Bronze

        $this->post('/artefact-shop', ['tier' => 2, 'slot' => 'standard', 'index' => 1])->assertStatus(200)
            ->assertJsonPath('error', true)->assertJsonPath('message', __('t_items.activation.error_not_built'));
        $this->assertSame($artefacts, $shop->artefacts($this->currentUserId));
        $this->assertSame(0, resolve(ItemService::class)->count($this->currentUserId, $computer));
        $this->assertSame([null, __('t_items.activation.error_not_built'), null], array_column($shop->state($this->player())['tiers'][1]['items'], 'refusal'));

        $shop->buy($this->player(), 2, 0);
        $this->assertSame(3, $shop->currentTier($this->currentUserId));
    }

    /**
     * The shop page, the claim endpoint and the admin page answer; the admin page saves the setup.
     */
    public function testPages(): void
    {
        $this->startEvent();
        $this->setArtefacts(1000);
        $this->get('/artefact-shop')->assertStatus(200)->assertSee('Tier 1 Rewards')->assertSee('Artefacts: 1,000/3,600');
        $this->post('/artefact-shop', ['tier' => 1, 'slot' => 'standard', 'index' => 0])->assertStatus(200)->assertJsonPath('error', false);

        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }
        $user->assignRole('admin');
        $this->get('/admin/artefact-shop')->assertStatus(200)->assertSee('name="tiers[0][price]"', false)->assertSee('name="bonus_artefact_chance"', false);
        $this->post('/admin/artefact-shop', [
            'start' => '2030-01-20T10:00', 'end' => '2030-01-28T10:00', 'cap' => 5000,
            'tiers' => [['price' => 100, 'items' => [['ref' => ArtefactShopConstants::DEFAULT_TIERS[0]['items'][0]['ref'], 'amount' => 4]], 'bonus' => ['ref' => '']]],
        ])->assertRedirect();
        $config = resolve(ArtefactShopService::class)->config();
        $this->assertSame(5000, $config['cap']);
        $this->assertCount(1, $config['tiers']);
        $this->assertSame(4, $config['tiers'][0]['items'][0]['amount']);
        $this->assertSame([], $config['tiers'][0]['bonus']);
    }

    /**
     * A tier can have several Commanding Staff bonus items (not in live): taking the bonus gives all of them. A single
     * bonus item saved in the earlier format still reads as one.
     */
    public function testSeveralBonusItems(): void
    {
        $tiers = ArtefactShopConstants::DEFAULT_TIERS;
        $first = $tiers[0]['bonus'][0];
        $second = $tiers[1]['bonus'][0];
        $tiers[0]['bonus'] = [$first, $second];
        $tiers[1]['bonus'] = $second; // The earlier format: one item, not a list.
        $shop = resolve(ArtefactShopService::class);
        $shop->saveConfig(['start' => $this->start, 'end' => $this->start + 10 * 86400, 'cap' => 3600, 'tiers' => $tiers]);
        $config = $shop->config();
        $this->assertSame([$first, $second], $config['tiers'][0]['bonus']);
        $this->assertSame([$second], $config['tiers'][1]['bonus']);

        $player = $this->player();
        foreach ([Officer::COMMANDER, Officer::ADMIRAL, Officer::ENGINEER, Officer::GEOLOGIST, Officer::TECHNOCRAT] as $officer) {
            $player->setOfficerUntil($officer, Date::now()->addMonth());
        }
        $items = resolve(ItemService::class);
        $before = [$items->count($this->currentUserId, $first['ref']), $items->count($this->currentUserId, $second['ref'])];
        $shop->claimBonus($player, 1);
        $this->assertSame($before[0] + $first['amount'], $items->count($this->currentUserId, $first['ref']));
        $this->assertSame($before[1] + $second['amount'], $items->count($this->currentUserId, $second['ref']));
        $this->assertCount(2, $shop->state($player)['tiers'][0]['bonus']['items']);

        // The admin form sends the bonus items as a list.
        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }
        $user->assignRole('admin');
        $this->post('/admin/artefact-shop', [
            'start' => '2030-01-20T10:00', 'end' => '2030-01-28T10:00', 'cap' => 3600,
            'tiers' => [['price' => 100, 'items' => [['ref' => $tiers[0]['items'][0]['ref'], 'amount' => 1]], 'bonus' => [['ref' => $first['ref'], 'amount' => 2], ['ref' => '', 'amount' => 1], ['ref' => $second['ref'], 'amount' => 3]]]],
        ])->assertRedirect();
        $this->assertSame([['ref' => $first['ref'], 'amount' => 2], ['ref' => $second['ref'], 'amount' => 3]], $shop->config()['tiers'][0]['bonus']);
    }
}
