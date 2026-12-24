<?php

namespace Modules\MultiUniverse\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\MultiUniverse\Models\LobbyAccount;
use Modules\MultiUniverse\Models\LobbyPlayer;
use Modules\MultiUniverse\Models\LobbyUniverse;
use Modules\MultiUniverse\Services\UniverseContext;
use OGame\Models\User;
use OGame\Services\SettingsService;

/**
 * Makes the lobby: its database and tables, the install's existing universe as the first universe,
 * and a lobby account for each of its players (same email and password). Safe to run again.
 */
class InstallLobbyCommand extends Command
{
    protected $signature = 'ogamex:universe:install {--slug=s1 : Short id of the existing universe}';

    protected $description = 'Create the multi-universe lobby and import the existing universe and its players';

    public function handle(UniverseContext $context, SettingsService $settings): int
    {
        $lobby = $context->lobbyDatabase();
        $this->info('Lobby database: ' . $lobby);
        DB::statement('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $lobby) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $context->refresh();
        $context->configureLobbyConnection();
        DB::purge(UniverseContext::LOBBY_CONNECTION);

        $this->call('migrate', [
            '--database' => UniverseContext::LOBBY_CONNECTION,
            '--path' => module_path('MultiUniverse', 'database/lobby-migrations'),
            '--realpath' => true,
            '--force' => true,
        ]);

        $universe = LobbyUniverse::query()->firstOrCreate(
            ['database' => $context->defaultDatabase()],
            ['slug' => (string)$this->option('slug'), 'name' => $settings->universeName(), 'is_open' => true, 'sort' => 1],
        );
        $context->refresh();

        // Links whose player is gone or now belongs to another email (for example after the universe's
        // database was restored from a backup) no longer hold.
        $removed = 0;
        foreach (LobbyPlayer::query()->where('universe_id', $universe->id)->get() as $link) {
            $account = LobbyAccount::query()->find($link->account_id);
            $user = User::query()->find($link->user_id);
            if ($account === null || $user === null || strcasecmp($user->email, $account->email) !== 0) {
                $link->delete();
                $removed++;
            }
        }
        if ($removed > 0) {
            $this->warn($removed . ' outdated player links removed.');
        }

        $imported = 0;
        $skipped = 0;
        User::query()->orderBy('id')->chunk(200, function ($users) use ($universe, &$imported, &$skipped): void {
            foreach ($users as $user) {
                /** @var User $user */
                $link = LobbyPlayer::query()->where('universe_id', $universe->id)->where('user_id', $user->id)->first();
                if ($link !== null) {
                    // Admins named since the last run (ogamex:admin:assign-role) become admins of the lobby.
                    if ($user->hasRole('admin')) {
                        LobbyAccount::query()->whereKey($link->account_id)->update(['is_admin' => true]);
                    }
                    continue;
                }
                if (LobbyAccount::query()->where('email', $user->email)->exists()) {
                    $this->warn('Skipped ' . $user->username . ': another account already uses ' . $user->email);
                    $skipped++;
                    continue;
                }
                $account = LobbyAccount::query()->create([
                    'email' => $user->email,
                    'password' => $user->password,
                    'lang' => $user->lang ?: 'en',
                    'is_admin' => $user->hasRole('admin'),
                ]);
                LobbyPlayer::query()->create(['account_id' => $account->id, 'universe_id' => $universe->id, 'user_id' => $user->id]);
                $imported++;
            }
        });

        $this->info('Universe ' . $universe->slug . ' uses database ' . $universe->database . '.');
        $this->info($imported . ' players imported as lobby accounts' . ($skipped > 0 ? ', ' . $skipped . ' skipped' : '') . '.');

        return self::SUCCESS;
    }
}
