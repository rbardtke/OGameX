<?php

namespace Modules\MultiUniverse\Http\Middleware;

use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Modules\MultiUniverse\Services\UniverseContext;

/**
 * Picks the universe of a web request: the universe whose own address was opened, else the
 * universe the visitor logged in to, else the first universe. Runs right after the session starts,
 * before anything reads the player.
 */
class ResolveUniverse
{
    public const SESSION_KEY = 'mu_universe';

    public function __construct(private UniverseContext $context)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        if (!$this->context->isReady()) {
            return $next($request);
        }

        $session = $request->session();
        $sessionSlug = $session->get(self::SESSION_KEY);
        $universe = $this->context->findByHost($request->getHost())
            ?? (is_string($sessionSlug) ? $this->context->findBySlug($sessionSlug) : null)
            ?? $this->context->defaultUniverse();

        if ($universe === null) {
            return $next($request);
        }

        $this->context->switchTo($universe);

        // A login belongs to the universe it was made in: player ids repeat across universes,
        // so a login made in another universe must never open this universe's player of that id.
        $guard = Auth::guard('web');
        if ($guard instanceof SessionGuard && $session->has($guard->getName()) && $sessionSlug !== $universe->slug) {
            // Everything else in the session (such as who started an impersonation) belongs to that login too.
            $session->invalidate();
        }

        View::share('universeSlug', $universe->slug);

        return $next($request);
    }
}
