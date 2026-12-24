<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Enums\Officer;
use OGame\Facades\AppUtil;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\BuildingQueue;
use OGame\Models\ItemActivation;
use OGame\Services\ItemActivationService;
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
     * Metal mine (level 10) with plasma technology 1 at economy speed 8 on the test planet's position:
     * basic trunc(30 * 8 * pos) + trunc(30 * 8 * pos * 10 * 1.1^10) * 1.01.
     */
    private function expectedMetalPerHour(float $mineBonus = 0.0, int $level = 10): float
    {
        $planet = $this->planet();
        $position = $planet->getPlanetCoordinates()->position;
        $positionBonus = $planet->getProductionForPositionBonuses($position)['metal'];

        $basic = floor(30 * 8 * $positionBonus);
        $base = floor(30 * 8 * $positionBonus * $level * 1.1 ** $level);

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

    /**
     * A mine that ended while the player was away produces with the Geologist and the booster of that time, each until
     * it runs out.
     */
    public function testBuildingEndedInThePastProducesWithTheBonusesOfThatTime(): void
    {
        $this->setUpMine();
        $start = (int)Date::now()->timestamp;
        $this->player()->setOfficerUntil(Officer::GEOLOGIST, Date::now()->addHours(3));
        $planet = $this->planet();
        ItemActivation::query()->create([
            'user_id' => $this->currentUserId,
            'planet_id' => $planet->getPlanetId(),
            'item_ref' => 'a83cfdc15b8dba27c82962d57e50d8101d263cfb', // Platinum Metal Booster, +40%
            'kind' => 'production_booster:metal',
            'activated_at' => $start,
            'expires_at' => $start + 4 * 3600,
        ]);
        resolve(ItemActivationService::class)->flush();
        $order = new BuildingQueue();
        $order->planet_id = $planet->getPlanetId();
        $order->object_id = 1;
        $order->object_level_target = 11;
        $order->is_downgrade = false;
        $order->building = 1;
        $order->time_start = $start;
        $order->time_duration = 3600;
        $order->time_end = $start + 3600;
        $order->save();
        $planet->update();
        $this->assertEqualsWithDelta($this->expectedMetalPerHour(0.5), $planet->getMetalProductionPerHour(), 0.000001);

        $metalBefore = $planet->metal()->get();
        $this->travel(5)->hours();
        $planet = $this->planet();
        $planet->update();

        $expected = $this->expectedMetalPerHour(0.5) + 2 * $this->expectedMetalPerHour(0.5, 11)
            + $this->expectedMetalPerHour(0.4, 11) + $this->expectedMetalPerHour(0.0, 11);
        $this->assertEqualsWithDelta($metalBefore + $expected, $planet->metal()->get(), 0.0001);
        $this->assertEqualsWithDelta($this->expectedMetalPerHour(0.0, 11), $planet->getMetalProductionPerHour(), 0.000001);
    }
}
