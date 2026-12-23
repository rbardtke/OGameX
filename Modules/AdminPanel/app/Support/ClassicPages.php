<?php

namespace Modules\AdminPanel\Support;

use Illuminate\Support\Facades\Route;
use Modules\Lifeform\Http\Controllers\Admin\ArtefactShopController;
use OGame\Http\Controllers\Admin\BannersController;
use OGame\Http\Controllers\Admin\DeveloperShortcutsController;
use OGame\Http\Controllers\Admin\FleetTimingController;
use OGame\Http\Controllers\Admin\ModulesController;
use OGame\Http\Controllers\Admin\RulesController;
use OGame\Http\Controllers\Admin\ServerAdministrationController;
use OGame\Http\Controllers\Admin\ServerSettingsController;
use OGame\Http\Controllers\Admin\ShopCategoriesController;
use OGame\Http\Controllers\Admin\UniverseRewardsController;

/**
 * The classic admin pages the panel shows in its own layout: the classic controller builds the data, the panel
 * renders it, and the forms post to the classic routes (see RedirectToPanel).
 */
final class ClassicPages
{
    /**
     * Panel page key => classic controller, the classic index route, and the label key. A page whose classic route is
     * not registered (its module is disabled) is left out, see available().
     *
     * @var array<string, array{controller: class-string, route: string, label: string}>
     */
    public const array PAGES = [
        'server-settings' => ['controller' => ServerSettingsController::class, 'route' => 'admin.serversettings.index', 'label' => 'nav_server_settings'],
        'server-administration' => ['controller' => ServerAdministrationController::class, 'route' => 'admin.server-administration.index', 'label' => 'nav_server_administration'],
        'developer-shortcuts' => ['controller' => DeveloperShortcutsController::class, 'route' => 'admin.developershortcuts.index', 'label' => 'nav_developer_shortcuts'],
        'fleet-timing' => ['controller' => FleetTimingController::class, 'route' => 'admin.fleettiming.index', 'label' => 'nav_fleet_timing'],
        'universe-rewards' => ['controller' => UniverseRewardsController::class, 'route' => 'admin.universerewards.index', 'label' => 'nav_universe_rewards'],
        'banners' => ['controller' => BannersController::class, 'route' => 'admin.banners.index', 'label' => 'nav_banners'],
        'artefact-shop' => ['controller' => ArtefactShopController::class, 'route' => 'admin.artefactshop.index', 'label' => 'nav_artefact_shop'],
        'shop-categories' => ['controller' => ShopCategoriesController::class, 'route' => 'admin.shopcategories.index', 'label' => 'nav_shop_categories'],
        'rules' => ['controller' => RulesController::class, 'route' => 'admin.rules.index', 'label' => 'nav_rules'],
        'modules' => ['controller' => ModulesController::class, 'route' => 'admin.modules.index', 'label' => 'nav_modules'],
    ];

    /**
     * Name of the hidden form field that marks a post as coming from a panel page (its value is the page key).
     */
    public const string FIELD = '_panel_page';

    /**
     * The pages whose classic route exists: the Artefact Shop page needs the Lifeform module, for example.
     *
     * @return array<key-of<self::PAGES>, value-of<self::PAGES>>
     */
    public static function available(): array
    {
        return array_filter(self::PAGES, static fn (array $page): bool => Route::has($page['route']));
    }
}
