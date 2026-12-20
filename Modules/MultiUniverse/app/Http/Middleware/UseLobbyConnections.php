<?php

namespace Modules\MultiUniverse\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Modules\MultiUniverse\Providers\MultiUniverseServiceProvider;
use Modules\MultiUniverse\Services\UniverseContext;

/**
 * Before the session starts: once the lobby is installed, sessions and queued jobs live there,
 * because they are shared by every universe.
 */
class UseLobbyConnections
{
    public function __construct(private UniverseContext $context)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        if ($this->context->isReady()) {
            MultiUniverseServiceProvider::useLobbyConnections();
            // Laravel builds the login and registration controllers, and with them the session store,
            // before any middleware runs. That store is kept (the controllers hold it) and only pointed
            // at the lobby.
            if (app()->resolved('session.store') && config('session.driver') === 'database') {
                $store = app('session.store');
                if ($store instanceof Store) {
                    $store->setHandler(new DatabaseSessionHandler(
                        DB::connection(UniverseContext::LOBBY_CONNECTION),
                        (string)config('session.table'),
                        (int)config('session.lifetime'),
                        app(),
                    ));
                }
            }
        }

        return $next($request);
    }
}
