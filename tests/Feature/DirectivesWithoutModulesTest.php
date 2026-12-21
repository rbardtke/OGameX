<?php

namespace Tests\Feature;

use OGame\Services\DirectiveService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Directives VI (Lifeform module) and VIII (Orion module) exist only while their module is on: with both off, the
 * overview lists core's directives alone.
 */
class DirectivesWithoutModulesTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Lifeform' => false, 'Orion' => false];
    }

    public function testModuleDirectivesAreGone(): void
    {
        resolve(SettingsService::class)->set('directives_enabled', 1);
        $this->assertSame([1, 2, 3, 4, 5, 7], array_keys(resolve(DirectiveService::class)->chapters()));

        $this->get('/overlay/directives?chapter=6')->assertStatus(200)
            ->assertSee('Directive I – A Sound Economy')
            ->assertDontSee('Alien Life')
            ->assertSee('chapter=7', false)
            ->assertDontSee('chapter=6', false)
            ->assertDontSee('chapter=8', false);
    }
}
