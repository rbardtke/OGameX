<?php

namespace OGame\Providers;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Nwidart\Modules\Facades\Module;
use OGame\Contracts\Lifeforms;
use OGame\Exceptions\Handler;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameConstants\DiscoveryConstants;
use OGame\GameMessages\LifeformDiscoveryReport;
use OGame\GameMessages\LifeformQueueCanceled;
use OGame\GameMissions\LifeformDiscoveryMission;
use OGame\Models\User;
use OGame\Observers\UserObserver;
use OGame\Services\ItemActivationService;
use OGame\Services\NullLifeforms;
use OGame\Services\SettingsService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    final public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Legacy JS bundles are plain concatenated scripts that rely on jQuery globals
        // and must not be treated as ES modules.
        Vite::useScriptTagAttributes(['type' => false]);

        // Register composer file for the main ingame layout.
        view()->composer('ingame.layouts.main', 'OGame\Http\ViewComposers\IngameMainComposer');

        // Register model observers
        User::observe(UserObserver::class);

        // Lifeform mission and messages. Temporary home: this moves to the Lifeform module's service provider once
        // lifeforms are extracted into Modules/Lifeform.
        GameMissionFactory::register(DiscoveryConstants::MISSION_TYPE, LifeformDiscoveryMission::class);
        GameMessageFactory::register('lifeform_discovery', LifeformDiscoveryReport::class);
        GameMessageFactory::register('lifeform_queue_canceled', LifeformQueueCanceled::class);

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
        // binds the real implementation (LifeformObjectsServiceProvider, later the Lifeform module).
        $this->app->bindIf(Lifeforms::class, NullLifeforms::class);

        // Caches the player's activated items for one request or queued job.
        $this->app->scoped(ItemActivationService::class);

        $this->app->singleton(ExceptionHandler::class, Handler::class);
    }
}
