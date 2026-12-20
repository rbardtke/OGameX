<?php

namespace Modules\MultiUniverse\Http\Responses;

use Laravel\Fortify\Http\Responses\LoginResponse;
use Modules\MultiUniverse\Actions\LoginHandoff;

/**
 * Fortify's login response, sending logins for a universe with its own address there.
 */
class LobbyLoginResponse extends LoginResponse
{
    public function toResponse($request)
    {
        return LoginHandoff::redirect($request) ?? parent::toResponse($request);
    }
}
