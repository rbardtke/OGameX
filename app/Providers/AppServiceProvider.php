<?php

namespace OGame\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Nwidart\Modules\Facades\Module;
use OGame\Contracts\Lifeforms;
use OGame\Contracts\LoginUniverses;
use OGame\Contracts\Orion;
use OGame\Contracts\OutgamePages;
use OGame\Exceptions\Handler;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\User;
use OGame\Modules\ModuleSwitchCaches;
use OGame\Observers\UserObserver;
use OGame\Services\ClassicOutgamePages;
use OGame\Services\DirectiveRegistry;
use OGame\Services\EventRegistry;
use OGame\Services\ItemActivationService;
use OGame\Services\NullLifeforms;
use OGame\Services\NullOrion;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\SingleLoginUniverse;
use OGame\Services\UniverseRewardsService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    final public function boot(): void
    {
        // Chat: sending is limited per player; reading more loosely, because a chat page without a live connection polls every 5 seconds.
        RateLimiter::for('chat-send', fn (Request $request) => Limit::perMinute(20)->by((string)$request->user()?->getAuthIdentifier()));
        RateLimiter::for('chat-read', fn (Request $request) => Limit::perMinute(180)->by((string)$request->user()?->getAuthIdentifier()));

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Legacy JS bundles are plain concatenated scripts that rely on jQuery globals
        // and must not be treated as ES modules.
        Vite::useScriptTagAttributes(['type' => false]);

        // Every login starts on the homeworld: drop a planet selected earlier in this session.
        Event::listen(Login::class, static function (): void {
            $request = request();
            if ($request->hasSession()) {
                $request->session()->forget(PlayerService::CURRENT_PLANET_SESSION_KEY);
            }
        });

        // Admin page and `module:enable` / `module:disable` alike.
        Event::listen(['modules.*.enabled', 'modules.*.disabled'], static function (): void {
            resolve(ModuleSwitchCaches::class)->refresh();
        });

        // Register composer file for the main ingame layout.
        view()->composer('ingame.layouts.main', 'OGame\Http\ViewComposers\IngameMainComposer');

        // Register model observers
        User::observe(UserObserver::class);

        // Enabled modules' lang folders join the normal lookup, so a module can use its texts as
        // __('t_<module>.key') like core does (nwidart only registers them as '<module>::t_<module>.key').
        $this->app->booted(function (): void {
            $loader = $this->app->make('translation.loader');
            if (!$loader instanceof FileLoader) {
                return;
            }
            foreach (Module::allEnabled() as $module) {
                $path = $module->getPath() . '/lang';
                if (is_dir($path)) {
                    $loader->addPath($path);
                }
            }
        });

        // Register @moduleSlot Blade directive for module view injection.
        Blade::directive('moduleSlot', function (string $expression): string {
            return "<?php echo \\OGame\\Services\\ModuleSlotService::render({$expression}); ?>";
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    final public function register(): void
    {
        // Directives: core's and those the enabled modules add (one registry per application).
        $this->app->singleton(DirectiveRegistry::class);
        // Timed events: core's and those the enabled modules add.
        $this->app->singleton(static function (): EventRegistry {
            $events = new EventRegistry();
            $events->add(
                'universe_rewards',
                static fn (): string => (string)__('t_rewards.title'),
                static fn (int $time): bool => resolve(UniverseRewardsService::class)->isActive($time),
                static fn (): string => route('universerewards.index'),
            );

            return $events;
        });
        $this->app->singleton(function ($app): SettingsService {
            return new SettingsService();
        });

        $this->app->singleton(function ($app): PlayerServiceFactory {
            return new PlayerServiceFactory();
        });

        $this->app->singleton(function ($app): PlanetServiceFactory {
            return new PlanetServiceFactory(
                $app->make(SettingsService::class),
                $app->make(PlayerServiceFactory::class)
            );
        });

        // Lifeforms: core's neutral fallback (no bonuses, no species, no-op hooks) when no lifeform provider
        // binds the real implementation (the Lifeform module, while it is enabled).
        $this->app->bindIf(Lifeforms::class, NullLifeforms::class);

        // Orion: core's neutral fallback (Orion off, no conversion, no anomalies, no-op hooks) when no Orion provider
        // binds the real implementation (the Orion module, while it is enabled).
        $this->app->bindIf(Orion::class, NullOrion::class);

        // Pages before login and the universes they offer: the classic start page and this server's one universe,
        // unless a module (Lobby, MultiUniverse) binds its own.
        $this->app->bindIf(OutgamePages::class, ClassicOutgamePages::class);
        $this->app->bindIf(LoginUniverses::class, SingleLoginUniverse::class);

        // Caches the player's activated items for one request or queued job.
        $this->app->scoped(ItemActivationService::class);

        $this->app->singleton(ExceptionHandler::class, Handler::class);
    }
}
