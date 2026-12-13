<?php

namespace Tests\Feature\Orion;

use Illuminate\Support\Facades\DB;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * The Orion universe switch (live OGame: only universes opened from 6 Nov 2026 have Orion).
 */
class OrionSettingTest extends IsolatedAccountTestCase
{
    /**
     * The switch is seeded off, so existing universes are unaffected.
     */
    public function testOrionIsSeededOff(): void
    {
        $this->assertSame('0', DB::table('settings')->where('key', 'orion_enabled')->value('value'));
        $this->assertFalse(resolve(SettingsService::class)->orionEnabled());
    }

    /**
     * The switch can be turned on.
     */
    public function testOrionCanBeEnabled(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('orion_enabled', 1);

        $this->assertTrue($settingsService->orionEnabled());
    }

    /**
     * The admin server settings page shows the switch.
     */
    public function testAdminServerSettingsShowsOrionSwitch(): void
    {
        $user = auth()->user();
        if ($user === null) {
            $this->fail('Not authenticated.');
        }
        $user->assignRole('admin');

        $response = $this->get('/admin/server-settings');
        $response->assertStatus(200);
        $response->assertSee('name="orion_enabled"', false);
    }
}
