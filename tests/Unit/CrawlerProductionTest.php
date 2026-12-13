<?php

namespace Tests\Unit;

use Illuminate\Contracts\Container\BindingResolutionException;
use OGame\Enums\CharacterClass;
use OGame\Services\ObjectService;
use Tests\UnitTestCase;

/**
 * Test that the Crawler production bonus system works correctly.
 */
class CrawlerProductionTest extends UnitTestCase
{
    /**
     * Helper method to get configured metal mine object for production calculation.
     */
    private function getConfiguredMetalMine(): \OGame\GameObjects\Models\BuildingObject
    {
        $objectService = resolve(ObjectService::class);
        $metalMine = $objectService->getObjectById(1); // Metal Mine
        assert($metalMine instanceof \OGame\GameObjects\Models\BuildingObject);
        $metalMine->production->planetService = $this->planetService;
        $metalMine->production->playerService = $this->playerService;
        $metalMine->production->characterClassService = app(\OGame\Services\CharacterClassService::class);
        $metalMine->production->universe_speed = $this->settingsService->economySpeed();
        return $metalMine;
    }

    /**
     * Test that crawlers provide production bonus.
     *
     * @throws BindingResolutionException
     */
    public function testCrawlersProvideProductionBonus(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'crystal_mine' => 10,
            'deuterium_synthesizer' => 10,
            'crawler' => 100,
        ]);

        // Get production for metal mine
        $metalMine = $this->getConfiguredMetalMine();
        $productionIndex = $metalMine->production->calculate(10);

        // Each crawler provides 0.02% bonus (100 crawlers = 2% bonus)
        // Crawler bonus should be > 0 for metal (only metal mine produces metal)
        $this->assertGreaterThan(0, $productionIndex->crawler->metal->get(), 'Crawlers should provide metal production bonus');
    }

    /**
     * Test that crawler bonus is limited by max usable crawlers.
     *
     * @throws BindingResolutionException
     */
    public function testCrawlerBonusLimitedByMaxUsable(): void
    {
        // Build low level mines (level 5 each = 15 total * 8 = 120 max crawlers)
        $this->createAndSetPlanetModel([
            'metal_mine' => 5,
            'crystal_mine' => 5,
            'deuterium_synthesizer' => 5,
            'crawler' => 200, // More than max usable
        ]);

        // Get production with 200 crawlers
        $metalMine = $this->getConfiguredMetalMine();
        $productionIndexWith200 = $metalMine->production->calculate(5);

        // Now test with exactly max crawlers (120)
        $this->createAndSetPlanetModel([
            'metal_mine' => 5,
            'crystal_mine' => 5,
            'deuterium_synthesizer' => 5,
            'crawler' => 120,
        ]);
        $productionIndexWith120 = $metalMine->production->calculate(5);

        // Both should have the same crawler bonus because max is 120
        $this->assertEquals(
            $productionIndexWith120->crawler->metal->get(),
            $productionIndexWith200->crawler->metal->get(),
            'Crawler bonus should be capped at max usable crawlers'
        );
    }

    /**
     * Test that Collector class gets +50% crawler bonus.
     *
     * @throws BindingResolutionException
     */
    public function testCollectorClassCrawlerBonus(): void
    {
        // Test with non-Collector class
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'crystal_mine' => 10,
            'deuterium_synthesizer' => 10,
            'crawler' => 100,
        ]);

        $user = $this->playerService->getUser();
        $user->character_class = CharacterClass::GENERAL->value;
        // Don't save - this is a dummy user for unit tests

        $metalMine = $this->getConfiguredMetalMine();
        $productionNonCollector = $metalMine->production->calculate(10);
        $nonCollectorBonus = $productionNonCollector->crawler->metal->get();

        // Now test with Collector class
        $user->character_class = CharacterClass::COLLECTOR->value;
        // Don't save - this is a dummy user for unit tests

        $productionCollector = $metalMine->production->calculate(10);
        $collectorBonus = $productionCollector->crawler->metal->get();

        // Collector should get 1.5x the crawler bonus
        $this->assertGreaterThan(
            $nonCollectorBonus,
            $collectorBonus,
            'Collector class should get higher crawler bonus'
        );

        // The collector multiplier is applied to the base calculation before flooring,
        // so we can't just multiply the already-floored non-collector bonus.
        // Instead, verify that the ratio is approximately 1.5x (within rounding tolerance)
        $ratio = $collectorBonus / $nonCollectorBonus;
        $this->assertGreaterThanOrEqual(
            1.4,
            $ratio,
            'Collector should get at least 1.4x crawler bonus'
        );
        $this->assertLessThanOrEqual(
            1.6,
            $ratio,
            'Collector should get at most 1.6x crawler bonus'
        );
    }

    /**
     * Test that crawlers do not provide bonus without mines.
     *
     * @throws BindingResolutionException
     */
    public function testCrawlersRequireMines(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine' => 0,
            'crystal_mine' => 0,
            'deuterium_synthesizer' => 0,
            'crawler' => 100,
        ]);

        // Get production (mines are level 0)
        $metalMine = $this->getConfiguredMetalMine();
        $productionIndex = $metalMine->production->calculate(0);

        // Crawler bonus should be 0 because max usable crawlers is 0
        $this->assertEquals(0, $productionIndex->crawler->metal->get(), 'Crawlers should not work without mines');
    }

    /**
     * Test max usable crawlers calculation formula.
     *
     * @throws BindingResolutionException
     */
    public function testMaxUsableCrawlersFormula(): void
    {
        // Max crawlers = (10 + 8 + 6) * 8 = 192
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'crystal_mine' => 8,
            'deuterium_synthesizer' => 6,
            'crawler' => 192,
        ]);

        $metalMine = $this->getConfiguredMetalMine();
        $productionWith192 = $metalMine->production->calculate(10);

        // Now test with 1 more crawler (should not increase bonus)
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'crystal_mine' => 8,
            'deuterium_synthesizer' => 6,
            'crawler' => 193,
        ]);
        $productionWith193 = $metalMine->production->calculate(10);

        // Bonus should be the same
        $this->assertEquals(
            $productionWith192->crawler->metal->get(),
            $productionWith193->crawler->metal->get(),
            'Max usable crawlers should be (metal + crystal + deuterium levels) * 8'
        );
    }

    /**
     * Test that crawler bonus is included in total production.
     *
     * @throws BindingResolutionException
     */
    public function testCrawlerBonusInTotalProduction(): void
    {
        // Test without crawlers
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'crystal_mine' => 10,
            'deuterium_synthesizer' => 10,
            'crawler' => 0,
        ]);

        $metalMine = $this->getConfiguredMetalMine();
        $productionWithout = $metalMine->production->calculate(10);
        $totalWithout = $productionWithout->total->metal->get();

        // Test with crawlers
        $this->createAndSetPlanetModel([
            'metal_mine' => 10,
            'crystal_mine' => 10,
            'deuterium_synthesizer' => 10,
            'crawler' => 100,
        ]);
        $productionWith = $metalMine->production->calculate(10);
        $totalWith = $productionWith->total->metal->get();

        // Total production should increase
        $this->assertGreaterThan(
            $totalWithout,
            $totalWith,
            'Total production should include crawler bonus'
        );

        // Increase should equal crawler bonus
        $increase = $totalWith - $totalWithout;
        $this->assertEquals(
            $productionWith->crawler->metal->get(),
            $increase,
            'Total production increase should equal crawler bonus'
        );
    }

    /**
     * The total crawler bonus is capped at 50% (wiki), including the Collector multiplier and overload.
     *
     * @throws BindingResolutionException
     */
    public function testCrawlerBonusCappedAtFiftyPercent(): void
    {
        $this->settingsService->set('economy_speed', 8);

        // Mines 47/47/47: max usable crawlers = 141 * 8 = 1128.
        // Collector at 150%: 1128 * 0.02% * 1.5 * 1.5 = 50.76% -> capped at 50%.
        $this->createAndSetPlanetModel([
            'planet' => 5, // no position bonus
            'metal_mine' => 47,
            'crystal_mine' => 47,
            'deuterium_synthesizer' => 47,
            'crawler' => 1128,
            'crawler_percent' => 15,
        ]);

        $user = $this->playerService->getUser();
        $user->character_class = CharacterClass::COLLECTOR->value;

        $metalMine = $this->getConfiguredMetalMine();
        $productionIndex = $metalMine->production->calculate(47);

        $mine = $productionIndex->mine->metal->get();
        $this->assertEquals(0, $productionIndex->planet_slot->metal->get());
        $this->assertEquals(floor($mine * 0.5), $productionIndex->crawler->metal->get());
        // Metal mine 47 at economy speed 8: 30 * 47 * 1.1^47 * 8 = 994,867.63 -> 50% = 497,433.
        $this->assertEquals(497433, $productionIndex->crawler->metal->get());

        // Mines 47/47/47 with 1000 crawlers: 1000 * 0.02% * 1.5 * 1.5 = 45%, below the cap.
        $this->createAndSetPlanetModel([
            'planet' => 5,
            'metal_mine' => 47,
            'crystal_mine' => 47,
            'deuterium_synthesizer' => 47,
            'crawler' => 1000,
            'crawler_percent' => 15,
        ]);
        $productionIndex = $metalMine->production->calculate(47);

        $this->assertEquals(floor($mine * 0.45), $productionIndex->crawler->metal->get());
        // 994,867.63 * 45% = 447,690.
        $this->assertEquals(447690, $productionIndex->crawler->metal->get());
    }
}
