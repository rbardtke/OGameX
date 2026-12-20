<?php

namespace Modules\MultiUniverse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A lobby account: one login (email and password) for every universe.
 *
 * @property int $id
 * @property string $email
 * @property string $password
 * @property string $lang
 * @property bool $is_admin
 */
class LobbyAccount extends Model
{
    protected $connection = 'lobby';

    protected $table = 'lobby_accounts';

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
