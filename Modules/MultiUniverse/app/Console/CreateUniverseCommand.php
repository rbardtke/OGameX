<?php

namespace Modules\MultiUniverse\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\MultiUniverse\Models\LobbyUniverse;
use Modules\MultiUniverse\Services\UniverseContext;

/**
 * Adds a universe: its database with every migration, its name and, if wanted, its own address.
 */
class CreateUniverseCommand extends Command
{
    protected $signature = 'ogamex:universe:create
        {slug : Short id such as s2}
        {name : Universe name}
        {--host= : Own address such as s2.example.com (optional)}
        {--database= : Database name (default: the first universe\'s database with _<slug> appended)}';

    protected $description = 'Create a new universe with its own database';

    public function handle(UniverseContext $context): int
    {
        if (!$context->isReady()) {
            $this->error('Run php artisan ogamex:universe:install first.');
            return self::FAILURE;
        }

        $slug = strtolower((string)$this->argument('slug'));
        if (!preg_match('/^[a-z0-9-]{1,20}$/', $slug)) {
            $this->error('The id may only have letters, digits and dashes (at most 20).');
            return self::FAILURE;
        }
        if ($context->findBySlug($slug) !== null) {
            $this->error('Universe ' . $slug . ' already exists.');
            return self::FAILURE;
        }

        $name = mb_substr(trim((string)$this->argument('name')), 0, 20);
        $database = (string)($this->option('database') ?: $context->defaultDatabase() . '_' . str_replace('-', '_', $slug));
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $database)) {
            $this->error('Invalid database name.');
            return self::FAILURE;
        }
        $host = $this->option('host');
        $host = is_string($host) && $host !== '' ? strtolower($host) : null;
        if ($host !== null && !LobbyUniverse::isAddress($host)) {
            $this->error(__('multiuniverse::t_multiuniverse.host_invalid'));
            return self::FAILURE;
        }
        if ($host !== null && LobbyUniverse::query()->where('host', $host)->exists()) {
            $this->error(__('multiuniverse::t_multiuniverse.host_taken'));
            return self::FAILURE;
        }

        DB::connection(UniverseContext::LOBBY_CONNECTION)
            ->statement('CREATE DATABASE IF NOT EXISTS `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $universe = LobbyUniverse::query()->create([
            'slug' => $slug,
            'name' => $name,
            'database' => $database,
            'host' => $host,
            // Opened when its tables are complete: a login before that could not make a whole player.
            'is_open' => false,
            'sort' => (int)LobbyUniverse::query()->max('sort') + 1,
        ]);
        $context->refresh();

        $this->info('Migrating ' . $database . ' ...');
        $previous = $context->current();
        try {
            $context->switchTo($universe);
            $code = $this->call('migrate', ['--force' => true]);
        } finally {
            if ($previous !== null) {
                $context->switchTo($previous);
            }
        }
        if ($code !== self::SUCCESS) {
            $this->error('Migrating the new universe failed; it stays in the list, closed, so the migration can be run again with: '
                . 'php artisan ogamex:universe:run --universe=' . $slug . ' -- migrate --force'
                . ' Then open it on the admin page.');
            return self::FAILURE;
        }

        DB::connection(UniverseContext::LOBBY_CONNECTION)->table($database . '.settings')->updateOrInsert(
            ['key' => 'universe_name'],
            ['value' => $name, 'created_at' => now(), 'updated_at' => now()],
        );
        $universe->update(['is_open' => true]);
        $context->refresh();

        $this->info('Universe ' . $slug . ' (' . $name . ') is ready.');

        return self::SUCCESS;
    }
}
