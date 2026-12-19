<?php

namespace Modules\AdminPanel\Providers;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Kernel;
use Modules\AdminPanel\Http\Middleware\RedirectToPanel;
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

        // Forms on panel pages post to the classic admin routes; send their redirects back into the panel.
        $kernel = $this->app->make(HttpKernel::class);
        if ($kernel instanceof Kernel) {
            $kernel->appendMiddlewareToGroup('web', RedirectToPanel::class);
        }

        ModuleSlotService::register('admin.menu', static function (array $data): string {
            return view('adminpanel::partials.menu-link')->render();
        });
        ModuleSlotService::register('admin.modules', static function (array $data): string {
            return view('adminpanel::partials.menu-link')->render();
        });
    }
}
