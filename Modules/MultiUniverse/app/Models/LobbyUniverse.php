<?php

namespace Modules\MultiUniverse\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A universe of the install, with the database that holds its game data.
 *
 * @property int $id
 * @property string $slug Short id such as "s1", used in the login form and the ogame-universe tag.
 * @property string $name Fallback name; the universe's own server settings hold the shown name.
 * @property string $database
 * @property string|null $host Own address of the universe, such as s2.example.com.
 * @property bool $is_open Whether new players can join.
 * @property int $sort
 */
class LobbyUniverse extends Model
{
    protected $connection = 'lobby';

    protected $table = 'lobby_universes';

    protected $fillable = ['slug', 'name', 'database', 'host', 'is_open', 'sort'];

    protected $casts = [
        'is_open' => 'boolean',
        'sort' => 'integer',
    ];
}
