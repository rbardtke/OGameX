<?php

namespace Modules\MultiUniverse\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\MultiUniverse\Models\LobbyUniverse;
use OGame\Contracts\LoginUniverses;
use OGame\Services\SingleLoginUniverse;
use Throwable;

/**
 * Every universe of the lobby for the login and registration forms. Speeds and player counts come from each
 * universe's own database, cached for a few minutes because the login page is public.
 */
class LobbyLoginUniverses implements LoginUniverses
{
    private const CACHE_SECONDS = 300;

    public function __construct(private UniverseContext $context, private SingleLoginUniverse $single)
    {
    }

    public function universes(): array
    {
        if (!$this->context->isReady() || $this->context->universes()->isEmpty()) {
            return $this->single->universes();
        }

        return $this->context->universes()
            ->map(function (LobbyUniverse $universe): array {
                $stats = $this->stats($universe);

                return [
                    'slug' => $universe->slug,
                    'name' => $this->context->displayName($universe),
                    'open' => (bool)$universe->is_open,
                    'economy' => $stats['economy'],
                    'fleet' => $stats['fleet'],
                    'players' => $stats['players'],
                ];
            })
            ->values()
            ->all();
    }

    public function selected(): string
    {
        return $this->context->isReady() ? $this->context->currentSlug() : $this->single->selected();
    }

    /**
     * @return array{economy: int|null, fleet: int|null, players: int|null}
     */
    private function stats(LobbyUniverse $universe): array
    {
        /** @var array{economy: int|null, fleet: int|null, players: int|null} $stats */
        $stats = Cache::remember('multiuniverse.login-stats.' . $universe->id, self::CACHE_SECONDS, static function () use ($universe): array {
            $stats = ['economy' => null, 'fleet' => null, 'players' => null];
            try {
                $connection = DB::connection(UniverseContext::LOBBY_CONNECTION);
                $settings = $connection->table($universe->database . '.settings')
                    ->whereIn('key', ['economy_speed', 'fleet_speed_war'])
                    ->pluck('value', 'key');
                $stats['economy'] = (int)($settings['economy_speed'] ?? 1);
                $stats['fleet'] = (int)($settings['fleet_speed_war'] ?? 1);
                $stats['players'] = $connection->table($universe->database . '.users')->count();
            } catch (Throwable) {
                // The universe's database may not be migrated yet.
            }

            return $stats;
        });

        return $stats;
    }
}
