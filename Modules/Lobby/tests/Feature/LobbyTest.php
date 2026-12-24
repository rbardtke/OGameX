<?php

namespace Modules\Lobby\Tests\Feature;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Modules\Lobby\Services\LobbyAssets;
use OGame\Models\User;
use OGame\Services\ModuleSlotService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * With the Lobby module on, the pages before login use its design and still sign in through Fortify.
 */
class LobbyTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    protected function moduleStatuses(): array
    {
        // MobileLayout on too: its phone styles are written for the classic page and must stay off the Lobby.
        return ['Lobby' => true, 'MobileLayout' => true];
    }

    protected function setUp(): void
    {
        ModuleSlotService::resetSlots();
        parent::setUp();
        $this->post('/logout');
    }

    protected function tearDown(): void
    {
        ModuleSlotService::resetSlots();
        parent::tearDown();
    }

    private function currentUser(): User
    {
        $user = User::find($this->currentUserId);
        $this->assertNotNull($user);

        return $user;
    }

    public function testLoginPageUsesTheLobby(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('class="card metal" data-tab="login"', false);
        $response->assertSee(LobbyAssets::url('lobby.css'), false);
        // the 3D background is loaded by lobby.js after the page, not by a script tag
        $response->assertSee('data-src="' . LobbyAssets::url('space.js') . '"', false);
        $response->assertDontSee('<script src="' . LobbyAssets::url('space.js'), false);
        // the sky picture is part of the page, so it shows before the 3D objects load
        $response->assertSee('id="sky"', false);
        $response->assertSee(LobbyAssets::url('sky.webp'), false);
        $response->assertSee('<option value="s1"', false);
        $response->assertDontSee('id="loginForm"', false);
        // players have no column to remember a login in
        $response->assertDontSee('name="remember"', false);
        $response->assertDontSee('/mobile-layout/', false);
    }

    public function testRegisterOpensRegisterTab(): void
    {
        $this->get('/register')->assertStatus(200)->assertSee('data-tab="register"', false);
    }

    public function testWrongPasswordShowsErrorInCard(): void
    {
        $this->from('/login')->post('/login', ['email' => $this->currentUser()->email, 'password' => 'wrong'])->assertRedirect('/login');

        $this->get('/login')->assertSee('class="msg err"', false)->assertSee(__('auth.failed'));
    }

    public function testLoginSignsIn(): void
    {
        $user = $this->currentUser();
        $user->password = Hash::make('lobby-password-1');
        $user->save();

        $this->post('/login', ['email' => $user->email, 'password' => 'lobby-password-1', 'uni' => 's1'])
            ->assertRedirect('/overview');
        $this->assertAuthenticatedAs($user);
    }

    public function testFailedRegistrationReopensRegisterTab(): void
    {
        $this->from('/login')->post('/register', ['email' => 'not-an-email', 'password' => 'x'])->assertRedirect('/login');

        $response = $this->get('/login');
        $response->assertSee('data-tab="register"', false);
        $this->assertMatchesRegularExpression('/id="paneLogin"[^>]*\shidden[\s>]/', (string)$response->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="paneRegister"[^>]*\shidden[\s>]/', (string)$response->getContent());
        $this->assertGuest();
    }

    public function testRegistrationCreatesPlayer(): void
    {
        $email = Str::random(12) . '@example.com';
        $this->post('/register', ['email' => $email, 'password' => 'lobby-password-1', 'uni' => 's1'])->assertRedirect();

        $user = User::query()->where('email', $email)->first();
        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');
    }

    public function testPasswordPagesWork(): void
    {
        Notification::fake();
        $user = $this->currentUser();

        $this->get('/forgot-password')->assertStatus(200)->assertSee('action="' . route('password.email') . '"', false);
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::broker()->createToken($user);
        $this->get('/reset-password/' . $token . '?email=' . urlencode($user->email))
            ->assertStatus(200)
            ->assertSee('name="token" value="' . $token . '"', false)
            ->assertSee(LobbyAssets::url('lobby.css'), false);
        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'a-new-password-123'])
            ->assertRedirect('/login');
        $this->assertTrue(Hash::check('a-new-password-123', (string)$user->fresh()?->password));
        $this->get('/login')->assertSee('class="msg ok"', false);
    }

    public function testAssetsAreServedForCaching(): void
    {
        foreach (LobbyAssets::FILES as $file) {
            $response = $this->get('/lobby-assets/' . $file);
            $response->assertStatus(200);
            $this->assertStringContainsString('immutable', (string)$response->headers->get('Cache-Control'));
            $this->get('/lobby-assets/' . $file, ['If-None-Match' => '"' . LobbyAssets::version($file) . '"'])->assertStatus(304);
        }
        $this->get('/lobby-assets/other.js')->assertStatus(404);
        $this->assertSame('image/webp', $this->get('/lobby-assets/sky.webp')->headers->get('Content-Type'));
    }
}
