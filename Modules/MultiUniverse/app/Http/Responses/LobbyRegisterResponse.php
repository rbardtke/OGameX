<?php

namespace Modules\MultiUniverse\Http\Responses;

use Laravel\Fortify\Http\Responses\RegisterResponse;
use Modules\MultiUniverse\Actions\LoginHandoff;

/**
 * Fortify's registration response, sending registrations for a universe with its own address there.
 */
class LobbyRegisterResponse extends RegisterResponse
{
    public function toResponse($request)
    {
        return LoginHandoff::redirect($request) ?? parent::toResponse($request);
    }
}
