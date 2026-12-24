<?php

namespace Modules\MultiUniverse\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\WorkerStarting;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Fortify;
use Modules\MultiUniverse\Actions\CreateLobbyAccount;
use Modules\MultiUniverse\Actions\LoginHandoff;
use Modules\MultiUniverse\Actions\ResetLobbyPassword;
use Modules\MultiUniverse\Console\CreateUniverseCommand;
use Modules\MultiUniverse\Console\InstallLobbyCommand;
use Modules\MultiUniverse\Console\RunInUniversesCommand;
use Modules\MultiUniverse\Http\Middleware\RequireLobbyAdmin;
use Modules\MultiUniverse\Http\Middleware\ResolveUniverse;
use Modules\MultiUniverse\Http\Middleware\UseLobbyConnections;
use Modules\MultiUniverse\Http\Responses\LobbyLoginResponse;
use Modules\MultiUniverse\Http\Responses\LobbyRegisterResponse;
use Modules\MultiUniverse\Models\LobbyAccount;
use Modules\MultiUniverse\Services\LobbyLoginUniverses;
use Modules\MultiUniverse\Services\LobbyService;
use Modules\MultiUniverse\Services\UniverseContext;
use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Contracts\LoginUniverses;
use OGame\Models\User;
use OGame\Services\ModuleSlotService;
use RuntimeException;

/**
 * Several universes in one install: one lobby account, a player per universe, a database per universe.
 *
 * Until "php artisan ogamex:universe:install" has made the lobby, the module changes nothing.
 */
class MultiUniverseServiceProvider extends ModuleServiceProvider
{
    /**
     * Environment variable that makes a command or worker process play in one universe.
     */
    public const UNIVERSE_ENV = 'OGAMEX_UNIVERSE';

    protected string $name = 'MultiUniverse';

    protected string $nameLower = 'multiuniverse';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /**
     * @var array<int, class-string>
     */
    protected array $commands = [
        InstallLobbyCommand::class,
        CreateUniverseCommand::class,
        RunInUniversesCommand::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->singleton(UniverseContext::class);
        $this->app->singleton(LobbyService::class);
        // The login and registration forms offer every universe of the lobby.
        $this->app->bind(LoginUniverses::class, LobbyLoginUniverses::class);
        $this->app->make(UniverseContext::class)->configureLobbyConnection();
    }

    public function boot(): void
    {
        parent::boot();

        // Every hook below checks for the lobby when it runs: until "ogamex:universe:install" has
        // made it, the module changes nothing.
        $context = $this->app->make(UniverseContext::class);

        $this->bootConsoleUniverse($context);
        $this->bootWebMiddleware();
        $this->bootQueue($context);
        $this->bootAuthentication($context);
        $this->bootAccountSync($context);
        $this->bootViews($context);
    }

    /**
     * Sessions, queued jobs and password resets are shared by every universe, so they live in the lobby.
     */
    public static function useLobbyConnections(): void
    {
        config([
            'session.connection' => UniverseContext::LOBBY_CONNECTION,
            'queue.connections.database.connection' => UniverseContext::LOBBY_CONNECTION,
            'queue.failed.database' => UniverseContext::LOBBY_CONNECTION,
        ]);

        // A forgotten password is the lobby account's, whatever universes it plays in. The reset links are kept in the
        // first universe's table.
        $broker = 'auth.passwords.' . config('fortify.passwords');
        $table = Str::afterLast((string)config($broker . '.table'), '.');
        config([
            'auth.providers.lobby_accounts' => ['driver' => 'eloquent', 'model' => LobbyAccount::class],
            $broker . '.provider' => 'lobby_accounts',
            $broker . '.connection' => UniverseContext::LOBBY_CONNECTION,
            $broker . '.table' => resolve(UniverseContext::class)->defaultDatabase() . '.' . $table,
        ]);
    }

    /**
     * A command or worker started with OGAMEX_UNIVERSE=<slug> plays in that universe.
     */
    private function bootConsoleUniverse(UniverseContext $context): void
    {
        // Tests set their database up only after booting; their web requests use the middleware.
        if (!$this->app->runningInConsole() || $this->app->runningUnitTests()) {
            return;
        }
        $slug = (string)getenv(self::UNIVERSE_ENV);
        if (!$context->isReady()) {
            if ($slug !== '') {
                // Going on would play in the first universe instead.
                throw new RuntimeException(self::UNIVERSE_ENV . ' is "' . $slug . '", but the lobby database "' . $context->lobbyDatabase()
                    . '" cannot be read. Check the database, or run the command without ' . self::UNIVERSE_ENV . ' if the lobby is not installed yet.');
            }

            return;
        }
        self::useLobbyConnections();
        if ($slug !== '') {
            $context->switchToSlug($slug);
        }
    }

    /**
     * The universe is picked right after the session starts, before anything reads the player.
     */
    private function bootWebMiddleware(): void
    {
        $kernel = $this->app->make(HttpKernel::class);
        if (!$kernel instanceof \Illuminate\Foundation\Http\Kernel) {
            return;
        }
        $groups = $kernel->getMiddlewareGroups();
        $web = $groups['web'] ?? [];
        if (in_array(ResolveUniverse::class, $web, true)) {
            return;
        }
        $position = array_search(StartSession::class, $web, true);
        if ($position === false) {
            throw new RuntimeException('The web middleware group has no StartSession.');
        }
        array_splice($web, (int)$position + 1, 0, [ResolveUniverse::class, RequireLobbyAdmin::class]);
        array_splice($web, (int)$position, 0, [UseLobbyConnections::class]);
        $groups['web'] = $web;
        // Also updates the router's copy of the groups.
        $kernel->setMiddlewareGroups($groups);
        // Keep it ahead of authentication when Laravel sorts the middleware by priority.
        $kernel->addToMiddlewarePriorityBefore(StartSession::class, UseLobbyConnections::class);
        $kernel->addToMiddlewarePriorityAfter(StartSession::class, ResolveUniverse::class);
    }

    /**
     * Each queued job remembers its universe and is run in it.
     */
    private function bootQueue(UniverseContext $context): void
    {
        Queue::createPayloadUsing(static fn (): array => $context->isReady() ? ['ogamex_universe' => $context->currentSlug()] : []);

        // The worker serves every universe: a module switched on or off in any of them restarts it.
        Event::listen(['modules.*.enabled', 'modules.*.disabled'], static function () use ($context): void {
            if ($context->isReady()) {
                $context->restartWorkers();
            }
        });
        Event::listen(WorkerStarting::class, static function () use ($context): void {
            // Not a worker started for one universe only (ogamex:universe:run).
            if ($context->isReady() && in_array(getenv(self::UNIVERSE_ENV), [false, ''], true)) {
                resolve('queue.worker')->setCache($context->workerCache());
            }
        });

        Event::listen(JobProcessing::class, static function (JobProcessing $event) use ($context): void {
            if (!$context->isReady()) {
                return;
            }
            $slug = $event->job->payload()['ogamex_universe'] ?? null;
            if (is_string($slug) && $slug !== '') {
                $context->switchToSlug($slug);
            }
        });
    }

    /**
     * Logins, registrations and password resets go through the lobby account.
     */
    private function bootAuthentication(UniverseContext $context): void
    {
        $this->app->singleton(LoginResponse::class, LobbyLoginResponse::class);
        $this->app->singleton(RegisterResponse::class, LobbyRegisterResponse::class);

        // After every provider has booted, so these replace the core's handlers.
        $this->app->booted(function () use ($context): void {
            Fortify::createUsersUsing(CreateLobbyAccount::class);
            Fortify::resetUserPasswordsUsing(ResetLobbyPassword::class);

            $coreAuthentication = Fortify::$authenticateUsingCallback;
            Fortify::authenticateUsing(function (Request $request) use ($context, $coreAuthentication): mixed {
                if (!$context->isReady()) {
                    return $coreAuthentication === null ? null : $coreAuthentication($request);
                }
                $lobby = $this->app->make(LobbyService::class);
                $password = (string)$request->input('password');
                $account = $lobby->authenticate((string)$request->input('email'), $password);
                if ($account === null) {
                    return null;
                }

                $universe = $context->findBySlug((string)$request->input('uni')) ?? $context->current();
                if ($universe === null) {
                    return null;
                }
                $user = $lobby->playerFor($account, $universe, $password);

                if ($user->isBanned()) {
                    $ban = $user->currentBan();
                    $until = $ban?->banned_until
                        ? $ban->banned_until->format('Y-m-d H:i') . ' UTC'
                        : 'permanently';

                    throw ValidationException::withMessages([
                        'email' => ["Your account has been banned: {$ban?->reason}. Expires: {$until}."],
                    ]);
                }

                $request->session()->put(ResolveUniverse::SESSION_KEY, $universe->slug);
                LoginHandoff::remember($account->id, $universe);

                return $user;
            });
        });
    }

    /**
     * A new password or email set in a universe is the lobby account's new password or email. The password is also
     * that of the account's players in the other universes.
     */
    private function bootAccountSync(UniverseContext $context): void
    {
        User::updated(function (User $user) use ($context): void {
            // A new player is saved again right after it is made (first player becomes Admin): nothing to sync.
            if ($user->wasRecentlyCreated || (!$user->wasChanged('password') && !$user->wasChanged('email'))) {
                return;
            }
            $universe = $context->isReady() ? $context->current() : null;
            if ($universe === null) {
                return;
            }
            $lobby = $this->app->make(LobbyService::class);
            $account = $lobby->accountFor($universe, $user->id);
            if ($account === null) {
                return;
            }
            if ($user->wasChanged('email')) {
                $account->email = $user->email;
                $account->save();
            }
            if ($user->wasChanged('password')) {
                $lobby->changePassword($account, $user->password, $universe);
            }
        });
    }

    private function bootViews(UniverseContext $context): void
    {
        ModuleSlotService::register('admin.menu', static function (array $data): string {
            return resolve(LobbyService::class)->mayManageInstall() ? view('multiuniverse::admin.menu-link')->render() : '';
        });
    }

    /**
     * The first universe's scheduler also runs the scheduler of every other universe, each in its
     * own process, so the other universes need no scheduler of their own.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $context = $this->app->make(UniverseContext::class);
        $own = getenv(self::UNIVERSE_ENV);
        $default = $context->defaultUniverse();
        if (!$context->isReady() || $default === null || (is_string($own) && $own !== '' && $own !== $default->slug)) {
            return;
        }

        foreach ($context->universes() as $universe) {
            if ($universe->id === $default->id) {
                continue;
            }
            $schedule->command(RunInUniversesCommand::class, ['schedule:run', '--universe=' . $universe->slug])
                ->everyMinute()
                ->runInBackground()
                ->name('universe-scheduler-' . $universe->slug);
        }
    }
}
