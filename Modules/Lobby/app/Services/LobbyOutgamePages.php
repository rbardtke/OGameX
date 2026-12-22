<?php

namespace Modules\Lobby\Services;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use OGame\Contracts\LoginUniverses;
use OGame\Contracts\OutgamePages;

/**
 * The Lobby module's start page: one card with Log in / Register tabs, and single cards for the password pages.
 */
class LobbyOutgamePages implements OutgamePages
{
    public function __construct(private LoginUniverses $universes)
    {
    }

    public function login(Request $request): View
    {
        return $this->card('login');
    }

    public function register(Request $request): View
    {
        return $this->card('register');
    }

    public function forgotPassword(Request $request): View
    {
        return view('lobby::forgot-password', $this->shared());
    }

    public function resetPassword(Request $request): View
    {
        return view('lobby::reset-password', $this->shared() + [
            'token' => (string)$request->route('token'),
            'email' => (string)$request->query('email', ''),
        ]);
    }

    private function card(string $tab): View
    {
        // Failed registrations come back to the page they were sent from: open the Register tab to show the errors.
        $errors = session('errors');
        if ($errors instanceof ViewErrorBag && !$errors->getBag('register')->isEmpty()) {
            $tab = 'register';
        }

        return view('lobby::login', $this->shared() + ['tab' => $tab]);
    }

    /**
     * @return array{universes: list<array{slug: string, name: string, open: bool, economy: int|null, fleet: int|null, players: int|null}>, selectedUniverse: string}
     */
    private function shared(): array
    {
        return [
            'universes' => $this->universes->universes(),
            'selectedUniverse' => $this->universes->selected(),
        ];
    }
}
