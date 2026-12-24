<?php

namespace Modules\MultiUniverse\Actions;

use Exception;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Modules\MultiUniverse\Http\Middleware\ResolveUniverse;
use Modules\MultiUniverse\Services\LobbyService;
use Modules\MultiUniverse\Services\UniverseContext;
use OGame\Actions\Fortify\CreateNewUser;
use OGame\Actions\Fortify\PasswordValidationRules;
use OGame\Models\User;

/**
 * Registration with the module on: one lobby account for every universe, and a player in the
 * universe picked on the registration form.
 */
class CreateLobbyAccount implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(private UniverseContext $context, private LobbyService $lobby)
    {
    }

    /**
     * @param array<string, string> $input
     * @throws ValidationException
     * @throws Exception
     */
    public function create(array $input): User
    {
        if (!$this->context->isReady()) {
            return resolve(CreateNewUser::class)->create($input);
        }

        Validator::make($input, [
            'email' => ['required', 'string', 'email', 'max:255', 'unique:' . UniverseContext::LOBBY_CONNECTION . '.lobby_accounts,email'],
            'password' => $this->passwordRules(),
        ])->validateWithBag('register');

        $universe = $this->context->findBySlug((string)($input['uni'] ?? '')) ?? $this->context->current();
        if ($universe === null || !$universe->is_open) {
            throw ValidationException::withMessages(['email' => [__('multiuniverse::t_multiuniverse.universe_closed')]])->errorBag('register');
        }

        $account = $this->lobby->createAccount($input['email'], Hash::make($input['password']));
        $user = $this->lobby->playerFor($account, $universe, $input['password']);

        session()->put(ResolveUniverse::SESSION_KEY, $universe->slug);
        LoginHandoff::remember($account->id, $universe);

        return $user;
    }
}
