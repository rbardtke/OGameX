<?php

namespace Tests\Feature\Items;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\CharacterClass;
use OGame\GameConstants\ItemConstants;
use OGame\GameConstants\OrionBoosterConstants;
use OGame\Models\BuildingQueue;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use OGame\Models\User;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use OGame\Services\OrionBoosterService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;
use Tests\IsolatedAccountTestCase;

/**
 * Activating items from the inventory and their effects.
 */
class ItemActivationTest extends IsolatedAccountTestCase
{
    private const string PLATINUM_METAL_1W = 'a83cfdc15b8dba27c82962d57e50d8101d263cfb';
    private const string GOLD_METAL_1W = '05294270032e5dc968672425ab5611998c409166';
    private const string GOLD_MOON_FIELDS = '05ee9654bd11a261f1ff0e5d0e49121b5e7e4401';
    private const string PLATINUM_PLANET_FIELDS = 'f3d9b82e10f2e969209c1a5ad7d22181c703bb36';
    private const string GOLD_FLEET_SLOTS_1W = '5a8000c372cd079292a92d35d4ddba3c0f348d3b';
    private const string GOLD_EXPEDITION_SLOTS_1W = '9336b9f29d36e3f69b0619c9523d8bec5e09ab8e';
    private const string METAL_PACKAGE = '859d82d316b83848f7365d21949b3e1e63c7841f';
    private const string KRAKEN_GOLD = '929d5e15709cc51a4500de4499e19763c879f7f7';
    private const string NEWTRON_GOLD = '8a4f9e8309e1078f7f5ced47d558d30ae15b4a1b';
    private const string DETROID_BRONZE = 'd3d541ecc23e4daa0c698e44c32f04afd2037d84';
    private const string GENERAL = '77eff880829027daf23b755e14820a60c4c6fd93';
    private const string EXPEDITION_BOOSTER_40_1W = '505fa6275e34b816d5059e26632dcaa8c18bde9a';
    private const string ORION_RESOURCE_40_1W = '41400eec82b57cc49093beb73c06d52f3d50fd5e';
    private const string PLATINUM_METAL_30D = 'c690f492cffe5f9f2952337e8eed307a8a62d6cf';
    private const string SCRAP_OFFER_81 = 'c33a18b50a1e80049a42569ffcfffe86e99b2c64';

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
     * Sets the planet's metal and marks it up to date, so no production piles up before the next step.
     */
    private function resetMetal(float $metal): void
    {
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update(['metal' => $metal, 'time_last_update' => (int)Date::now()->timestamp]);
        $this->planetService->reloadPlanet();
    }

    private function give(string $ref, int $amount = 1): void
    {
        resolve(ItemService::class)->add($this->currentUserId, $ref, $amount);
    }

    private function activate(string $ref): string
    {
        return resolve(ItemActivationService::class)->activate($this->player(), $this->planetService, $ref);
    }

    private function held(string $ref): int
    {
        return resolve(ItemService::class)->count($this->currentUserId, $ref);
    }

    /**
     * Every Orion item of the catalogue is an Orion booster item, and activating one starts the booster.
     */
    public function testOrionItemsStartTheBooster(): void
    {
        foreach (ItemConstants::ITEMS as $item) {
            $category = ItemConstants::TYPES[$item['type']]['category'];
            if (in_array($category, ['orion_resource_booster', 'orion_ship_booster', 'anomaly_computer', 'lithium_production'], true)) {
                $this->assertArrayHasKey($item['type'], OrionBoosterConstants::items());
            }
        }

        $this->give(self::ORION_RESOURCE_40_1W);
        try {
            $this->activate(self::ORION_RESOURCE_40_1W);
            $this->fail('Orion items must be refused while Orion is off.');
        } catch (RuntimeException) {
        }
        $this->assertSame(1, $this->held(self::ORION_RESOURCE_40_1W));

        resolve(SettingsService::class)->set('orion_enabled', 1);
        $this->activate(self::ORION_RESOURCE_40_1W);
        $this->assertEqualsWithDelta(1.4, resolve(OrionBoosterService::class)->getResourceRewardFactor($this->currentUserId), 1e-9);
        $this->assertSame(0, $this->held(self::ORION_RESOURCE_40_1W));
    }

    /**
     * A Platinum Metal Booster adds 40% of the mine production on its planet for a week; the same item extends it,
     * another tier is refused, and it ends after its time.
     */
    public function testMetalBoosterRaisesProductionAndRunsOut(): void
    {
        $this->planetSetObjectLevel('metal_mine', 20);
        $this->planetSetObjectLevel('solar_plant', 30);
        $this->planetService->updateResourceProductionStats();
        $before = $this->planetService->getMetalProductionPerHour();

        $this->give(self::PLATINUM_METAL_1W, 2);
        $this->give(self::GOLD_METAL_1W);
        $this->activate(self::PLATINUM_METAL_1W);
        $this->planetService->reloadPlanet();
        $boosted = $this->planetService->getMetalProductionPerHour();
        $this->assertGreaterThan($before * 1.3, $boosted);

        try {
            $this->activate(self::GOLD_METAL_1W);
            $this->fail('Another metal booster must be refused while one runs.');
        } catch (RuntimeException) {
        }
        $this->assertSame(1, $this->held(self::GOLD_METAL_1W));

        $this->activate(self::PLATINUM_METAL_1W);
        $expires = (int)DB::table('item_activations')->where('user_id', $this->currentUserId)->value('expires_at');
        $this->assertSame((int)Date::now()->timestamp + 14 * 86400, $expires);
        $this->assertSame([$expires], resolve(ItemActivationService::class)->expiriesBetween($this->currentUserId, 0, $expires + 1));

        $this->travel(15)->days();
        resolve(ItemActivationService::class)->flush();
        $this->planetService->updateResourceProductionStats();
        $this->assertEqualsWithDelta($before, $this->planetService->getMetalProductionPerHour(), 1);
    }

    /**
     * The same booster in another duration extends the running one.
     */
    public function testOtherDurationOfTheSameItemExtends(): void
    {
        $this->give(self::PLATINUM_METAL_1W);
        $this->give(self::PLATINUM_METAL_30D);
        $this->activate(self::PLATINUM_METAL_1W);
        $this->activate(self::PLATINUM_METAL_30D);
        $this->assertSame((int)Date::now()->timestamp + 37 * 86400, (int)DB::table('item_activations')->where('user_id', $this->currentUserId)->value('expires_at'));
    }

    /**
     * A booster that runs out in the middle of an accrual pays only until its expiry: 7 boosted days and 1 plain one.
     */
    public function testAccrualSplitsAtTheBoostersExpiry(): void
    {
        $this->planetSetObjectLevel('metal_mine', 20);
        $this->planetSetObjectLevel('solar_plant', 30);
        $this->planetSetObjectLevel('metal_store', 20);
        $this->planetService->updateResourceStorageStats();
        $this->planetService->updateResourceProductionStats();
        $plain = $this->planetService->getMetalProductionPerHour();

        $this->resetMetal(0);
        $this->give(self::PLATINUM_METAL_1W);
        $this->activate(self::PLATINUM_METAL_1W);
        $this->planetService->reloadPlanet();
        $boosted = $this->planetService->getMetalProductionPerHour();
        $metal = $this->planetService->metal()->get();

        $this->travel(8)->days();
        $this->planetService->updateResources();
        $this->assertEqualsWithDelta($metal + $boosted * 24 * 7 + $plain * 24, $this->planetService->metal()->get(), 50);
    }

    /**
     * A Scrap Merchant Offer sets the planet's offer to 81%; bargaining cannot lower it.
     */
    public function testScrapMerchantOffer(): void
    {
        $this->give(self::SCRAP_OFFER_81);
        $this->activate(self::SCRAP_OFFER_81);
        $this->assertSame(81, cache()->get('scrap_merchant_' . $this->planetService->getPlanetId())['offer_percentage']);
        $this->get('/merchant/scrap')->assertStatus(200)->assertSee('81%');
        $this->post('/merchant/scrap/bargain')->assertStatus(400);
        $this->assertSame(81, cache()->get('scrap_merchant_' . $this->planetService->getPlanetId())['offer_percentage']);
        // The cache is shared by parallel test processes whose planet ids overlap.
        cache()->forget('scrap_merchant_' . $this->planetService->getPlanetId());
    }

    /**
     * Moon Fields only work on a moon; refused on a planet, nothing is used up. Planet Fields add fields.
     */
    public function testFieldItems(): void
    {
        $this->give(self::GOLD_MOON_FIELDS);
        try {
            $this->activate(self::GOLD_MOON_FIELDS);
            $this->fail('Moon Fields must be refused on a planet.');
        } catch (RuntimeException $e) {
            $this->assertSame('You cannot activate this item on a planet!', $e->getMessage());
        }
        $this->assertSame(1, $this->held(self::GOLD_MOON_FIELDS));

        $fields = $this->planetService->getPlanetFieldMax();
        $this->give(self::PLATINUM_PLANET_FIELDS);
        $this->activate(self::PLATINUM_PLANET_FIELDS);
        $this->assertSame($fields + 20, $this->planetService->getPlanetFieldMax());
    }

    /**
     * Fleet and expedition slot items add slots; the expedition booster adds its percent.
     */
    public function testAccountItems(): void
    {
        $fleet = $this->player()->getFleetSlotsMax();
        $expedition = $this->player()->getExpeditionSlotsMax();
        $this->give(self::GOLD_FLEET_SLOTS_1W);
        $this->give(self::GOLD_EXPEDITION_SLOTS_1W);
        $this->give(self::EXPEDITION_BOOSTER_40_1W);
        $this->activate(self::GOLD_FLEET_SLOTS_1W);
        $this->activate(self::GOLD_EXPEDITION_SLOTS_1W);
        $this->activate(self::EXPEDITION_BOOSTER_40_1W);

        $this->assertSame($fleet + 6, $this->player()->getFleetSlotsMax());
        $this->assertSame($expedition + 3, $this->player()->getExpeditionSlotsMax());
        $this->assertSame(40, resolve(ItemActivationService::class)->accountValue($this->currentUserId, 'expedition_resource_booster'));
    }

    /**
     * A Metal Package adds a day of the metal production of all the player's planets, onto the planet it is used
     * on, as far as that planet's storage holds it.
     */
    public function testResourcePackage(): void
    {
        $this->planetSetObjectLevel('metal_mine', 20);
        $this->planetSetObjectLevel('solar_plant', 30);
        $this->planetSetObjectLevel('metal_store', 20);
        $this->planetService->updateResourceStorageStats();
        $this->planetService->updateResourceProductionStats();
        $this->resetMetal(0);
        $metal = $this->planetService->metal()->get();

        $perDay = 0.0;
        foreach ($this->player()->planets->all() as $planet) {
            if ($planet->isPlanet()) {
                $perDay += $planet->getMetalProductionPerHour() * 24;
            }
        }
        $package = resolve(ItemActivationService::class)->packageResources($this->player(), self::METAL_PACKAGE);
        $this->assertEqualsWithDelta($perDay, $package->metal->get(), 2);
        $this->assertSame(0.0, (float)$package->crystal->get());

        $this->give(self::METAL_PACKAGE);
        $this->activate(self::METAL_PACKAGE);
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metal + $perDay, $this->planetService->metal()->get(), 2);

        // Surpluses are lost: a nearly full storage only takes what fits.
        $this->planetService->updateResourceStorageStats();
        $storage = $this->planetService->metalStorage()->get();
        $this->resetMetal($storage - 1000);
        $this->give(self::METAL_PACKAGE);
        $this->activate(self::METAL_PACKAGE);
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($storage, $this->planetService->metal()->get(), 1);
    }

    /**
     * A "Metal Package (20 h)" adds 20 hours of production; Expedition Turbo shortens delays by 75%.
     */
    public function testArtefactShopItems(): void
    {
        $this->planetSetObjectLevel('metal_mine', 20);
        $this->planetSetObjectLevel('solar_plant', 30);
        $this->planetSetObjectLevel('metal_store', 20);
        $this->planetService->updateResourceStorageStats();
        $this->planetService->updateResourceProductionStats();
        $this->resetMetal(0);
        $metal = $this->planetService->metal()->get();
        $perHour = $this->planetService->getMetalProductionPerHour();

        $package = 'c8fb5bbcef926b0233b8158a0b0539878369a85c';
        $this->give($package);
        $this->activate($package);
        $this->planetService->reloadPlanet();
        $this->assertEqualsWithDelta($metal + $perHour * 20, $this->planetService->metal()->get(), 2);

        $turbo = '3a5c377b2caee7110f6e2ce8072d60510f2ef131';
        $this->give($turbo);
        $this->activate($turbo);
        $this->assertSame(75, resolve(ItemActivationService::class)->accountValue($this->currentUserId, 'expedition_turbo'));
    }

    /**
     * KRAKEN shortens the building under construction; without one it is refused and kept. NEWTRON shortens research.
     */
    public function testTimeReductions(): void
    {
        $this->give(self::KRAKEN_GOLD);
        try {
            $this->activate(self::KRAKEN_GOLD);
            $this->fail('KRAKEN must be refused without a building in progress.');
        } catch (RuntimeException $e) {
            $this->assertSame('There is no facility currently being built whose construction time can be shortened.', $e->getMessage());
        }
        $this->assertSame(1, $this->held(self::KRAKEN_GOLD));

        $this->planetAddResources(new Resources(100_000_000, 100_000_000, 100_000_000, 0));
        $this->planetSetObjectLevel('metal_mine', 30);
        $this->addResourceBuildRequest('metal_mine');
        $queue = BuildingQueue::query()->where('planet_id', $this->planetService->getPlanetId())->where('processed', 0)->firstOrFail();
        $end = (int)$queue->time_end;
        $this->activate(self::KRAKEN_GOLD);
        $this->assertSame(max((int)Date::now()->timestamp, $end - 21600), (int)$queue->fresh()?->time_end);

        $this->planetSetObjectLevel('research_lab', 10);
        $this->addResearchBuildRequest('energy_technology');
        $research = ResearchQueue::query()->where('planet_id', $this->planetService->getPlanetId())->where('processed', 0)->firstOrFail();
        $researchEnd = (int)$research->time_end;
        $this->give(self::NEWTRON_GOLD);
        $this->activate(self::NEWTRON_GOLD);
        $this->assertSame(max((int)Date::now()->timestamp, $researchEnd - 21600), (int)$research->fresh()?->time_end);
    }

    /**
     * DETROID shortens the current shipyard order: the units of the removed time are delivered at once.
     */
    public function testDetroidShortensTheShipyardOrder(): void
    {
        $this->give(self::DETROID_BRONZE);
        try {
            $this->activate(self::DETROID_BRONZE);
            $this->fail('DETROID must be refused without a shipyard order.');
        } catch (RuntimeException $e) {
            $this->assertSame('There is no spaceship currently being built whose construction time can be shortened.', $e->getMessage());
        }

        $this->planetAddResources(new Resources(100_000_000, 100_000_000, 100_000_000, 0));
        $this->planetSetObjectLevel('shipyard', 2);
        $this->playerSetResearchLevel('combustion_drive', 1);
        $this->addShipyardBuildRequest('light_fighter', 1000);
        $queue = UnitQueue::query()->where('planet_id', $this->planetService->getPlanetId())->where('processed', 0)->firstOrFail();
        $end = (int)$queue->time_end;
        $before = $this->planetService->getObjectAmount('light_fighter');

        $this->activate(self::DETROID_BRONZE);
        $this->planetService->reloadPlanet();
        $this->assertSame($end - 1800, (int)$queue->fresh()?->time_end);
        $this->assertGreaterThan($before, $this->planetService->getObjectAmount('light_fighter'));
        $this->assertSame(0, $this->held(self::DETROID_BRONZE));
    }

    /**
     * A class item changes the class without Dark Matter.
     */
    public function testClassItemChangesClassForFree(): void
    {
        $user = User::query()->findOrFail($this->currentUserId);
        $user->character_class = CharacterClass::COLLECTOR->value;
        $user->dark_matter = 1000;
        $user->save();

        $this->give(self::GENERAL);
        $this->activate(self::GENERAL);
        $user->refresh();
        $this->assertSame(CharacterClass::GENERAL->value, $user->character_class);
        $this->assertSame(1000, $user->dark_matter);
    }

    /**
     * The shop shows the inventory and the activate endpoint answers.
     */
    public function testShopInventoryAndEndpoint(): void
    {
        $this->give(self::GOLD_FLEET_SLOTS_1W);
        $this->get('/shop')->assertStatus(200)->assertSee('Gold Fleet Slots')->assertSee('js_activateItem', false);
        $this->post('/shop/activate', ['ref' => self::GOLD_FLEET_SLOTS_1W])->assertStatus(200)->assertJsonPath('error', false);
        $this->post('/shop/activate', ['ref' => self::GOLD_FLEET_SLOTS_1W])->assertJsonPath('error', true);
    }

    /**
     * A running booster shows in the overview's buff bar and in the Items row of the resource settings.
     */
    public function testActiveBoosterIsShown(): void
    {
        $this->planetSetObjectLevel('metal_mine', 20);
        $this->planetSetObjectLevel('solar_plant', 30);
        $this->planetService->updateResourceProductionStats();
        $this->give(self::PLATINUM_METAL_1W);
        $this->activate(self::PLATINUM_METAL_1W);

        $this->get('/overview')->assertStatus(200)
            ->assertSee('class="active_item r_epic tooltipHTML"', false)
            ->assertSee('Platinum Metal Booster|', false);

        $items = $this->get('/resources/settings')->assertStatus(200)->viewData('production_total')->items;
        $this->assertGreaterThan(0, $items->metal->get());
    }
}
