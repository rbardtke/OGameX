<?php

namespace Modules\Orion\Tests\Feature;

use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Services\LithiumConversionService;
use Modules\Orion\Services\OrionBoosterService;
use OGame\Models\Enums\ResourceType;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Lithium conversion by the Interstellar Anomaly Scanner, settled in the planet resource update.
 */
class LithiumConversionTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * The Orion module's tests run with the module enabled (it is off by default).
     *
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // No production of any resource, so stock changes come from the conversion alone.
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);
        $settings->set('basic_income_metal', 0);
        $settings->set('basic_income_crystal', 0);
        $settings->set('basic_income_deuterium', 0);
        $this->planetSetObjectLevel('metal_mine', 0);
        $this->planetSetObjectLevel('crystal_mine', 0);
        $this->planetSetObjectLevel('deuterium_synthesizer', 0);
        $this->planetSetObjectLevel('fusion_plant', 0);
        $this->planetService->update();
        $this->planetService->deductResources($this->planetService->getResources());
    }

    /**
     * IAS 10 at speed 1 makes floor(15.36 × 10 × 1.1^10) = 398 Lithium per hour at 100%; deuterium
     * pays 1 per Lithium.
     */
    public function test_deuterium_conversion_over_one_hour(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(0, 0, 5000, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(398, $this->getLithium());
        $this->assertEqualsWithDelta(5000 - 398, $this->planetService->deuterium()->get(), 1e-6);
    }

    /**
     * A Lithium Production Epic ×2 doubles the Lithium; the extra Lithium costs no deuterium (live).
     */
    public function test_lithium_production_booster_doubles_without_extra_cost(): void
    {
        resolve(OrionBoosterService::class)->activate($this->currentUserId, 'lithium_production_epic_x2', 7);
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(0, 0, 5000, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(2 * 398, $this->getLithium());
        $this->assertEqualsWithDelta(5000 - 398, $this->planetService->deuterium()->get(), 1e-6);
        $this->assertEqualsWithDelta(2 * 398, resolve(LithiumConversionService::class)->getCreditedLithiumPerHour($this->planetService), 1e-6);
    }

    /**
     * Metal pays 3 per Lithium; the workload scales the rate (50% of 398 per hour).
     */
    public function test_metal_conversion_at_half_workload(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(10000, 0, 0, 0));
        $this->planetService->setLithiumConversion(ResourceType::Metal, 5, true);

        $this->travel(2)->hours();
        $this->planetService->update();

        $this->assertSame(398, $this->getLithium());
        $this->assertEqualsWithDelta(10000 - 3 * 398, $this->planetService->metal()->get(), 1e-6);
    }

    /**
     * Crystal pays 2 per Lithium, cut by 0.05% per summed Catalytic Convertor level (100 levels: 5%).
     */
    public function test_catalytic_convertor_cuts_the_fee(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetSetObjectLevel('catalytic_convertor', 100);
        $this->planetAddResources(new Resources(0, 10000, 0, 0));
        $this->planetService->setLithiumConversion(ResourceType::Crystal, 10, true);

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(398, $this->getLithium());
        $this->assertEqualsWithDelta(10000 - 398 * 2 * 0.95, $this->planetService->crystal()->get(), 1e-6);
    }

    /**
     * IAS 27 at speed 10 converts 54,369 deuterium per hour into as much Lithium (live).
     */
    public function test_live_rate_at_speed_ten(): void
    {
        resolve(SettingsService::class)->set('economy_speed', 10);
        $this->planetService->update();
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 27);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(54369, $this->getLithium());
        $this->assertEqualsWithDelta(100000 - 54369, $this->planetService->deuterium()->get(), 1e-6);
    }

    /**
     * When the resource runs out, only what was there is converted.
     */
    public function test_stops_when_resource_runs_out(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(0, 0, 100, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(100, $this->getLithium());
        $this->assertEqualsWithDelta(0, $this->planetService->deuterium()->get(), 1e-6);
        $this->assertTrue($this->planetService->isLithiumConversionActive());
    }

    /**
     * Fractions of a Lithium are kept on the planet and credited once whole: IAS 1 at speed 1 makes
     * 16 per hour, settled in ten steps of 6 minutes (1.6 each).
     */
    public function test_fractions_accumulate(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 1);
        $this->planetAddResources(new Resources(0, 0, 1000, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);

        for ($i = 0; $i < 10; $i++) {
            $this->travel(6)->minutes();
            $this->planetService->update();
        }

        $this->assertSame(16, $this->getLithium());
        $this->assertEqualsWithDelta(1000 - 16, $this->planetService->deuterium()->get(), 1e-6);
    }

    /**
     * When the storage fills up, only what fits is converted and the conversion switches off until it
     * is switched on again (players).
     */
    public function test_switches_off_when_storage_is_full(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(0, 0, 5000, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);

        // Storage 168 × 398 = 66,864; leave room for 50.
        $this->setLithium(66864 - 50);

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(66864, $this->getLithium());
        $this->assertEqualsWithDelta(5000 - 50, $this->planetService->deuterium()->get(), 1e-6);
        $this->assertFalse($this->planetService->isLithiumConversionActive());

        // Stays off.
        $this->travel(1)->hours();
        $this->planetService->update();
        $this->assertEqualsWithDelta(5000 - 50, $this->planetService->deuterium()->get(), 1e-6);
    }

    /**
     * A stock above the storage (rewards) switches the conversion off without converting.
     */
    public function test_full_storage_switches_off_immediately(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(0, 0, 5000, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);
        $this->setLithium(100000);

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(100000, $this->getLithium());
        $this->assertEqualsWithDelta(5000, $this->planetService->deuterium()->get(), 1e-6);
        $this->assertFalse($this->planetService->isLithiumConversionActive());
    }

    /**
     * No conversion in vacation mode (live).
     */
    public function test_no_conversion_in_vacation_mode(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(0, 0, 5000, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);
        User::where('id', $this->currentUserId)->update(['vacation_mode' => true]);
        $this->planetService->getPlayer()?->getUser()->refresh();

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(0, $this->getLithium());
        $this->assertEqualsWithDelta(5000, $this->planetService->deuterium()->get(), 1e-6);
    }

    /**
     * No conversion when it is switched off or at 0% workload (without the Orion module:
     * OrionModuleDisabledTest).
     */
    public function test_no_conversion_when_off(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(0, 0, 5000, 0));

        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, false);
        $this->travel(1)->hours();
        $this->planetService->update();

        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 0, true);
        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(0, $this->getLithium());
        $this->assertEqualsWithDelta(5000, $this->planetService->deuterium()->get(), 1e-6);
    }

    /**
     * The other planets' scanners raise the storage but do not convert on this planet's update.
     */
    public function test_only_the_updated_planet_converts(): void
    {
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        $this->planetAddResources(new Resources(0, 0, 5000, 0));
        $this->planetService->setLithiumConversion(ResourceType::Deuterium, 10, true);

        $other = Planet::where('user_id', $this->currentUserId)->where('id', '!=', $this->planetService->getPlanetId())->firstOrFail();
        $other->interstellar_anomaly_scanner = 10;
        $other->lithium_conversion_active = true;
        $other->save();

        $this->travel(1)->hours();
        $this->planetService->update();

        $this->assertSame(398, $this->getLithium());
    }

    /**
     * The production simulation keeps production and conversion in step.
     */
    public function test_simulate(): void
    {
        $service = resolve(LithiumConversionService::class);

        // Production 100/h covers a drain of 60/h: the stock grows by 40/h, up to the storage.
        $this->assertSame([1400.0, 600.0], $service->simulate(1000, 5000, 100, 60, 10));
        $this->assertSame([5000.0, 600.0], $service->simulate(4800, 5000, 100, 60, 10));

        // Drain 100/h outruns production 40/h: the stock of 300 lasts 5 hours, then only 40/h converts.
        $this->assertSame([0.0, 500.0 + 40.0 * 5], $service->simulate(300, 5000, 40, 100, 10));

        // Above the storage only the drain works until the stock is back at the storage.
        $this->assertSame([5500.0, 500.0], $service->simulate(6000, 5000, 100, 100, 5));
        $this->assertSame([5000.0, 1000.0 + 100.0 * 2], $service->simulate(6000, 5000, 100, 100, 12));
    }

    private function getLithium(): int
    {
        return (int) User::where('id', $this->currentUserId)->value('lithium');
    }

    private function setLithium(int $amount): void
    {
        User::where('id', $this->currentUserId)->update(['lithium' => $amount]);
    }
}
