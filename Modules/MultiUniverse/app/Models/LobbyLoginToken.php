<?php

namespace Modules\MultiUniverse\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A one-time token that carries a login from the lobby address to a universe's own address.
 *
 * @property int $id
 * @property string $token_hash
 * @property int $account_id
 * @property int $universe_id
 * @property int $expires_at
 */
class LobbyLoginToken extends Model
{
    protected $connection = 'lobby';

    protected $table = 'lobby_login_tokens';

    public $timestamps = false;

    protected $fillable = ['token_hash', 'account_id', 'universe_id', 'expires_at'];
}
