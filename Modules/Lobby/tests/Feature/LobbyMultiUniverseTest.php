<?php

namespace Modules\Lobby\Tests\Feature;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Modules\MultiUniverse\Models\LobbyAccount;
use Modules\MultiUniverse\Tests\Feature\MultiUniverseTest;
use OGame\Models\User;

// Module tests are not autoloaded: load the MultiUniverse test this class repeats with the Lobby on.
require_once __DIR__ . '/../../../MultiUniverse/tests/Feature/MultiUniverseTest.php';

/**
 * The Lobby start page on a server with several universes: every MultiUniverse flow again with the Lobby's pages,
 * plus the Lobby's universe list and a password reset that reaches the lobby account.
 */
class LobbyMultiUniverseTest extends MultiUniverseTest
{
    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['MultiUniverse' => true, 'Lobby' => true];
    }

    public function testLobbyListsEveryUniverse(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('class="card metal" data-tab="login"', false);
        $response->assertSee('<option value="zt2"', false);
        $response->assertSee('<b>Second</b>', false);
    }

    public function testPasswordResetChangesLobbyPassword(): void
    {
        $email = Str::random(12) . '@example.com';
        $this->post('/register', ['email' => $email, 'password' => 'password', 'uni' => 's1'])->assertRedirect();
        $user = Auth::user();
        $this->assertInstanceOf(User::class, $user);
        $this->post('/logout');

        $token = Password::broker()->createToken($user);
        $this->post('/reset-password', ['token' => $token, 'email' => $email, 'password' => 'reset-password-1'])
            ->assertRedirect('/login');

        $account = LobbyAccount::query()->where('email', $email)->firstOrFail();
        $this->assertTrue(Hash::check('reset-password-1', $account->password));
        $this->post('/login', ['email' => $email, 'password' => 'reset-password-1', 'uni' => 's1'])->assertRedirect();
        $this->assertAuthenticated();
    }
}
