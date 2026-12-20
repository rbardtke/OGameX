<?php

namespace Modules\MultiUniverse\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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
        }

        return $next($request);
    }
}
