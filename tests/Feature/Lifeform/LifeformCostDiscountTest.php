<?php

namespace Tests\Feature\Lifeform;

use OGame\Enums\LifeformQueueKind;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Resources;
use OGame\Services\LifeformQueueService;
use OGame\Services\LifeformService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform cost discounts, applied per level as floor(raw * (1 - discount)) on the unrounded cost, at most 99%;
 * points and build times keep the full price. Values 3rd-party (Improved Stellarator matches the live bonuses page).
 */
class LifeformCostDiscountTest extends IsolatedAccountTestCase
{
    private LifeformService $lifeformService;

    protected function setUp(): void
    {
        parent::setUp();

        resolve(SettingsService::class)->set('lifeforms_enabled', 1);

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->lifeformService = resolve(LifeformService::class);
    }

    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    private function second(): PlanetService
    {
        $this->assertNotNull($this->secondPlanetService);

        return $this->secondPlanetService;
    }

    /**
     * @param array{float, float, float} $expected
     */
    private function assertPrice(array $expected, Resources $price): void
    {
        $this->assertSame($expected, [$price->metal->get(), $price->crystal->get(), $price->deuterium->get()]);
    }

    /**
     * Megalith 5: -5% on every Rock'tal building of its planet, itself included.
     * Magma Forge 3: 10000/8000/1000 * 1.4^2 * 3 = 58800/47040/5880 -> 55860/44688/5586.
     * Megalith 6: 50000/35000/15000 * 1.5^5 * 6 = 2278125/1594687.5/683437.5 -> 2164218/1514953/649265.
     */
    public function testMegalithDiscountsRocktalBuildings(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12108, 5);

        $this->assertEqualsWithDelta(0.05, $this->lifeformService->getCostReduction($this->planetService, 12106), 1e-15);
        $this->assertPrice([55860.0, 44688.0, 5586.0], $this->lifeformService->getPrice($this->planetService, 12106, 3));
        $this->assertPrice([2164218.0, 1514953.0, 649265.0], $this->lifeformService->getPrice($this->planetService, 12108, 6));

        // Not on lifeform research, not on mines, and not once another species is active.
        $this->assertSame(0.0, $this->lifeformService->getCostReduction($this->planetService, 12207));
        $this->assertSame(0.0, $this->lifeformService->getCostReduction($this->planetService, 1));
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        $this->assertPrice([58800.0, 47040.0, 5880.0], $this->lifeformService->getPrice($this->planetService, 12106, 3));
    }

    /**
     * The lifeform queue pays the discounted price; points count the full price.
     */
    public function testQueuePaysDiscountedPricePointsKeepFullPrice(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12108, 5);
        $this->planetService->setLifeformLevel(12106, 2);
        $this->planetAddResources(new Resources(1000000, 1000000, 1000000, 0));

        $queue = resolve(LifeformQueueService::class);
        $queue->add($this->planetService, 12106);
        $item = $queue->getCurrentItem($this->planetService, LifeformQueueKind::Building);
        $this->assertNotNull($item);
        $this->assertSame([55860.0, 44688.0, 5586.0], [$item->metal, $item->crystal, $item->deuterium]);

        // Points: Magma Forge 1 + 2 at full price (10000/8000/1000 and 28000/22400/2800), Megalith 1-5 at full price.
        $megalith = 0;
        for ($level = 1; $level <= 5; $level++) {
            $megalith += ObjectService::getLifeformObjectById(12108)->price->forLevel($level)->sum();
        }
        $this->assertEqualsWithDelta(19000 + 53200 + $megalith, $this->lifeformService->getPlayerPointsCost($this->player())['buildings'], 1e-6);
    }

    /**
     * Mineral Research Centre 20: -10% on the planet's mines, taken off the unrounded cost. Metal mine 2:
     * 60 * 1.5 = 90 -> 81 and 15 * 1.5 = 22.5 -> floor(20.25) = 20 (not floor(22 * 0.9) = 19). The solar plant is
     * not discounted; the build time keeps the full price.
     */
    public function testMineralResearchCentreDiscountsMines(): void
    {
        $this->planetSetObjectLevel('metal_mine', 1);
        $timeBefore = $this->planetService->getBuildingConstructionTime('metal_mine');
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12111, 20);

        $this->assertPrice([81.0, 20.0, 0.0], ObjectService::getObjectPrice('metal_mine', $this->planetService));
        $this->assertPrice([90.0, 22.0, 0.0], ObjectService::getObjectFullPrice('metal_mine', $this->planetService));
        $this->assertPrice([75.0, 30.0, 0.0], ObjectService::getObjectPrice('solar_plant', $this->planetService));
        $this->assertSame($timeBefore, $this->planetService->getBuildingConstructionTime('metal_mine'));

        // Only on its own planet.
        $this->assertSame(0.0, $this->lifeformService->getCostReduction($this->second(), 1));
    }

    /**
     * Rune Technologium (Rock'tal research building): -0.25% per level from level 2 on lifeform research of its
     * planet. Level 1: none. Level 9: -2.25%; Depth Sounding 3 = 70000/40000/20000 * 1.5^2 * 3 =
     * 472500/270000/135000 -> 461868/263925/131962.
     */
    public function testResearchBuildingDiscountsLifeformResearch(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12103, 1);
        $this->assertSame(0.0, $this->lifeformService->getCostReduction($this->planetService, 12207));

        $this->planetService->setLifeformLevel(12103, 9);
        $this->assertPrice([461868.0, 263925.0, 131962.0], $this->lifeformService->getPrice($this->planetService, 12207, 3));
        // Any species' research researched on the planet; not lifeform buildings.
        $this->assertEqualsWithDelta(0.0225, $this->lifeformService->getCostReduction($this->planetService, 13206), 1e-15);
        $this->assertSame(0.0, $this->lifeformService->getCostReduction($this->planetService, 12106));
    }

    /**
     * Improved Stellarator 10 on two Rock'tal planets with Rock'tal XP 20: 2 * 0.0015 * 10 * 1.02 = -3.06% on plasma
     * technology: level 1 2000/4000/1000 -> 1938/3877/969.
     */
    public function testImprovedStellaratorDiscountsPlasma(): void
    {
        $this->planetSetObjectLevel('research_lab', 4);
        $timeBefore = $this->planetService->getTechnologyResearchTime('plasma_technology');

        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->second()->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12209, 10);
        $this->second()->setLifeformLevel(12209, 10);
        $this->lifeformService->setXpLevel($this->player(), LifeformSpecies::Rocktal, 20);

        $planet = $this->player()->planets->getById($this->planetService->getPlanetId());
        $this->assertPrice([1938.0, 3877.0, 969.0], ObjectService::getObjectPrice('plasma_technology', $planet));
        // The time keeps the full price; only the Stellarator's own time cut (0.3% per level: 2 * 0.003 * 10 * 1.02
        // = 6.12%) shortens it: 540 s -> 506 s.
        $this->assertSame(540.0, $timeBefore);
        $this->assertSame(506.0, $planet->getTechnologyResearchTime('plasma_technology'));
        $this->assertPrice([0.0, 800.0, 400.0], ObjectService::getObjectPrice('energy_technology', $planet));
    }

    /**
     * The Improved Stellarator discount is capped at 50%: level 400 (0.0015 * 400 = 60%) gives 1000/2000/500.
     */
    public function testImprovedStellaratorCap(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12209, 400);

        $planet = $this->player()->planets->getById($this->planetService->getPlanetId());
        $this->assertPrice([1000.0, 2000.0, 500.0], ObjectService::getObjectPrice('plasma_technology', $planet));
    }
}
