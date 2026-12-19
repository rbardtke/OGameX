<?php

namespace OGame\Providers;

use Illuminate\Support\ServiceProvider;
use OGame\Contracts\Orion;
use OGame\Services\OrionBridge;

/**
 * Temporary: binds the Orion contract to OrionBridge while Orion still lives in core. Replaced by the Orion module's
 * service provider when Orion moves to Modules/Orion (which will then also register the Orion objects, missions,
 * messages, routes, schedule and view slots).
 */
class OrionServiceProvider extends ServiceProvider
{
    /**
     * Bind the Orion contract.
     *
     * Transient like the Orion services the bridge delegates to (none of them is shared). A plain bind() replaces
     * AppServiceProvider's bindIf() NullOrion fallback whichever provider registers first.
     */
    public function register(): void
    {
        $this->app->bind(Orion::class, OrionBridge::class);
    }
}
