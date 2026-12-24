<?php

namespace Modules\MultiUniverse\Tests\Feature;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\WorkerStarting;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\MultiUniverse\Models\LobbyAccount;
use Modules\MultiUniverse\Models\LobbyPlayer;
use Modules\MultiUniverse\Models\LobbyUniverse;
use Modules\MultiUniverse\Services\LobbyService;
use Modules\MultiUniverse\Services\UniverseContext;
use OGame\Models\User;
use OGame\Services\InitialUserDataService;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\Process\Process;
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
        // Loaded anew, like a later request does: the model of the registration itself is not synced.
        User::query()->findOrFail($user->id)->forceFill(['password' => Hash::make('changed-password')])->save();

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

    /**
     * Player ids repeat across universes: the channels without a universe in front are the first universe's only.
     */
    public function testChatChannelsOfAnotherUniverseAreClosed(): void
    {
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'key',
            'broadcasting.connections.pusher.secret' => 'secret',
            'broadcasting.connections.pusher.app_id' => 'app',
        ]);
        require base_path('routes/channels.php');
        $this->loginWithoutOwnAddress();
        $listen = fn (string $channel): int => $this->post('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-' . $channel])->status();

        $player = $this->currentPlayer();
        $player->forceFill(['alliance_id' => $this->makeAlliance($player)])->save();
        $this->assertSame(200, $listen('u.' . self::SECOND . '.chat.user.' . $player->id));
        $this->assertSame(200, $listen('u.' . self::SECOND . '.chat.alliance.' . $player->alliance_id));
        $this->assertSame(403, $listen('chat.user.' . $player->id));
        $this->assertSame(403, $listen('chat.alliance.' . $player->alliance_id));

        $this->logout();
        [, $player] = $this->register();
        $this->assertSame(200, $listen('chat.user.' . $player->id));
        $this->assertSame(403, $listen('u.' . self::SECOND . '.chat.user.' . $player->id));
    }

    private function makeAlliance(User $founder): int
    {
        return (int)DB::table('alliances')->insertGetId([
            'alliance_tag' => Str::random(6),
            'alliance_name' => Str::random(12),
            'founder_user_id' => $founder->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Log out and forget the guards: here one process answers every request, and they would keep the player.
     */
    private function logout(): void
    {
        $this->post('/logout');
        resolve('auth')->forgetGuards();
    }

    private function currentPlayer(): User
    {
        $user = Auth::user();
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }

    /**
     * Register in the first universe, then log in to the second one, which has no own address here.
     *
     * @return array{0: string, 1: int} The email and the id of the player in the first universe.
     */
    private function loginWithoutOwnAddress(): array
    {
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['host' => null]);
        $this->context()->refresh();
        [$email, $user] = $this->register();
        $this->logout();
        $this->post('/login', ['email' => $email, 'password' => 'password', 'uni' => self::SECOND])->assertRedirect();
        $this->assertSame(self::SECOND, $this->context()->currentSlug());
        $this->assertAuthenticated();

        return [$email, $user->id];
    }

    /**
     * The password hash of the account's player in a universe.
     */
    private function playerPassword(string $email, LobbyUniverse|null $universe): string
    {
        $this->assertNotNull($universe);
        $account = LobbyAccount::query()->where('email', $email)->firstOrFail();
        $link = LobbyPlayer::query()->where('account_id', $account->id)->where('universe_id', $universe->id)->firstOrFail();

        return (string)DB::connection(UniverseContext::LOBBY_CONNECTION)->table($universe->database . '.users')->where('id', $link->user_id)->value('password');
    }

    private function assertPasswordEverywhere(string $password, string $email): void
    {
        $this->assertTrue(Hash::check($password, LobbyAccount::query()->where('email', $email)->firstOrFail()->password), 'account');
        $this->assertTrue(Hash::check($password, $this->playerPassword($email, $this->context()->defaultUniverse())), 'first universe');
        $this->assertTrue(Hash::check($password, $this->playerPassword($email, $this->context()->findBySlug(self::SECOND))), 'second universe');
    }

    public function testPasswordChangeReachesEveryUniverse(): void
    {
        [$email] = $this->loginWithoutOwnAddress();
        $this->post('/options', ['db_password' => 'password', 'newpass1' => 'from-second', 'newpass2' => 'from-second'])->assertSessionHas('success');
        $this->assertPasswordEverywhere('from-second', $email);

        // The old password is refused in the first universe too.
        $this->logout();
        $this->post('/login', ['email' => $email, 'password' => 'from-second'])->assertRedirect();
        $this->assertSame($this->context()->defaultUniverse()?->slug, $this->context()->currentSlug());
        $this->post('/options', ['db_password' => 'password', 'newpass1' => 'old-again', 'newpass2' => 'old-again'])->assertSessionHas('error');
        $this->post('/options', ['db_password' => 'from-second', 'newpass1' => 'from-first', 'newpass2' => 'from-first'])->assertSessionHas('success');
        $this->assertPasswordEverywhere('from-first', $email);

        $this->assertSame(0, Artisan::call('ogamex:admin:reset-password', ['username-or-email' => $email]));
        $this->assertPasswordEverywhere('12345678', $email);
    }

    /**
     * Another account's player with the same id, or of the same universe, keeps its password.
     */
    public function testPasswordChangeLeavesOtherAccountsAlone(): void
    {
        [$otherEmail] = $this->loginWithoutOwnAddress();
        $this->logout();
        $this->loginWithoutOwnAddress();

        $this->post('/options', ['db_password' => 'password', 'newpass1' => 'changed-1', 'newpass2' => 'changed-1'])->assertSessionHas('success');
        $this->assertPasswordEverywhere('password', $otherEmail);
    }

    /**
     * A player whose password differs from the account's (changed before universes shared it) gets it at the next login.
     */
    public function testLoginBringsThePlayersPasswordUpToDate(): void
    {
        [$email, $user] = $this->register();
        $this->logout();
        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('outdated')]);

        $this->post('/login', ['email' => $email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('password', $this->playerPassword($email, $this->context()->defaultUniverse())));
        $this->logout();

        // Changed by another request after this login read the account.
        $first = $this->context()->defaultUniverse();
        $this->assertNotNull($first);
        $account = LobbyAccount::query()->where('email', $email)->firstOrFail();
        LobbyAccount::query()->whereKey($account->id)->update(['password' => Hash::make('changed-meanwhile')]);
        resolve(LobbyService::class)->playerFor($account, $first);
        $this->assertTrue(Hash::check('changed-meanwhile', $this->playerPassword($email, $first)));
    }

    /**
     * A forgotten password is the account's: it can be reset on the lobby address by somebody who only plays elsewhere.
     */
    public function testPasswordResetWithoutPlayerInTheFirstUniverse(): void
    {
        Notification::fake();
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['host' => null]);
        $this->context()->refresh();
        [$email] = $this->register(self::SECOND);
        $this->logout();
        $account = LobbyAccount::query()->where('email', $email)->firstOrFail();
        $first = $this->context()->defaultUniverse();
        $this->assertNotNull($first);

        $this->post('/forgot-password', ['email' => $email])->assertSessionHas('status');
        $token = '';
        Notification::assertSentTo($account, ResetPassword::class, function (ResetPassword $notification) use ($account, $email, &$token): bool {
            $token = $notification->token;
            $mail = $notification->toMail($account);
            $this->assertInstanceOf(MailMessage::class, $mail);

            return str_contains((string)$mail->actionUrl, '/reset-password/' . $token . '?email=' . urlencode(Str::lower($email)));
        });

        $this->post('/reset-password', ['token' => 'wrong', 'email' => $email, 'password' => 'reset-password-1'])->assertSessionHasErrors('email');
        $this->post('/reset-password', ['token' => $token, 'email' => $email, 'password' => 'reset-password-1'])->assertRedirect('/login');
        $this->assertTrue(Hash::check('reset-password-1', $account->refresh()->password));
        $this->assertTrue(Hash::check('reset-password-1', $this->playerPassword($email, $this->context()->findBySlug(self::SECOND))));
        // The link works once.
        $this->post('/reset-password', ['token' => $token, 'email' => $email, 'password' => 'reset-password-2'])->assertSessionHasErrors('email');

        $this->post('/login', ['email' => $email, 'password' => 'password', 'uni' => self::SECOND]);
        $this->assertGuest();
        $this->post('/login', ['email' => $email, 'password' => 'reset-password-1', 'uni' => self::SECOND])->assertRedirect();
        $this->assertAuthenticated();
        // Nobody was made in the first universe on the way.
        $this->assertFalse(LobbyPlayer::query()->where('account_id', $account->id)->where('universe_id', $first->id)->exists());
    }

    /**
     * Only the account's email counts: a player may still carry the one the account had before.
     */
    public function testPasswordResetIgnoresAnOutdatedPlayerEmail(): void
    {
        Notification::fake();
        [$email] = $this->register();
        $this->logout();
        LobbyAccount::query()->where('email', $email)->update(['email' => 'new-' . $email]);

        $this->post('/forgot-password', ['email' => $email])->assertSessionHasErrors('email');
        Notification::assertNothingSent();
    }

    /**
     * The queue worker keeps its list of universes; one made after it started must be found all the same.
     */
    public function testWorkerFindsUniverseMadeWhileItRuns(): void
    {
        $first = $this->context()->defaultUniverse();
        $this->assertNotNull($first);
        $slug = 'zw' . Str::lower(Str::random(6));
        $made = LobbyUniverse::query()->create(['slug' => $slug, 'name' => 'Worker', 'database' => 'ogx_' . $slug, 'is_open' => false]);

        try {
            $payload = (string)json_encode(['job' => 'none', 'ogamex_universe' => $slug]);
            Event::dispatch(new JobProcessing('sync', new SyncJob($this->app, $payload, 'sync', 'default')));
            $this->assertSame($slug, $this->context()->currentSlug());

            $this->expectExceptionMessage('Unknown universe "none".');
            $this->context()->switchToSlug('none');
        } finally {
            $this->context()->switchTo($first);
            LobbyUniverse::query()->whereKey($made->id)->delete();
        }
    }

    /**
     * The one queue worker looks for a restart in the first universe's cache, also after a job of another universe.
     */
    #[TestWith(['file'])]
    #[TestWith(['database'])]
    public function testModuleSwitchedInAnotherUniverseRestartsTheWorker(string $store): void
    {
        $first = $this->context()->defaultUniverse();
        $second = $this->context()->findBySlug(self::SECOND);
        $this->assertNotNull($first);
        $this->assertNotNull($second);
        config(['cache.default' => $store]);
        $this->context()->switchTo($first);
        $this->context()->workerCache()->forget('illuminate:queue:restart');
        $worker = resolve('queue.worker');
        $restarts = new ReflectionMethod($worker, 'queueShouldRestart');

        try {
            Event::dispatch(new WorkerStarting('database', 'default', new WorkerOptions()));
            $this->context()->switchTo($second);
            $this->assertFalse($restarts->invoke($worker, null));

            Event::dispatch('modules.helloworld.enabled', [null]);
            $this->assertTrue($restarts->invoke($worker, null));
            $this->context()->switchTo($first);
            $this->assertTrue($restarts->invoke($worker, null));
        } finally {
            foreach ([$second, $first] as $universe) {
                $this->context()->switchTo($universe);
                Cache::forget('illuminate:queue:restart');
            }
            $this->context()->workerCache()->forget('illuminate:queue:restart');
        }
    }

    /**
     * Nobody can join a universe before its tables are complete.
     */
    public function testNewUniverseOpensAfterItsMigrations(): void
    {
        $open = [];
        Event::listen(MigrationStarted::class, static function () use (&$open): void {
            $open[] = LobbyUniverse::query()->orderByDesc('id')->firstOrFail()->is_open;
        });

        $this->withNewUniverse(function (LobbyUniverse $universe) use (&$open): void {
            $this->assertNotSame([], $open);
            $this->assertNotContains(true, $open);
            $this->assertTrue($universe->is_open);
        });
    }

    public function testClosedUniverseTakesOnlyItsOwnPlayers(): void
    {
        [$playerEmail] = $this->loginWithoutOwnAddress();
        $this->logout();
        [$newEmail] = $this->register();
        $this->logout();
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['is_open' => false]);
        $this->context()->refresh();

        $this->post('/login', ['email' => $newEmail, 'password' => 'password', 'uni' => self::SECOND])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertFalse(DB::connection(UniverseContext::LOBBY_CONNECTION)->table($this->second()->database . '.users')->where('email', $newEmail)->exists());

        $this->post('/login', ['email' => $playerEmail, 'password' => 'password', 'uni' => self::SECOND])->assertRedirect();
        $this->assertAuthenticated();
    }

    private function second(): LobbyUniverse
    {
        $second = $this->context()->findBySlug(self::SECOND);
        $this->assertNotNull($second);

        return $second;
    }

    /**
     * A player that could not be finished is not kept: the next login makes it anew.
     */
    public function testFailedPlayerCreationLeavesNothingBehind(): void
    {
        [$email] = $this->register();
        $this->logout();
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['host' => null]);
        $this->context()->refresh();
        $login = ['email' => $email, 'password' => 'password', 'uni' => self::SECOND];
        $users = DB::connection(UniverseContext::LOBBY_CONNECTION)->table($this->second()->database . '.users')->where('email', $email);

        // The planets cannot be made. Until the player is complete, no other new player may pick a position.
        $this->app->bind(InitialUserDataService::class, static fn () => new class () extends InitialUserDataService {
            public function __construct()
            {
            }

            public function createFor(User $user): void
            {
                throw new RuntimeException(Cache::lock('multiuniverse-new-player')->get() ? 'Not locked.' : 'No planets today.');
            }
        });
        $response = $this->post('/login', $login)->assertStatus(500);
        $this->assertSame('No planets today.', $response->exception?->getMessage());
        $this->assertFalse($users->exists());
        $this->app->offsetUnset(InitialUserDataService::class);

        // The link to the account cannot be made.
        LobbyPlayer::creating(static fn () => throw new RuntimeException('No link today.'));
        $this->post('/login', $login)->assertStatus(500);
        $this->assertFalse($users->exists());
        LobbyPlayer::flushEventListeners();

        $this->post('/login', $login)->assertRedirect();
        $this->assertAuthenticated();
        $this->get('/overview')->assertOk();
    }

    /**
     * A player without planets and without a link to its account, as an interrupted first login used to leave it.
     */
    private function unfinishedPlayer(string $email, string $password): int
    {
        return (int)DB::connection(UniverseContext::LOBBY_CONNECTION)->table($this->second()->database . '.users')->insertGetId([
            'username' => 'Stuck' . Str::random(8),
            'email' => $email,
            'password' => Hash::make($password),
            'lang' => 'en',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function testUnfinishedPlayerIsFinishedAtTheNextLogin(): void
    {
        [$email] = $this->register();
        $this->logout();
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['host' => null]);
        $this->context()->refresh();
        $id = $this->unfinishedPlayer($email, 'password');
        // The first player of a universe is made its admin; one left unfinished must not stay it.
        $first = $this->context()->defaultUniverse();
        $this->assertNotNull($first);
        $this->context()->switchTo($this->second());
        User::query()->findOrFail($id)->assignRole('admin');
        $this->context()->switchTo($first);

        $this->post('/login', ['email' => $email, 'password' => 'password', 'uni' => self::SECOND])->assertRedirect();
        $this->assertSame($id, Auth::id());
        $this->assertFalse($this->currentPlayer()->hasRole('admin'));
        $this->get('/overview')->assertOk()->assertSee('<meta name="ogame-universe" content="' . self::SECOND . '"/>', false);
        $account = LobbyAccount::query()->where('email', $email)->firstOrFail();
        $this->assertSame($id, LobbyPlayer::query()->where('account_id', $account->id)->where('universe_id', $this->second()->id)->value('user_id'));
        $this->assertSame(1, DB::table('users_tech')->where('user_id', $id)->count());

        // The second login finds the link.
        $this->logout();
        $this->post('/login', ['email' => $email, 'password' => 'password', 'uni' => self::SECOND])->assertRedirect();
        $this->assertSame($id, Auth::id());
    }

    /**
     * An email alone does not prove that the player is this account's: a player can change to any free email.
     */
    public function testPlayerWithAnotherPasswordOrAccountIsNotTakenOver(): void
    {
        [$email] = $this->register();
        $this->logout();
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['host' => null]);
        $this->context()->refresh();
        $id = $this->unfinishedPlayer($email, 'another-password');
        $login = ['email' => $email, 'password' => 'password', 'uni' => self::SECOND];

        $this->post('/login', $login)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertFalse(LobbyPlayer::query()->where('universe_id', $this->second()->id)->where('user_id', $id)->exists());

        // The same password does not help when the player has an account.
        $other = LobbyAccount::query()->create(['email' => 'other-' . $email, 'password' => Hash::make('password')]);
        LobbyPlayer::query()->create(['account_id' => $other->id, 'universe_id' => $this->second()->id, 'user_id' => $id]);
        DB::connection(UniverseContext::LOBBY_CONNECTION)->table($this->second()->database . '.users')->where('id', $id)->update(['password' => Hash::make('password')]);
        $this->post('/login', $login)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    private function loginAsLobbyAdmin(): void
    {
        [$email, $user] = $this->register();
        $user->assignRole('admin');
        LobbyAccount::query()->where('email', $email)->update(['is_admin' => true]);
    }

    #[TestWith(['https://zt2.example.com'])]
    #[TestWith(['zt2.example.com/game'])]
    #[TestWith(['zt2.example.com:99999'])]
    #[TestWith(['zt2 example.com'])]
    public function testUniverseAddressMustBeAHostName(string $host): void
    {
        $this->loginAsLobbyAdmin();
        $second = $this->second();
        $error = ['host' => __('multiuniverse::t_multiuniverse.host_invalid')];

        $this->post('/admin/universes/' . $second->id, ['host' => $host, 'is_open' => 1])->assertSessionHasErrors($error);
        $this->assertSame(self::SECOND_HOST, $second->refresh()->host);
        $this->post('/admin/universes', ['slug' => 'zt9', 'name' => 'Nine', 'host' => $host])->assertSessionHasErrors($error);

        $this->assertSame(1, Artisan::call('ogamex:universe:create', ['slug' => 'zt9', 'name' => 'Nine', '--host' => $host]));
        $this->assertStringContainsString($error['host'], Artisan::output());
        $this->assertFalse(LobbyUniverse::query()->where('slug', 'zt9')->exists());
    }

    public function testUniverseAddressIsUsedOnce(): void
    {
        $this->loginAsLobbyAdmin();
        $first = $this->context()->defaultUniverse();
        $this->assertNotNull($first);
        $taken = strtoupper(self::SECOND_HOST);
        $error = ['host' => __('multiuniverse::t_multiuniverse.host_taken')];

        $this->post('/admin/universes/' . $first->id, ['host' => $taken, 'is_open' => 1])->assertSessionHasErrors($error);
        $this->assertNull(LobbyUniverse::query()->whereKey($first->id)->value('host'));
        $this->post('/admin/universes', ['slug' => 'zt9', 'name' => 'Nine', 'host' => $taken])->assertSessionHasErrors($error);
        $this->assertSame(1, Artisan::call('ogamex:universe:create', ['slug' => 'zt9', 'name' => 'Nine', '--host' => $taken]));
        $this->assertStringContainsString($error['host'], Artisan::output());

        // Its own address stays allowed.
        $this->post('/admin/universes/' . $this->second()->id, ['host' => $taken, 'is_open' => 1])->assertSessionHasNoErrors();
        $this->assertSame(self::SECOND_HOST, LobbyUniverse::query()->where('slug', self::SECOND)->value('host'));
    }

    public function testLoginToAnAddressWithAPort(): void
    {
        $address = self::SECOND_HOST . ':8080';
        LobbyUniverse::query()->where('slug', self::SECOND)->update(['host' => $address]);
        $this->context()->refresh();
        [$email] = $this->register();
        $this->logout();

        $location = (string)$this->post('/login', ['email' => $email, 'password' => 'password', 'uni' => self::SECOND])->headers->get('Location');
        $this->assertStringStartsWith('http://' . $address . '/universe/enter?token=', $location);
        $this->get($location)->assertRedirect(route('overview.index'));
        $this->assertAuthenticated();
        $this->assertSame(self::SECOND, $this->context()->currentSlug());

        // A login on the address itself stays there.
        $this->logout();
        $location = (string)$this->post('http://' . $address . '/login', ['email' => $email, 'password' => 'password', 'uni' => self::SECOND])->headers->get('Location');
        $this->assertStringNotContainsString('/universe/enter', $location);
        $this->assertAuthenticated();

        // Another port is not this universe's address.
        $this->logout();
        $this->get('http://' . self::SECOND_HOST . '/login')->assertOk();
        $this->assertSame($this->context()->defaultUniverse()?->slug, $this->context()->currentSlug());
    }

    /**
     * A process started for one universe must not play in the first one when it cannot find its own.
     */
    public function testProcessOfAUniverseStopsWithoutTheLobby(): void
    {
        $run = static function (string $universe): Process {
            $process = new Process([PHP_BINARY, base_path('artisan'), 'list', '--raw'], base_path(), [
                'APP_ENV' => 'local',
                'MULTIUNIVERSE_LOBBY_DATABASE' => 'ogx_no_such_lobby',
                'OGAMEX_UNIVERSE' => $universe,
            ]);
            $process->run();

            return $process;
        };

        $stopped = $run(self::SECOND);
        $this->assertFalse($stopped->isSuccessful());
        $this->assertStringContainsString('ogx_no_such_lobby', $stopped->getOutput() . $stopped->getErrorOutput());

        $free = $run('');
        $this->assertTrue($free->isSuccessful(), $free->getOutput() . $free->getErrorOutput());
    }
}
