<?php

namespace Modules\MultiUniverse\Services;

use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\MultiUniverse\Models\LobbyAccount;
use Modules\MultiUniverse\Models\LobbyLoginToken;
use Modules\MultiUniverse\Models\LobbyPlayer;
use Modules\MultiUniverse\Models\LobbyUniverse;
use OGame\Actions\Fortify\CreateNewUser;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Models\UserTech;
use OGame\Services\InitialUserDataService;

/**
 * Lobby accounts and their players in the universes.
 */
class LobbyService
{
    private const TOKEN_LIFETIME_SECONDS = 60;

    public function __construct(private UniverseContext $context)
    {
    }

    /**
     * The lobby account with this email and password, or null.
     */
    public function authenticate(string $email, string $password): LobbyAccount|null
    {
        $account = LobbyAccount::query()->where('email', $email)->first();
        if ($account === null || !Hash::check($password, $account->password)) {
            return null;
        }

        return $account;
    }

    public function createAccount(string $email, string $passwordHash, string $lang = 'en'): LobbyAccount
    {
        return LobbyAccount::query()->create([
            'email' => $email,
            'password' => $passwordHash,
            'lang' => $lang,
            // The install's first account runs it, like the first registered player does without the module.
            'is_admin' => !LobbyAccount::query()->exists(),
        ]);
    }

    /**
     * The account's player in the universe, created with planets on the first visit.
     *
     * Switches the process to that universe.
     *
     * @param string|null $password The password just typed in, when there is one: finds a player without a link.
     * @throws ValidationException When the account has no player there and cannot get one.
     * @throws Exception
     */
    public function playerFor(LobbyAccount $account, LobbyUniverse $universe, string|null $password = null): User
    {
        $this->context->switchTo($universe);

        return DB::connection(UniverseContext::LOBBY_CONNECTION)->transaction(function () use ($account, $universe, $password): User {
            // One login of an account at a time, so two first logins do not both make a player.
            $account = LobbyAccount::query()->lockForUpdate()->findOrFail($account->id);

            $link = LobbyPlayer::query()->where('account_id', $account->id)->where('universe_id', $universe->id)->first();
            $user = $link === null ? null : User::query()->find($link->user_id);
            if ($user === null) {
                // The player was deleted in the universe: start a new one.
                $link?->delete();
                $user = $this->newPlayer($account, $universe, $password);
            }

            // The account's password counts, also for a player that missed an earlier change.
            if ($user->password !== $account->password) {
                $user->forceFill(['password' => $account->password])->saveQuietly();
            }

            return $user;
        });
    }

    /**
     * Make the account's player in the current universe and link it: both, or neither.
     *
     * @throws ValidationException
     * @throws Exception
     */
    private function newPlayer(LobbyAccount $account, LobbyUniverse $universe, string|null $password): User
    {
        if (!$universe->is_open) {
            throw ValidationException::withMessages(['email' => [__('multiuniverse::t_multiuniverse.universe_closed')]]);
        }

        // The planets' own lock ends before the transaction does: without this one, new players made at the same time
        // would not see each other's planets yet, and fail on the same position or on a deadlock.
        return Cache::lock('multiuniverse-new-player', 60)->block(10, fn (): User => DB::transaction(function () use ($account, $universe, $password): User {
            $user = $this->unlinkedPlayer($account, $universe, $password)
                ?? resolve(CreateNewUser::class)->createPlayer($account->email, $account->password, $account->lang, $account->is_admin);

            LobbyPlayer::query()->create([
                'account_id' => $account->id,
                'universe_id' => $universe->id,
                'user_id' => $user->id,
            ]);

            return $user;
        }));
    }

    /**
     * The account's player that was left without a link when its creation was interrupted, finished now.
     *
     * The email alone does not prove whose player it is, because a player could have changed to the email of
     * somebody else's account: the password must be the player's too.
     *
     * @throws ValidationException When the email belongs to another player.
     */
    private function unlinkedPlayer(LobbyAccount $account, LobbyUniverse $universe, string|null $password): User|null
    {
        $user = User::query()->where('email', $account->email)->first();
        if ($user === null) {
            return null;
        }
        if ($password === null || !Hash::check($password, $user->password) || $this->accountFor($universe, $user->id) !== null) {
            throw ValidationException::withMessages(['email' => [__('multiuniverse::t_multiuniverse.email_taken')]]);
        }

        if ($account->is_admin) {
            $user->assignRole('admin');
        }
        if (!Planet::query()->where('user_id', $user->id)->exists()) {
            // The model makes a universe's first player its admin.
            if (!$account->is_admin) {
                $user->removeRole('admin');
            }
            UserTech::query()->where('user_id', $user->id)->delete();
            resolve(InitialUserDataService::class)->createFor($user);
        }

        return $user;
    }

    /**
     * Set the account's password, for the account and its player in every universe. Every password change ends here:
     * a player's (options, admin command) through the User model, a reset directly.
     *
     * @param LobbyUniverse|null $changedIn The universe whose player already has it.
     */
    public function changePassword(LobbyAccount $account, string $passwordHash, LobbyUniverse|null $changedIn = null): void
    {
        $lobby = DB::connection(UniverseContext::LOBBY_CONNECTION);
        $lobby->transaction(static function () use ($lobby, $account, $passwordHash, $changedIn): void {
            $account->password = $passwordHash;
            $account->save();

            $userIds = LobbyPlayer::query()->where('account_id', $account->id)->pluck('user_id', 'universe_id');
            foreach (LobbyUniverse::query()->whereKey($userIds->keys())->get() as $universe) {
                if ($universe->id !== $changedIn?->id) {
                    $lobby->table($universe->database . '.users')->where('id', $userIds[$universe->id])->update(['password' => $passwordHash]);
                }
            }
        });
    }

    /**
     * The lobby account of a player of the given universe.
     */
    public function accountFor(LobbyUniverse $universe, int $userId): LobbyAccount|null
    {
        $link = LobbyPlayer::query()->where('universe_id', $universe->id)->where('user_id', $userId)->first();

        return $link === null ? null : LobbyAccount::query()->find($link->account_id);
    }

    /**
     * Whether the logged in player may manage the whole install: its universes and its modules. A universe's own admin
     * may not, only the admins of the lobby. Of an impersonation, both players must be.
     */
    public function mayManageInstall(): bool
    {
        $universe = $this->context->isReady() ? $this->context->current() : null;
        if ($universe === null) {
            // One universe without a lobby: its admins run the install.
            return true;
        }

        $playerIds = array_filter([Auth::id(), app('impersonate')->getImpersonatorId()]);
        foreach ($playerIds as $playerId) {
            if ($this->accountFor($universe, (int)$playerId)?->is_admin !== true) {
                return false;
            }
        }

        return $playerIds !== [];
    }

    /**
     * Whether the logged in player may log in as this one: only lobby admins may be another lobby admin.
     */
    public function mayImpersonate(int $userId): bool
    {
        $universe = $this->context->isReady() ? $this->context->current() : null;

        return $universe === null || $this->accountFor($universe, $userId)?->is_admin !== true || $this->mayManageInstall();
    }

    /**
     * A one-time token that logs the account in on the universe's own address.
     */
    public function createLoginToken(LobbyAccount $account, LobbyUniverse $universe): string
    {
        LobbyLoginToken::query()->where('expires_at', '<', time())->delete();

        $token = bin2hex(random_bytes(32));
        LobbyLoginToken::query()->create([
            'token_hash' => hash('sha256', $token),
            'account_id' => $account->id,
            'universe_id' => $universe->id,
            'expires_at' => time() + self::TOKEN_LIFETIME_SECONDS,
        ]);

        return $token;
    }

    /**
     * Use up a login token: the account and universe it was made for, or null when unknown or expired.
     *
     * @return array{0: LobbyAccount, 1: LobbyUniverse}|null
     */
    public function consumeLoginToken(string $token): array|null
    {
        $row = LobbyLoginToken::query()->where('token_hash', hash('sha256', $token))->first();
        if ($row === null) {
            return null;
        }
        // Delete first, so a token works only once even for two requests at the same time.
        $deleted = LobbyLoginToken::query()->where('id', $row->id)->delete();
        if ($deleted !== 1 || $row->expires_at < time()) {
            return null;
        }

        $account = LobbyAccount::query()->find($row->account_id);
        $universe = $this->context->findById($row->universe_id);

        return $account === null || $universe === null ? null : [$account, $universe];
    }
}
