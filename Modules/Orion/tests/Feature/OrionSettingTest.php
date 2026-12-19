<?php

namespace Modules\Orion\Tests\Feature;

use Modules\Orion\Services\OrionBridge;
use OGame\Contracts\Orion;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * The Orion universe switch is the Orion module's on/off (live OGame: only universes opened from 6 Nov 2026 have
 * Orion). Its other settings are shown and saved while the module is enabled.
 */
class OrionSettingTest extends IsolatedAccountTestCase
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

    /**
     * With the module enabled Orion is on, whatever the old orion_enabled setting says.
     */
    public function testModuleEnabledMeansOrionOn(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('orion_enabled', 0);

        $this->assertInstanceOf(OrionBridge::class, resolve(Orion::class));
        $this->assertTrue($settingsService->orionEnabled());
    }

    /**
     * The admin server settings page shows the Orion settings, but no on/off switch.
     */
    public function testAdminServerSettingsShowsOrionSettings(): void
    {
        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }
        $user->assignRole('admin');

        $response = $this->get('/admin/server-settings');
        $response->assertStatus(200);
        $response->assertSee('name="orion_lithium_per_dark_matter"', false);
        $response->assertSee('name="orion_chaos_mission_factor"', false);
        $response->assertDontSee('name="orion_enabled"', false);
    }
}
