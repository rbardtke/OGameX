<?php

namespace Modules\MobileLayout\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Services\ModuleSlotService;

/**
 * Optional phone layout. Adds a viewport tag, one stylesheet and one script to the game and login layouts;
 * every style applies only below 900 px, so desktop browsers see the game unchanged.
 */
class MobileLayoutServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'MobileLayout';

    protected string $nameLower = 'mobilelayout';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        ModuleSlotService::register('ingame.head', static fn (array $data): string => view('mobilelayout::head', ['area' => 'ingame'])->render());
        ModuleSlotService::register('ingame.body.end', static fn (array $data): string => view('mobilelayout::body-end', ['area' => 'ingame'])->render());
        ModuleSlotService::register('outgame.head', static fn (array $data): string => view('mobilelayout::head', ['area' => 'outgame'])->render());
        ModuleSlotService::register('outgame.body.end', static fn (array $data): string => view('mobilelayout::body-end', ['area' => 'outgame'])->render());
    }
}
