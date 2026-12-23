<?php

namespace Modules\Lifeform\Providers;

use Modules\Lifeform\Console\Commands\SetLifeformXp;
use Modules\Lifeform\GameConstants\DiscoveryConstants;
use Modules\Lifeform\GameMessages\LifeformDiscoveryReport;
use Modules\Lifeform\GameMessages\LifeformQueueCanceled;
use Modules\Lifeform\GameMissions\LifeformDiscoveryMission;
use Modules\Lifeform\GameObjects\LifeformBuildingObjects;
use Modules\Lifeform\GameObjects\LifeformResearchObjects;
use Modules\Lifeform\Services\ArtefactShopService;
use Modules\Lifeform\Services\LifeformDirectives;
use Modules\Lifeform\Services\LifeformPopulationService;
use Modules\Lifeform\Services\LifeformsBridge;
use Modules\Lifeform\Services\LifeformService;
use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Contracts\Lifeforms;
use OGame\Enums\LifeformQueueKind;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\GameMissionFactory;
use OGame\Services\DirectiveRegistry;
use OGame\Services\EventRegistry;
use OGame\Services\ModuleSlotService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;

/**
 * The Lifeform module: species, lifeform buildings and research, population and food, lifeform XP, discovery
 * missions, artefacts and the Artefact Shop, and the Mecha Shipyard. Core reaches it only through the Lifeforms
 * contract (bound here to LifeformsBridge), the object, mission and message registries, and view slots. Disabled,
 * core falls back to NullLifeforms and plays as a universe without lifeforms.
 */
class LifeformServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Lifeform';

    protected string $nameLower = 'lifeform';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    protected array $commands = [
        SetLifeformXp::class,
    ];

    /**
     * Register the lifeform objects and the Lifeforms binding.
     *
     * Done in register() rather than boot(): every provider's register() runs before any boot(), so ObjectService
     * already knows the objects when other providers boot, and in HTTP requests, artisan commands, queue jobs and
     * tests alike. Only closures are passed: the objects (translated titles) are built on first use, when the
     * translator is available.
     */
    public function register(): void
    {
        parent::register();

        ObjectService::registerObjects('lifeform_buildings', LifeformBuildingObjects::get(...));
        ObjectService::registerObjects('lifeform_research', LifeformResearchObjects::get(...));

        // Shared per request / queue job (scoped): the services keep no per-planet state (those caches live on
        // PlanetService / PlayerService), and production asks them thousands of times per page. A plain scoped()
        // binding replaces AppServiceProvider's bindIf() NullLifeforms fallback whichever provider registers first.
        $this->app->scoped(Lifeforms::class, LifeformsBridge::class);
        $this->app->scoped(LifeformService::class);
        $this->app->scoped(LifeformPopulationService::class);
    }

    public function boot(): void
    {
        parent::boot();

        GameMissionFactory::register(DiscoveryConstants::MISSION_TYPE, LifeformDiscoveryMission::class);
        GameMessageFactory::register('lifeform_discovery', LifeformDiscoveryReport::class);
        GameMessageFactory::register('lifeform_queue_canceled', LifeformQueueCanceled::class);

        $this->registerSlots();

        // Directive VI – Alien Life and its mission types.
        LifeformDirectives::register($this->app->make(DirectiveRegistry::class));

        // The Artefact Shop's event, for its banner.
        $this->app->make(EventRegistry::class)->add(
            'artefact_shop',
            static fn (): string => (string)__('t_items.artefact_shop.title'),
            static fn (int $time): bool => resolve(ArtefactShopService::class)->isActive($time),
            static fn (): string => route('artefactshop.index'),
        );
    }

    /**
     * The module's parts of core pages.
     */
    private function registerSlots(): void
    {
        // Commander bar: lifeform icon with the planet's species (planets only).
        ModuleSlotService::register('ingame.commanderbar', static function (array $data): string {
            $planet = $data['planet'] ?? null;
            if (!$planet instanceof PlanetService || !$planet->isPlanet()) {
                return '';
            }

            return view('lifeform::slots.commanderbar', ['species' => resolve(Lifeforms::class)->getSpecies($planet)])->render();
        });

        // Left menu: Lifeform after Research, the Artefact Shop after the Shop while its event runs.
        ModuleSlotService::register('ingame.menu.research', static function (array $data): string {
            return view('lifeform::slots.menu-entry')->render();
        });
        ModuleSlotService::register('ingame.menu.shop', static function (array $data): string {
            return resolve(ArtefactShopService::class)->isActive() ? view('lifeform::slots.artefact-shop-menu')->render() : '';
        });

        // Overview: lifeform building and research boxes (planets only).
        foreach (['overview.buildings' => LifeformQueueKind::Building, 'overview.research' => LifeformQueueKind::Research] as $slot => $kind) {
            ModuleSlotService::register($slot, static function (array $data) use ($kind): string {
                $planet = $data['planet'] ?? null;
                $boxes = $planet instanceof PlanetService ? resolve(Lifeforms::class)->getOverviewBoxes($planet) : null;
                if ($boxes === null) {
                    return '';
                }

                return view('lifeform::slots.overview-boxes', ['kind' => $kind, 'boxes' => $boxes])->render();
            });
        }

        // Resource settings: button to the Lifeform Player Bonuses page.
        ModuleSlotService::register('resources.settings', static function (array $data): string {
            return view('lifeform::slots.resource-settings-button')->render();
        });

        // Classic admin bar: Artefact Shop setup.
        ModuleSlotService::register('admin.menu', static function (array $data): string {
            return view('lifeform::slots.admin-menu')->render();
        });
    }
}
