<?php

namespace Modules\Orion\Tests\Feature;

use OGame\Models\Planet;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Live gives every planet 50 more fields for the Interstellar Anomaly Scanner: with Orion on, an admin setting that
 * is on by default.
 */
class IasExtraFieldsTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    public function testPlanetsGetFiftyFields(): void
    {
        $base = (int)Planet::where('id', $this->planetService->getPlanetId())->value('field_max');
        $this->assertTrue(resolve(SettingsService::class)->orionIasExtraFields());
        $this->assertSame($base + 50, $this->planetService->getPlanetFieldMax());

        resolve(SettingsService::class)->set('orion_ias_extra_fields', 0);
        $this->assertSame($base, $this->planetService->getPlanetFieldMax());
    }

    public function testMoonsGetNone(): void
    {
        $moon = $this->getNearbyForeignMoon();
        $base = (int)Planet::where('id', $moon->getPlanetId())->value('field_max');
        $lunarBase = (int)Planet::where('id', $moon->getPlanetId())->value('lunar_base');
        $this->assertSame($base + $lunarBase * 3, $moon->getPlanetFieldMax());
    }
}
