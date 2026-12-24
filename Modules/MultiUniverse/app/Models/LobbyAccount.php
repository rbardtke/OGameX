<?php

namespace Modules\MultiUniverse\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A lobby account: one login (email and password) for every universe. Forgotten passwords are reset on it, by
 * Laravel's password broker; players log in as their universe's User.
 *
 * @property int $id
 * @property string $email
 * @property string $password
 * @property string $lang
 * @property bool $is_admin
 */
class LobbyAccount extends Authenticatable
{
    use Notifiable;

    protected $connection = 'lobby';

    protected $table = 'lobby_accounts';

    /** Accounts have no "remember me" token. */
    protected $rememberTokenName = '';

    protected $fillable = ['email', 'password', 'lang', 'is_admin'];

    protected $hidden = ['password'];

    protected $casts = [
        'is_admin' => 'boolean',
    ];

    /**
     * @return HasMany<LobbyPlayer, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(LobbyPlayer::class, 'account_id');
    }
}
