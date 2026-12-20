<?php

namespace Modules\MultiUniverse\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Links a lobby account to its player (users row) in one universe.
 *
 * @property int $id
 * @property int $account_id
 * @property int $universe_id
 * @property int $user_id
 */
class LobbyPlayer extends Model
{
    protected $connection = 'lobby';

    protected $table = 'lobby_players';

    protected $fillable = ['account_id', 'universe_id', 'user_id'];
}
