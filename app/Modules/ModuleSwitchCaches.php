<?php

namespace OGame\Modules;

use Illuminate\Support\Facades\Artisan;

/**
 * Cached routes and settings are those of the modules that were on when they were cached, and a running queue worker
 * keeps its modules too. After a module was switched on or off both have to start over.
 */
class ModuleSwitchCaches
{
    public function refresh(): void
    {
        // Each of them does nothing when there is no cache.
        foreach (['config:clear', 'route:clear', 'event:clear', 'queue:restart'] as $command) {
            Artisan::call($command);
        }
    }
}
