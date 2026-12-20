<?php

namespace Modules\CombatSimulator\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Services\ModuleSlotService;

/**
 * The combat simulator: a game menu page that simulates fights in the browser with the game's own battle engine
 * (compiled to WebAssembly), with the defender loaded from espionage report API keys.
 */
class CombatSimulatorServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'CombatSimulator';

    protected string $nameLower = 'combatsimulator';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        ModuleSlotService::register('ingame.menu', static function (array $data): string {
            return view('combatsimulator::partials.menu-link')->render();
        });
    }
}
