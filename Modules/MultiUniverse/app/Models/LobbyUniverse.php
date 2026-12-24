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
 * @property string|null $host Own address of the universe, such as s2.example.com or s2.example.com:8080.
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

    /**
     * Whether this can be a universe's own address: a host name, with a port if wanted, but without "https://" or a path.
     */
    public static function isAddress(string $host): bool
    {
        // parse_url refuses a port that is too high.
        return preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)*(:[1-9][0-9]*)?$/iD', $host) === 1 && parse_url('http://' . $host) !== false;
    }
}
