<?php

namespace Modules\MultiUniverse\Actions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\MultiUniverse\Models\LobbyAccount;
use Modules\MultiUniverse\Models\LobbyUniverse;
use Modules\MultiUniverse\Services\LobbyService;
use Modules\MultiUniverse\Services\UniverseContext;

/**
 * A login or registration for a universe with its own address finishes on that address:
 * the visitor is sent there with a one-time token, because the session cookie of this address
 * is not sent to the other one.
 */
class LoginHandoff
{
    private const SESSION_KEY = 'mu_handoff';

    public static function remember(int $accountId, LobbyUniverse $universe): void
    {
        $request = request();
        if ($universe->host !== null && strcasecmp($universe->host, $request->getHttpHost()) !== 0 && strcasecmp($universe->host, $request->getHost()) !== 0) {
            session()->put(self::SESSION_KEY, ['account' => $accountId, 'universe' => $universe->id]);
        }
    }

    /**
     * The redirect to the universe's own address, or null when the login stays here.
     */
    public static function redirect(Request $request): RedirectResponse|null
    {
        $handoff = $request->session()->pull(self::SESSION_KEY);
        if (!is_array($handoff)) {
            return null;
        }

        $account = LobbyAccount::query()->find((int)($handoff['account'] ?? 0));
        $universe = resolve(UniverseContext::class)->findById((int)($handoff['universe'] ?? 0));
        if ($account === null || $universe === null || $universe->host === null) {
            return null;
        }

        $token = resolve(LobbyService::class)->createLoginToken($account, $universe);

        // Not logged in on this address: the login happens on the universe's own address.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away($request->getScheme() . '://' . $universe->host . '/universe/enter?token=' . $token);
    }
}
