<?php

namespace OGame\Services;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use OGame\Contracts\OutgamePages;

/**
 * The classic start page. Its layout holds both the login and the registration form, so /register shows the same
 * page as /login.
 */
class ClassicOutgamePages implements OutgamePages
{
    public function login(Request $request): View
    {
        return view('outgame.login');
    }

    public function register(Request $request): View
    {
        return view('outgame.login');
    }

    public function forgotPassword(Request $request): View
    {
        return view('outgame.forgot-password');
    }

    public function resetPassword(Request $request): View
    {
        return view('outgame.reset-password', [
            'token' => (string)$request->route('token'),
            'email' => (string)$request->query('email', ''),
        ]);
    }
}
