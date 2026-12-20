<?php

namespace Modules\MultiUniverse\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\MultiUniverse\Http\Middleware\ResolveUniverse;
use Modules\MultiUniverse\Services\LobbyService;
use Modules\MultiUniverse\Services\UniverseContext;

/**
 * Finishes a login on a universe's own address with the one-time token from the lobby address.
 */
class EnterUniverseController
{
    /**
     * @throws Exception
     */
    public function __invoke(Request $request, LobbyService $lobby, UniverseContext $context): RedirectResponse
    {
        $entry = $lobby->consumeLoginToken((string)$request->query('token', ''));
        $here = $context->current();
        if ($entry === null || $here === null || $entry[1]->id !== $here->id) {
            return redirect()->route('login');
        }

        [$account, $universe] = $entry;
        $user = $lobby->playerFor($account, $universe);
        if ($user->isBanned()) {
            return redirect()->route('login');
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(ResolveUniverse::SESSION_KEY, $universe->slug);

        return redirect()->route('overview.index');
    }
}
