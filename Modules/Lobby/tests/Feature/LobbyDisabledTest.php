<?php

namespace Modules\Lobby\Tests\Feature;

use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * With the module off (the default), the classic start page stays and the module's assets are not served.
 */
class LobbyDisabledTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    protected function moduleStatuses(): array
    {
        return ['Lobby' => false];
    }

    public function testClassicPageStays(): void
    {
        $this->post('/logout');

        $this->get('/login')->assertStatus(200)->assertSee('id="loginForm"', false)->assertDontSee('lobby-assets', false);
        $this->get('/lobby-assets/lobby.css')->assertStatus(404);
    }
}
