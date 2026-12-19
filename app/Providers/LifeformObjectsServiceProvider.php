<?php

namespace OGame\Providers;

use Illuminate\Support\ServiceProvider;
use OGame\Contracts\Lifeforms;
use OGame\GameObjects\LifeformBuildingObjects;
use OGame\GameObjects\LifeformResearchObjects;
use OGame\Services\LifeformsBridge;
use OGame\Services\ObjectService;

/**
 * Registers the lifeform buildings and research with ObjectService, and binds the Lifeforms contract to the
 * lifeform services (LifeformsBridge) in place of core's NullLifeforms fallback.
 *
 * Temporary home: this moves into the Lifeform module (Modules/Lifeform) once lifeforms are extracted, so core no
 * longer references the lifeform object definitions.
 *
 * @package OGame\Providers
 */
class LifeformObjectsServiceProvider extends ServiceProvider
{
    /**
     * Register the lifeform objects.
     *
     * Done in register() rather than boot(): every provider's register() runs before any boot(), so ObjectService
     * already knows the objects when other providers boot, and in HTTP requests, artisan commands, queue jobs and
     * tests alike. Only closures are passed: the objects (translated titles) are built on first use, when the
     * translator is available.
     *
     * @return void
     */
    final public function register(): void
    {
        ObjectService::registerObjects('lifeform_buildings', LifeformBuildingObjects::get(...));
        ObjectService::registerObjects('lifeform_research', LifeformResearchObjects::get(...));

        // Transient like the lifeform services it delegates to (none of them is shared; their caches live on
        // PlanetService / PlayerService). The bridge is stateless, so a new instance per resolve() is cheap.
        // A plain bind() replaces AppServiceProvider's bindIf() fallback whichever provider registers first.
        $this->app->bind(Lifeforms::class, LifeformsBridge::class);
    }
}
