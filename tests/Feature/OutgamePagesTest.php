<?php

namespace Tests\Feature;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

/**
 * The classic pages before login (the Lobby module is off): login, registration, forgotten password and reset.
 */
class OutgamePagesTest extends IsolatedAccountTestCase
{
    private function currentUser(): User
    {
        $user = User::find($this->currentUserId);
        $this->assertNotNull($user);

        return $user;
    }

    public function testLoginAndRegisterShowTheClassicPage(): void
    {
        $this->post('/logout');

        $this->get('/login')->assertStatus(200)->assertSee('id="loginForm"', false)->assertSee('id="subscribeForm"', false);
        $this->get('/register')->assertStatus(200)->assertSee('id="subscribeForm"', false);
    }

    public function testLoginOffersThisUniverse(): void
    {
        $this->post('/logout');

        $this->get('/login')->assertSee('<option value="s1"', false);
    }

    public function testForgotPasswordSendsResetLink(): void
    {
        $this->post('/logout');
        Notification::fake();

        $this->get('/forgot-password')->assertStatus(200)->assertSee('action="' . route('password.email') . '"', false);
        $this->post('/forgot-password', ['email' => $this->currentUser()->email])->assertSessionHas('status');

        Notification::assertSentTo($this->currentUser(), ResetPassword::class);
    }

    public function testResetPasswordSetsNewPassword(): void
    {
        $this->post('/logout');
        $user = $this->currentUser();
        $token = Password::broker()->createToken($user);

        $this->get('/reset-password/' . $token . '?email=' . urlencode($user->email))
            ->assertStatus(200)
            ->assertSee('name="token" value="' . $token . '"', false);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'a-new-password-123',
        ])->assertRedirect('/login')->assertSessionHas('status');

        $this->assertTrue(Hash::check('a-new-password-123', (string)$user->fresh()?->password));
        $this->get('/login')->assertSee((string)__('passwords.reset'));
    }
}
