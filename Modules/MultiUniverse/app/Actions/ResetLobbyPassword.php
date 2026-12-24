<?php

namespace Modules\MultiUniverse\Actions;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Modules\MultiUniverse\Models\LobbyAccount;
use Modules\MultiUniverse\Services\LobbyService;
use OGame\Actions\Fortify\PasswordValidationRules;
use OGame\Actions\Fortify\ResetUserPassword;
use OGame\Models\User;

/**
 * Password reset with the module on: the lobby account's, for its players in every universe.
 */
class ResetLobbyPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private LobbyService $lobby)
    {
    }

    /**
     * @param array<string, string> $input
     * @throws ValidationException
     */
    public function reset(LobbyAccount|User $user, array $input): void
    {
        // Without an installed lobby the password broker still finds players.
        if ($user instanceof User) {
            resolve(ResetUserPassword::class)->reset($user, $input);

            return;
        }

        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $this->lobby->changePassword($user, Hash::make($input['password']));
    }
}
