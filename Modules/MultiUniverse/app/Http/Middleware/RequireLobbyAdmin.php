<?php

namespace Modules\MultiUniverse\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\MultiUniverse\Services\LobbyService;
use OGame\Models\User;

/**
 * Keeps the pages that change the whole install to lobby admins: the universes, and the modules (core's page and the
 * admin panel's), and logging in as one of them. The other admin pages change one universe and stay open to that
 * universe's admins.
 *
 * In the web group rather than on the routes, because the module pages are not this module's routes.
 */
class RequireLobbyAdmin
{
    public function __construct(private LobbyService $lobby)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        // Guests are sent to the login by the routes themselves.
        if (Auth::check() && !$this->isAllowed($request)) {
            return redirect('/overview');
        }

        return $next($request);
    }

    private function isAllowed(Request $request): bool
    {
        if ($this->managesInstall($request)) {
            return $this->lobby->mayManageInstall();
        }

        $target = $this->impersonationTarget($request);

        return $target === null || $this->lobby->mayImpersonate($target);
    }

    /**
     * The id of the player this request asks to be logged in as.
     */
    private function impersonationTarget(Request $request): int|null
    {
        if ($request->routeIs('impersonate')) {
            return (int)$request->route('id');
        }
        $username = $request->routeIs('admin.developershortcuts.impersonate') ? $request->input('username') : null;

        return is_string($username) ? User::query()->where('username', $username)->first()?->id : null;
    }

    private function managesInstall(Request $request): bool
    {
        return $request->routeIs('multiuniverse.admin.*', 'admin.modules.*')
            || ($request->routeIs('adminpanel.page') && $request->route('page') === 'modules');
    }
}
