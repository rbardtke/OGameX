<?php

namespace Modules\Empire\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Services\ModuleSlotService;

/**
 * The Empire View module: live OGame's overview of all planets or moons, linked from the game's left menu.
 */
class EmpireServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Empire';

    protected string $nameLower = 'empire';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        ModuleSlotService::register('ingame.menu', static function (array $data): string {
            return view('empire::partials.menu-link')->render();
        });
    }
}
