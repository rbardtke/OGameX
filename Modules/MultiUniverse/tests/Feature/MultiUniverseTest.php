<?php

namespace Modules\MultiUniverse\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\MultiUniverse\Models\LobbyAccount;
use Modules\MultiUniverse\Models\LobbyPlayer;
use Modules\MultiUniverse\Models\LobbyUniverse;
use Modules\MultiUniverse\Services\LobbyService;
use Modules\MultiUniverse\Services\UniverseContext;
use OGame\Models\User;
use Tests\OverridesModuleStatuses;
use Tests\TestCase;

/**
 * Several universes with one lobby account: registration, login per universe, own addresses.
 */
class MultiUniverseTest extends TestCase
{
    use OverridesModuleStatuses;

    private const SECOND = 'zt2';

    private const SECOND_HOST = 'zt2.localhost';

    private static bool $installed = false;

    /**
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['MultiUniverse' => true, 'AdminPanel' => true];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!self::$installed) {
            // Once per test process: make the lobby and the second universe, or bring them up to date.
            $this->assertSame(0, Artisan::call('ogamex:universe:install'));
            $this->context()->refresh();
            $second = $this->context()->findBySlug(self::SECOND);
            if ($second === null) {
                $this->assertSame(0, Artisan::call('ogamex:universe:create', ['slug' => self::SECOND, 'name' => 'Second', '--host' => self::SECOND_HOST]), Artisan::output());
            } else {
                $first = $this->context()->current();
                $this->context()->switchTo($second);
                $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
                $this->assertNotNull($first);
                $this->context()->switchTo($first);
            }
            self::$installed = true;
        }
        $this->assertTrue($this->context()->isReady());
        // Logins on the lobby address use the dropdown; the second universe has its own address.
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['host' => self::SECOND_HOST, 'is_open' => true]);
        $this->context()->refresh();
    }

    private function context(): UniverseContext
    {
        return resolve(UniverseContext::class);
    }

    /**
     * @return array{0: string, 1: User}
     */
    private function register(string $universe = ''): array
    {
        $email = Str::random(12) . '@example.com';
        $form = ['email' => $email, 'password' => 'password', 'agb' => 'on'];
        if ($universe !== '') {
            $form['uni'] = $universe;
        }
        $response = $this->post('/register', $form);
        $response->assertStatus(302);

        $user = Auth::user();
        $this->assertInstanceOf(User::class, $user);

        return [$email, $user];
    }

    public function testRegistrationMakesLobbyAccountAndPlayer(): void
    {
        [$email, $user] = $this->register();

        $account = LobbyAccount::query()->where('email', $email)->first();
        $this->assertNotNull($account);
        $this->assertTrue(Hash::check('password', $account->password));

        $first = $this->context()->defaultUniverse();
        $this->assertNotNull($first);
        $this->assertTrue(LobbyPlayer::query()->where('account_id', $account->id)->where('universe_id', $first->id)->where('user_id', $user->id)->exists());

        $this->get('/overview')->assertStatus(200)->assertSee('<meta name="ogame-universe" content="' . $first->slug . '"/>', false);
    }

    public function testLoginToAnotherUniverseMakesNewPlayer(): void
    {
        [$email, $firstPlayer] = $this->register();
        $this->post('/logout');

        // The second universe has its own address: the login continues there with a one-time token.
        $response = $this->post('/login', ['email' => $email, 'password' => 'password', 'uni' => self::SECOND]);
        $location = (string)$response->headers->get('Location');
        $this->assertStringStartsWith('http://' . self::SECOND_HOST . '/universe/enter?token=', $location);
        $this->assertGuest();

        $this->get($location)->assertRedirect(route('overview.index'));
        $player = Auth::user();
        $this->assertInstanceOf(User::class, $player);

        $second = $this->context()->findBySlug(self::SECOND);
        $this->assertNotNull($second);
        $this->assertSame($second->database, DB::connection()->getDatabaseName());
        $account = LobbyAccount::query()->where('email', $email)->firstOrFail();
        $this->assertSame($player->id, LobbyPlayer::query()->where('account_id', $account->id)->where('universe_id', $second->id)->value('user_id'));

        $this->get('http://' . self::SECOND_HOST . '/overview')
            ->assertStatus(200)
            ->assertSee('<meta name="ogame-universe" content="' . self::SECOND . '"/>', false)
            ->assertSee('<meta name="ogame-universe-name" content="Second"/>', false)
            // Chat channels carry the universe: player ids repeat across universes.
            ->assertSee('<meta name="ogamex-chat-channel-prefix" content="u.' . self::SECOND . '."/>', false);

        // The token works once.
        $this->post('/logout');
        $this->get($location)->assertRedirect(route('login'));

        $this->assertNotSame(0, $firstPlayer->id);
    }

    public function testDropdownLoginWithoutOwnAddress(): void
    {
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['host' => null]);
        $this->context()->refresh();

        [$email] = $this->register();
        $this->post('/logout');

        $this->post('/login', ['email' => $email, 'password' => 'password', 'uni' => self::SECOND])->assertRedirect();
        $this->assertAuthenticated();
        $this->get('/overview')->assertStatus(200)->assertSee('<meta name="ogame-universe" content="' . self::SECOND . '"/>', false);
    }

    public function testLoginOfOneUniverseDoesNotOpenAnother(): void
    {
        // Logged in on the lobby address, in the first universe.
        $this->register();
        $this->assertAuthenticated();

        // The second universe's address never uses that login, even where player ids repeat.
        $this->get('http://' . self::SECOND_HOST . '/overview')->assertRedirect();
        $this->assertGuest();
    }

    public function testWrongPasswordIsRejected(): void
    {
        [$email] = $this->register();
        $this->post('/logout');

        $this->post('/login', ['email' => $email, 'password' => 'wrong', 'uni' => self::SECOND]);
        $this->assertGuest();
    }

    public function testPasswordChangeInGameChangesLobbyPassword(): void
    {
        [$email, $user] = $this->register();
        $user->forceFill(['password' => Hash::make('changed-password')])->save();

        $account = LobbyAccount::query()->where('email', $email)->firstOrFail();
        $this->assertTrue(Hash::check('changed-password', $account->password));
    }

    public function testClosedUniverseRefusesRegistration(): void
    {
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['is_open' => false]);
        $this->context()->refresh();

        $this->post('/register', ['email' => Str::random(12) . '@example.com', 'password' => 'password', 'agb' => 'on', 'uni' => self::SECOND]);
        $this->assertGuest();
    }

    public function testLoginPageListsEveryUniverse(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        foreach ($this->context()->universes() as $universe) {
            $response->assertSee('<option value="' . $universe->slug . '"', false);
        }
        $response->assertSee('Second');
    }

    /**
     * Make a universe nobody has played in, and remove it again after the callback.
     *
     * @param callable(LobbyUniverse): void $callback
     */
    private function withNewUniverse(callable $callback): void
    {
        $slug = 'zn' . Str::lower(Str::random(6));
        $this->assertSame(0, Artisan::call('ogamex:universe:create', ['slug' => $slug, 'name' => 'New']), Artisan::output());
        $this->context()->refresh();
        $universe = $this->context()->findBySlug($slug);
        $this->assertNotNull($universe);

        try {
            $callback($universe);
        } finally {
            $first = $this->context()->defaultUniverse();
            $this->assertNotNull($first);
            $this->context()->switchTo($first);
            LobbyPlayer::query()->where('universe_id', $universe->id)->delete();
            LobbyUniverse::query()->whereKey($universe->id)->delete();
            DB::connection(UniverseContext::LOBBY_CONNECTION)->statement('DROP DATABASE `' . $universe->database . '`');
            $this->context()->refresh();
        }
    }

    public function testFirstPlayerOfNewUniverseIsNotAdmin(): void
    {
        $this->withNewUniverse(function (LobbyUniverse $universe): void {
            [, $first] = $this->register($universe->slug);
            $this->assertSame($universe->database, DB::connection()->getDatabaseName());
            $this->assertSame(1, User::query()->where('username', '!=', 'Legor')->count());
            $this->assertFalse($first->hasRole('admin'));
            $this->assertNotSame('Admin', User::query()->findOrFail($first->id)->username);
            $this->get('/admin/universes')->assertRedirect('/overview');
            $this->get('/admin/modules')->assertRedirect('/overview');
        });
    }

    public function testLobbyAdminIsAdminInNewUniverse(): void
    {
        $this->withNewUniverse(function (LobbyUniverse $universe): void {
            [$email] = $this->register();
            $this->post('/logout');
            LobbyAccount::query()->where('email', $email)->update(['is_admin' => true]);

            $this->post('/login', ['email' => $email, 'password' => 'password', 'uni' => $universe->slug])->assertRedirect();
            $user = Auth::user();
            $this->assertInstanceOf(User::class, $user);
            $this->assertTrue($user->hasRole('admin'));
            $this->get('/admin/universes')->assertOk();
            $this->get('/admin/modules')->assertOk();
        });
    }

    /**
     * An admin of one universe manages that universe, but not the universe list and the modules of the install.
     */
    public function testUniverseAdminCannotManageTheInstall(): void
    {
        [$email, $user] = $this->register();
        $user->assignRole('admin');
        $first = $this->context()->defaultUniverse();
        $this->assertNotNull($first);

        $this->get('/admin/server-settings')->assertOk();
        $this->get('/admin/universes')->assertRedirect('/overview');
        $this->post('/admin/universes', ['slug' => 'zt9', 'name' => 'Nine'])->assertRedirect('/overview');
        $this->post('/admin/universes/' . $first->id, ['host' => 'other.example', 'is_open' => 1])->assertRedirect('/overview');
        $this->get('/admin/modules')->assertRedirect('/overview');
        $this->post('/admin/modules/toggle', ['module' => 'HelloWorld'])->assertRedirect('/overview');
        $this->assertNull(LobbyUniverse::query()->whereKey($first->id)->value('host'));
        $this->assertFalse(LobbyUniverse::query()->where('slug', 'zt9')->exists());

        LobbyAccount::query()->where('email', $email)->update(['is_admin' => true]);
        $this->get('/admin/universes')->assertOk();
        $this->get('/admin/modules')->assertOk();

        // Nor by becoming a lobby admin.
        LobbyAccount::query()->where('email', $email)->update(['is_admin' => false]);
        [$otherEmail, $other] = $this->anotherPlayer();
        $other->assignRole('admin');
        LobbyAccount::query()->where('email', $otherEmail)->update(['is_admin' => true]);
        $this->post('/admin/developer-shortcuts/impersonate', ['username' => $other->username])->assertRedirect('/overview');
        $this->assertSame($user->id, Auth::id());
        $this->get('/impersonate/take/' . $other->id)->assertRedirect('/overview');
        $this->assertSame($user->id, Auth::id());

        // Other players can still be impersonated.
        [, $player] = $this->anotherPlayer();
        $this->post('/admin/developer-shortcuts/impersonate', ['username' => $player->username])->assertRedirect(route('overview.index'));
        $this->assertSame($player->id, Auth::id());
    }

    /**
     * While a lobby admin plays as another universe's admin, the install's pages are closed; afterwards they open again.
     */
    public function testLobbyAdminImpersonatesUniverseAdmin(): void
    {
        [$email, $user] = $this->register();
        $user->assignRole('admin');
        LobbyAccount::query()->where('email', $email)->update(['is_admin' => true]);
        [, $other] = $this->anotherPlayer();
        $other->assignRole('admin');

        $this->post('/admin/developer-shortcuts/impersonate', ['username' => $other->username]);
        $this->assertSame($other->id, Auth::id());
        $this->get('/admin/universes')->assertRedirect('/overview');
        $this->get('/impersonate/leave');
        $this->assertSame($user->id, Auth::id());
        $this->get('/admin/universes')->assertOk();
    }

    /**
     * Another account with a player in the first universe, without logging in.
     *
     * @return array{0: string, 1: User}
     */
    private function anotherPlayer(): array
    {
        $email = Str::random(12) . '@example.com';
        $lobby = resolve(LobbyService::class);
        $first = $this->context()->defaultUniverse();
        $this->assertNotNull($first);

        return [$email, $lobby->playerFor($lobby->createAccount($email, Hash::make('password')), $first)];
    }

    /**
     * Running the install again makes the first universe's new admins lobby admins.
     */
    public function testInstallAgainMakesAdminsLobbyAdmins(): void
    {
        [$email, $user] = $this->register();
        [$playerEmail] = $this->anotherPlayer();
        $user->assignRole('admin');

        $this->assertSame(0, Artisan::call('ogamex:universe:install'));
        $this->assertTrue(LobbyAccount::query()->where('email', $email)->firstOrFail()->is_admin);
        $this->assertFalse(LobbyAccount::query()->where('email', $playerEmail)->firstOrFail()->is_admin);
    }

    /**
     * An impersonation ends with the login it was started in: ids repeat, so another universe must not know it.
     */
    public function testImpersonationDoesNotReachAnotherUniverse(): void
    {
        $this->register();
        $this->withSession(['impersonated_by' => 1, 'impersonator_guard' => 'web']);

        $this->get('http://' . self::SECOND_HOST . '/overview')->assertRedirect();
        $this->assertGuest();
        $this->assertFalse(session()->has('impersonated_by'));
    }

    /**
     * The admin panel shows the modules page too, on its own route.
     */
    public function testAdminPanelModulesPageIsForLobbyAdmins(): void
    {
        if (!Route::has('adminpanel.page')) {
            $this->markTestSkipped('Needs the AdminPanel module.');
        }
        [$email, $user] = $this->register();
        $user->assignRole('admin');

        $this->get('/admin-panel/modules')->assertRedirect('/overview');
        $this->get('/admin-panel/rules')->assertOk();

        LobbyAccount::query()->where('email', $email)->update(['is_admin' => true]);
        $this->get('/admin-panel/modules')->assertOk();
    }
}
