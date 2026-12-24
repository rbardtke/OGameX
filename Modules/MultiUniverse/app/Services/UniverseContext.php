<?php

namespace Modules\MultiUniverse\Services;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\MultiUniverse\Models\LobbyUniverse;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Services\SettingsService;
use RuntimeException;
use Throwable;

/**
 * Knows the install's universes and which one the current request, command or job plays in.
 *
 * Every universe keeps its game data in its own database. Switching a universe points the
 * default database connection at that database, so all game code keeps working unchanged.
 * The lobby (accounts, universe list, sessions, queued jobs) has its own "lobby" connection.
 */
class UniverseContext
{
    public const LOBBY_CONNECTION = 'lobby';

    private string $connectionName;

    /**
     * The first universe's database, cache path and cache prefix, kept from the first switch on.
     * Before that they are read from the configuration, which tests may still change.
     */
    private string|null $baseDatabase = null;

    private string $baseCachePath = '';

    private string $baseCachePrefix = '';

    /** @var array<string, bool> Whether the lobby is installed, by lobby database name. */
    private array $ready = [];

    private string|null $lobbyConfiguredFor = null;

    /** @var Collection<int, LobbyUniverse>|null */
    private Collection|null $universes = null;

    private LobbyUniverse|null $current = null;

    /** @var array<int, string> */
    private array $names = [];

    public function __construct()
    {
        $this->connectionName = (string)config('database.default');
    }

    /**
     * The database of the install's first universe, as configured in .env.
     */
    public function defaultDatabase(): string
    {
        return $this->baseDatabase ?? (string)config('database.connections.' . $this->connectionName . '.database');
    }

    public function lobbyDatabase(): string
    {
        $configured = config('multiuniverse.lobby_database');

        return is_string($configured) && $configured !== '' ? $configured : $this->defaultDatabase() . '_lobby';
    }

    /**
     * Point the "lobby" connection at the lobby database, on the default connection's server and login.
     */
    public function configureLobbyConnection(): void
    {
        $lobby = $this->lobbyDatabase();
        if ($this->lobbyConfiguredFor === $lobby) {
            return;
        }
        $config = config('database.connections.' . $this->connectionName);
        if (!is_array($config)) {
            return;
        }
        $config['database'] = $lobby;
        config(['database.connections.' . self::LOBBY_CONNECTION => $config]);
        DB::purge(self::LOBBY_CONNECTION);
        $this->lobbyConfiguredFor = $lobby;
        $this->universes = null;
        $this->names = [];
    }

    /**
     * Whether the lobby database exists and has been installed.
     */
    public function isReady(): bool
    {
        $this->configureLobbyConnection();
        $lobby = $this->lobbyDatabase();
        if (!isset($this->ready[$lobby])) {
            try {
                $this->ready[$lobby] = Schema::connection(self::LOBBY_CONNECTION)->hasTable('lobby_universes')
                    && LobbyUniverse::query()->exists();
            } catch (Throwable) {
                $this->ready[$lobby] = false;
            }
        }

        return $this->ready[$lobby];
    }

    /**
     * Forget what was read from the lobby, after universes were added or changed.
     */
    public function refresh(): void
    {
        $this->ready = [];
        $this->lobbyConfiguredFor = null;
        $this->universes = null;
        $this->names = [];
    }

    /**
     * @return Collection<int, LobbyUniverse>
     */
    public function universes(): Collection
    {
        if ($this->universes === null) {
            $this->universes = $this->isReady()
                ? LobbyUniverse::query()->orderBy('sort')->orderBy('id')->get()
                : new Collection();
        }

        return $this->universes;
    }

    public function defaultUniverse(): LobbyUniverse|null
    {
        return $this->universes()->firstWhere('database', $this->defaultDatabase()) ?? $this->universes()->first();
    }

    public function findBySlug(string $slug): LobbyUniverse|null
    {
        return $this->universes()->firstWhere('slug', $slug);
    }

    public function findById(int $id): LobbyUniverse|null
    {
        return $this->universes()->firstWhere('id', $id);
    }

    /**
     * The universe whose own address was opened. An address with a port is that port's only.
     */
    public function findByAddress(Request $request): LobbyUniverse|null
    {
        return $this->findByHost($request->getHost() . ':' . $request->getPort()) ?? $this->findByHost($request->getHost());
    }

    private function findByHost(string $host): LobbyUniverse|null
    {
        $host = strtolower($host);

        return $this->universes()->first(static fn (LobbyUniverse $universe): bool => $universe->host !== null && strtolower($universe->host) === $host);
    }

    /**
     * The universe the current request, command or job plays in.
     */
    public function current(): LobbyUniverse|null
    {
        return $this->current ?? $this->defaultUniverse();
    }

    public function currentSlug(): string
    {
        return $this->current()->slug ?? 's1';
    }

    /**
     * Play in the given universe from now on in this process.
     */
    public function switchTo(LobbyUniverse $universe): void
    {
        if ($this->current !== null && $this->current->id === $universe->id) {
            return;
        }

        if ($this->baseDatabase === null) {
            $this->baseDatabase = $this->defaultDatabase();
            $this->baseCachePath = (string)config('cache.stores.file.path');
            $this->baseCachePrefix = (string)config('cache.prefix');
        }
        $isDefault = $universe->database === $this->baseDatabase;

        config(['database.connections.' . $this->connectionName . '.database' => $universe->database]);
        DB::purge($this->connectionName);

        // Each universe has its own cache, so cached game data and scheduler locks stay apart.
        $this->useCache(
            $isDefault ? $this->baseCachePath : $this->baseCachePath . '/universe-' . $universe->slug,
            $isDefault ? $this->baseCachePrefix : $this->baseCachePrefix . $universe->slug . '-',
        );
        // Chat channels carry the universe, because player and alliance ids repeat across universes.
        config(['broadcasting.channel_prefix' => $isDefault ? '' : 'u.' . $universe->slug . '.']);

        // Services that keep game data in memory start over in the new universe.
        app()->forgetInstance(SettingsService::class);
        app()->forgetInstance(PlayerServiceFactory::class);
        app()->forgetInstance(PlanetServiceFactory::class);
        app('auth')->forgetGuards();

        $this->current = $universe;
    }

    /**
     * Tell the queue workers to start over: what "queue:restart" does, but in the cache they look in.
     */
    public function restartWorkers(): void
    {
        $this->workerCache()->forever('illuminate:queue:restart', now()->getTimestamp());
    }

    /**
     * The first universe's cache, whatever universe is current. A queue worker keeps the cache it started with, and
     * the database one would follow the default connection to the universe of its last job.
     */
    public function workerCache(): Repository
    {
        $store = (array)config('cache.stores.' . config('cache.default'));
        $store['prefix'] = $this->baseDatabase === null ? (string)config('cache.prefix') : $this->baseCachePrefix;
        if ($store['driver'] === 'file' && $this->baseDatabase !== null) {
            $store['path'] = $this->baseCachePath;
        }
        if ($store['driver'] === 'database' && in_array($store['connection'] ?? null, [null, $this->connectionName], true)) {
            $store['connection'] = self::LOBBY_CONNECTION;
            $store['lock_connection'] = self::LOBBY_CONNECTION;
            $store['table'] = $this->defaultDatabase() . '.' . $store['table'];
        }

        return Cache::build($store);
    }

    private function useCache(string $path, string $prefix): void
    {
        config(['cache.stores.file.path' => $path, 'cache.prefix' => $prefix]);

        $cache = app('cache');
        if (method_exists($cache, 'forgetDriver')) {
            $cache->forgetDriver();
        }
        app()->forgetInstance('cache.store');
    }

    public function switchToSlug(string $slug): void
    {
        $universe = $this->findBySlug($slug);
        if ($universe === null) {
            // A queue worker keeps its list: the universe may have been made after the worker started. Only the list
            // is read again, because the worker's queue uses the lobby connection.
            $this->universes = null;
            $universe = $this->findBySlug($slug);
        }
        if ($universe === null) {
            throw new RuntimeException('Unknown universe "' . $slug . '".');
        }
        $this->switchTo($universe);
    }

    /**
     * The name the universe's own server settings give it.
     */
    public function displayName(LobbyUniverse $universe): string
    {
        if (!isset($this->names[$universe->id])) {
            $name = null;
            try {
                $name = DB::connection(self::LOBBY_CONNECTION)
                    ->table($universe->database . '.settings')
                    ->where('key', 'universe_name')
                    ->value('value');
            } catch (Throwable) {
                // The universe's database may not be migrated yet.
            }
            $this->names[$universe->id] = is_string($name) && $name !== '' ? $name : $universe->name;
        }

        return $this->names[$universe->id];
    }
}
