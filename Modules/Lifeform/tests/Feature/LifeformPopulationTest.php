<?php

namespace Modules\Lifeform\Tests\Feature;

use Modules\Lifeform\Services\LifeformPopulationService;
use Modules\Lifeform\Services\LifeformService;
use Modules\Orion\GameConstants\OrionConstants;
use OGame\Enums\LifeformSpecies;
use OGame\Facades\AppUtil;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\User;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Lifeform population and food, checked against a live Rock'tal planet (economy x10): Meditation Enclave 75,
 * Crystal Farm 79, Rune Forge 16, Oriktorium 11. Live: living space 26,725,323,543, food made 41,727.464/s, food
 * storage 39,930,924, growth 219,930.67/s, food per lifeform 1.40895184e-6/s, T2 4,276,051,766, T3 470,365,694.
 */
class LifeformPopulationTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * Needs the Orion module as well (off by default).
     *
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    private LifeformPopulationService $population;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 10);
        $this->population = resolve(LifeformPopulationService::class);

        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        foreach ([12101 => 75, 12102 => 79, 12104 => 16, 12105 => 11] as $id => $level) {
            $this->planetService->setLifeformLevel($id, $level);
        }
    }

    private function planet(): PlanetService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true)->planets->getById($this->planetService->getPlanetId());
    }

    public function testFiguresMatchLive(): void
    {
        $planet = $this->planet();

        $this->assertSame(26725323543.0, $this->population->getLivingSpace($planet));
        $this->assertEqualsWithDelta(41727.464, $this->population->getFoodProductionPerHour($planet) / 3600, 0.001);
        $this->assertSame(39930924.0, $this->population->getFoodStorage($planet));
        $this->assertEqualsWithDelta(219930.67, $this->population->getGrowthPerHour($planet) / 3600, 0.01);
        $this->assertEqualsWithDelta(1.40895184e-6, $this->population->getFoodPerLifeformPerHour($planet) / 3600, 1e-14);
        // Live "Satisfied" 29,615,961,727; the master data gives 29,615,961,811.
        $this->assertEqualsWithDelta(29615961811, $this->population->getCapableToFeed($planet), 1);

        // A planet never settled counts as full.
        $this->assertSame([1 => 26725323543.0, 2 => 4276051766.0, 3 => 470365694.0], $this->population->getTierPopulations($planet));
    }

    /**
     * The resource bar shows population and food short ("26.725Bn", "39.93Mn") like metal, crystal and deuterium,
     * red at their maximum, with the full values in the tooltips, and hands the ticker their per-second rates.
     */
    public function testResourceBarTilesAreShortRedWhenFullAndTick(): void
    {
        $response = $this->get('/overview')->assertStatus(200);
        $response->assertSee('<span id="resources_population" data-raw="26725323543" class="overmark">26.725Bn</span>', false);
        $response->assertSee('<span id="resources_food" data-raw="39930924" class="overmark">39.93Mn</span>', false);
        // Full values in the tooltips.
        $response->assertSee('26,725,323,543');
        $response->assertSee('39,930,924');
        // Ticker data: living space, growth and food per second.
        $html = (string)$response->getContent();
        $this->assertSame(1, preg_match('/"population": \{\s*"amount": ([0-9.eE+-]+),\s*"storage": ([0-9.eE+-]+),\s*"growthRate": ([0-9.eE+-]+),/', $html, $population), 'No population ticker data.');
        $this->assertEqualsWithDelta(26725323543, (float)($population[2] ?? 0), 1);
        $this->assertEqualsWithDelta(219930.67, (float)($population[3] ?? 0), 0.01);
        $this->assertSame(1, preg_match('/"food": \{\s*"amount": ([0-9.eE+-]+),\s*"storage": ([0-9.eE+-]+),\s*"production": ([0-9.eE+-]+),/', $html, $food), 'No food ticker data.');
        $this->assertEqualsWithDelta(39930924, (float)($food[2] ?? 0), 1);
        $this->assertEqualsWithDelta(41727.464, (float)($food[3] ?? 0), 0.001);

        // Below its maximum population is white, from 90% orange.
        $this->planetService->setLifeformPopulationAndFood(26725323543.0 * 0.95, 1000.0);
        $response = $this->get('/overview')->assertStatus(200);
        $response->assertSee('class="middlemark">25.389Bn</span>', false);
        $response->assertSee('<span id="resources_food" data-raw="1000" class="">1,000</span>', false);
    }

    public function testResourceBarNumberFormat(): void
    {
        $this->assertSame('26.725Bn', AppUtil::formatNumberResourceBar(26725323543));
        $this->assertSame('39.93Mn', AppUtil::formatNumberResourceBar(39930924));
        $this->assertSame('97.522Mn', AppUtil::formatNumberResourceBar(97522999.9));
        $this->assertSame('13Mn', AppUtil::formatNumberResourceBar(13000000));
        $this->assertSame('999,999', AppUtil::formatNumberResourceBar(999999.7));
        $this->assertSame('overmark', AppUtil::storageClass(100, 100));
        $this->assertSame('middlemark', AppUtil::storageClass(90, 100));
        $this->assertSame('', AppUtil::storageClass(89, 100));
    }

    public function testSettlementKeepsAFedPopulationFull(): void
    {
        $planet = $this->planet();
        $this->population->settle($planet, 5.0);

        $this->assertSame(26725323543.0, $planet->getLifeformPopulation());
        $this->assertSame(39930924.0, $planet->getLifeformFood());
    }

    /**
     * Without a farm the stock runs out, then the population shrinks at its growth rate (791,750,400.8 per hour).
     */
    public function testStarvationShrinksThePopulation(): void
    {
        $this->planetService->setLifeformLevel(12102, 0);
        $planet = $this->planet();
        $planet->setLifeformPopulationAndFood(26725323543.0, 1000.0, false);

        $this->population->settle($planet, 2.0);

        $this->assertSame(0.0, $planet->getLifeformFood());
        $this->assertEqualsWithDelta(26725323543.0 - 2 * 791750400.81, $planet->getLifeformPopulation(), 1000);
    }

    public function testNewSpeciesStartsWithoutPopulationAndGrows(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Humans);
        resolve(LifeformService::class)->switchSpecies($this->planet(), LifeformSpecies::Rocktal);

        $planet = $this->planet();
        $this->assertSame(0.0, $planet->getLifeformPopulation());

        $this->population->settle($planet, 1.0);
        $this->assertEqualsWithDelta(791750400.81, $planet->getLifeformPopulation(), 1);
    }

    /**
     * Slot 18 needs 448,000,000 T3. With Oriktorium 9, T3 is 9% of T2: 384,844,658, so the slot is deactivated;
     * with Oriktorium 11 (470,365,694) it is active. Without the universe setting every slot is active.
     */
    public function testResearchNeedsThePopulationOfItsTier(): void
    {
        $lifeforms = resolve(LifeformService::class);
        $this->planetService->setLifeformLevel(12218, 10);
        $this->assertSame(10, $lifeforms->getResearchLevel($this->planet(), 12218));

        $this->planetService->setLifeformLevel(12105, 9);
        $this->assertSame(384844658.0, $this->population->getTierPopulations($this->planet())[3]);
        $this->assertSame(0, $lifeforms->getResearchLevel($this->planet(), 12218));

        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->assertSame(10, $lifeforms->getResearchLevel($this->planet(), 12218));
    }

    /**
     * The scanner converts 100 food per Lithium: IAS 35 at economy x10 makes 151,078 Lithium per hour, so it
     * converts 15,107,800 food per hour (live 3,837.80/s with a Catalytic Convertor cut).
     */
    public function testScannerConvertsFood(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 35);
        $this->planetService->setLithiumConversionFood(10, true);
        $this->planetService->update();
        User::where('id', $this->currentUserId)->update(['lithium' => 0]);

        $this->travel(1)->hours();
        $planet = $this->planet();
        $planet->update();

        $lithium = (int)User::where('id', $this->currentUserId)->value('lithium');
        $this->assertSame(151078, $lithium);
        $this->get('/overview')->assertStatus(200)->assertSee('resources_food')->assertSee('resources_population');
    }

    public function testResearchPageShowsTierPopulationsAndResets(): void
    {
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        resolve(LifeformService::class)->placeResearch($this->planet(), 1, 13201);

        $this->get('/lifeform/research')->assertStatus(200)
            ->assertSee('26,725,323,543')
            ->assertSee('4,276,051,766')
            ->assertSee('470,365,694')
            ->assertSee('Reset Tier 1');

        $this->post('/lifeform/reset-tier', ['_token' => csrf_token(), 'tier' => 1, 'return' => 'research'])
            ->assertRedirect(route('lifeform.research'))
            ->assertSessionMissing('error');
        // Live: the tier's slots are emptied (levels kept) and chosen again; the old choice can be restored.
        $this->assertSame(0, resolve(LifeformService::class)->getSlotPick($this->planet(), LifeformSpecies::Rocktal, 1));
        $this->post('/lifeform/reset-tier', ['_token' => csrf_token(), 'tier' => 1, 'restore' => 1, 'return' => 'research'])
            ->assertSessionMissing('error');
        $this->assertSame(13201, resolve(LifeformService::class)->getSlotPick($this->planet(), LifeformSpecies::Rocktal, 1));
    }
}
