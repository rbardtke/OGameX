<?php

namespace Modules\MobileLayout\Tests\Feature;

use OGame\Services\ModuleSlotService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * With the module off (the default), the pages carry nothing of it.
 */
class MobileLayoutDisabledTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    protected function moduleStatuses(): array
    {
        return ['MobileLayout' => false];
    }

    protected function setUp(): void
    {
        ModuleSlotService::resetSlots();
        parent::setUp();
    }

    public function testGamePageIsUnchanged(): void
    {
        $response = $this->get('/overview');

        $response->assertStatus(200);
        $response->assertDontSee('ogx-viewport', false);
        $response->assertDontSee('/mobile-layout/', false);
        $this->get('/mobile-layout/ingame.css')->assertStatus(404);
    }
}
