<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Enums\Officer;
use OGame\Facades\AppUtil;
use OGame\Factories\PlayerServiceFactory;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Stored per-hour production (fractional, as live OGame) drives accrual and the resource settings page.
 */
class ProductionAccrualTest extends IsolatedAccountTestCase
{
    private function player(): PlayerService
    {
        return resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
    }

    private function planet(): PlanetService
    {
        return $this->player()->planets->current();
    }

    /**
     * Metal mine 10 with plasma technology 1 at economy speed 8 on the test planet's position:
     * basic trunc(30 * 8 * pos) + trunc(30 * 8 * pos * 10 * 1.1^10) * 1.01.
     */
    private function expectedMetalPerHour(float $mineBonus = 0.0): float
    {
        $planet = $this->planet();
        $position = $planet->getPlanetCoordinates()->position;
        $positionBonus = $planet->getProductionForPositionBonuses($position)['metal'];

        $basic = floor(30 * 8 * $positionBonus);
        $base = floor(30 * 8 * $positionBonus * 10 * 1.1 ** 10);

        return $basic + $base * (1 + 0.01 + $mineBonus);
    }

    private function setUpMine(): void
    {
        $this->planetSetObjectLevel('metal_mine', 10);
        $this->planetSetObjectLevel('solar_plant', 20);
        $this->planetSetObjectLevel('metal_store', 10);
        $this->playerSetResearchLevel('plasma_technology', 1);
    }

    public function testFractionalProductionAccruesExactly(): void
    {
        $this->setUpMine();

        $planet = $this->planet();
        $planet->update();
        $perHour = $planet->getMetalProductionPerHour();

        $this->assertEqualsWithDelta($this->expectedMetalPerHour(), $perHour, 0.000001);
        $this->assertNotEquals(floor($perHour), $perHour, 'The test needs a fractional rate.');

        $metalBefore = $this->planet()->metal()->get();
        $this->travel(1)->hours();
        $planet = $this->planet();
        $planet->update();

        $this->assertEqualsWithDelta($metalBefore + $perHour, $planet->metal()->get(), 0.000001);

        // The resource settings page shows the same stored value, truncated.
        $response = $this->get(route('resources.settings'));
        $response->assertStatus(200);
        $response->assertSee(AppUtil::formatNumberLong(floor($perHour)));
    }

    /**
     * A Geologist hired for 1 hour pays its +10% only for that hour of a 3-hour interval.
     */
    public function testOfficerExpiryInsideIntervalStopsBonus(): void
    {
        $this->setUpMine();
        $this->player()->setOfficerUntil(Officer::GEOLOGIST, Date::now()->addHour());

        $planet = $this->planet();
        $planet->update();
        $rateWithGeologist = $planet->getMetalProductionPerHour();
        $this->assertEqualsWithDelta($this->expectedMetalPerHour(0.1), $rateWithGeologist, 0.000001);

        $metalBefore = $planet->metal()->get();
        $this->travel(3)->hours();
        $planet = $this->planet();
        $planet->update();
        $rateWithout = $planet->getMetalProductionPerHour();

        $this->assertEqualsWithDelta($this->expectedMetalPerHour(), $rateWithout, 0.000001);
        $this->assertEqualsWithDelta($metalBefore + $rateWithGeologist + 2 * $rateWithout, $planet->metal()->get(), 0.000001);
    }
}
