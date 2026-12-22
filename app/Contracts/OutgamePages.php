<?php

namespace OGame\Contracts;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The pages shown before login: login, registration, forgotten password and password reset.
 *
 * Fortify asks this contract for each page when it is requested, so a module can replace the whole design.
 * Core binds OGame\Services\ClassicOutgamePages (the classic OGame start page); the Lobby module binds its own.
 * The forms post to Fortify's routes with the same field names in every design (email, password, uni, remember,
 * token), so sign-in, registration, bans and validation behave the same.
 */
interface OutgamePages
{
    public function login(Request $request): View|Responsable;

    public function register(Request $request): View|Responsable;

    public function forgotPassword(Request $request): View|Responsable;

    public function resetPassword(Request $request): View|Responsable;
}
