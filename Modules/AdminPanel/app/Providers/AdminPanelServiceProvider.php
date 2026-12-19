<?php

namespace Modules\AdminPanel\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Services\ModuleSlotService;

/**
 * The Admin Panel module: its own layout with dashboard, players and Dark Matter log. It adds a link to the classic
 * admin bar and to the Modules page; the classic admin pages stay as they are.
 */
class AdminPanelServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'AdminPanel';

    protected string $nameLower = 'adminpanel';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        ModuleSlotService::register('admin.menu', static function (array $data): string {
            return view('adminpanel::partials.menu-link')->render();
        });
        ModuleSlotService::register('admin.modules', static function (array $data): string {
            return view('adminpanel::partials.menu-link')->render();
        });
    }
}
