<?php

namespace Tests\Feature;

use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * The universe name set in the server settings is shown on the login page and in-game.
 */
class UniverseNameTest extends IsolatedAccountTestCase
{
    private string $previousName = '';

    protected function setUp(): void
    {
        parent::setUp();

        $settings = resolve(SettingsService::class);
        $this->previousName = $settings->universeName();
        $settings->set('universe_name', 'Buzz');
    }

    protected function tearDown(): void
    {
        resolve(SettingsService::class)->set('universe_name', $this->previousName);

        parent::tearDown();
    }

    public function testIngamePagesShowUniverseName(): void
    {
        $response = $this->get('/overview');

        $response->assertStatus(200);
        $response->assertSee('<meta name="ogame-universe-name" content="Buzz"/>', false);
        $response->assertSee('<title>Buzz - ', false);
    }

    public function testLoginPageShowsUniverseName(): void
    {
        auth()->logout();

        $response = $this->get('/login');

        $response->assertStatus(200);
        $this->assertMatchesRegularExpression('/<option value="s1"[^>]*>\s*Buzz\s*<\/option>/', (string) $response->getContent());
        $response->assertSee('<title>Buzz - ', false);
    }
}
