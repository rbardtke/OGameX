<?php

namespace Modules\Lobby\Providers;

use Modules\Lobby\Services\LobbyOutgamePages;
use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Contracts\OutgamePages;

/**
 * Optional new start page. While enabled, the login, registration, forgotten-password and reset pages come from this
 * module; the forms still post to Fortify's routes, so signing in works exactly as with the classic page.
 */
class LobbyServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Lobby';

    protected string $nameLower = 'lobby';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->bind(OutgamePages::class, LobbyOutgamePages::class);
    }
}
