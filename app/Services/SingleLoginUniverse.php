<?php

namespace OGame\Services;

use OGame\Contracts\LoginUniverses;
use OGame\Models\User;

/**
 * The login universe list of a server with one universe: this universe, with its speeds and player count.
 */
class SingleLoginUniverse implements LoginUniverses
{
    public function __construct(private SettingsService $settings)
    {
    }

    public function universes(): array
    {
        return [[
            'slug' => 's1',
            'name' => $this->settings->universeName(),
            'open' => true,
            'economy' => $this->settings->economySpeed(),
            'fleet' => $this->settings->fleetSpeedWar(),
            'players' => User::query()->count(),
        ]];
    }

    public function selected(): string
    {
        return 's1';
    }
}
