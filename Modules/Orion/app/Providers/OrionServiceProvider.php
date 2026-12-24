<?php

namespace Modules\Orion\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Orion\Console\Commands\OrionBooster;
use Modules\Orion\Console\Commands\OrionRun;
use Modules\Orion\Console\Commands\ProcessAnomalies;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\GameConstants\OrionItemConstants;
use Modules\Orion\GameMessages\AnomalyDissipating;
use Modules\Orion\GameMessages\AnomalyRewardArrived;
use Modules\Orion\GameMissions\AnomalyEncounterMission;
use Modules\Orion\GameMissions\AnomalyRewardDeliveryMission;
use Modules\Orion\GameObjects\OrionStationObjects;
use Modules\Orion\Services\OrionBoosterService;
use Modules\Orion\Services\OrionBridge;
use Modules\Orion\Services\OrionDirectives;
use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Contracts\Orion;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\GameMissionFactory;
use OGame\Services\DirectiveRegistry;
use OGame\Services\ItemService;
use OGame\Services\ModuleSlotService;
use OGame\Services\ObjectService;

/**
 * The Orion module: the Interstellar Anomaly Scanner, Lithium and its conversion, anomalies with their waves and
 * reward deliveries, the Control Centre buildings and the Orion boosters. Core reaches it only through the Orion
 * contract (bound here to OrionBridge), the object, item, mission and message registries, and view slots. Disabled,
 * core falls back to NullOrion and plays as a universe without Orion.
 */
class OrionServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Orion';

    protected string $nameLower = 'orion';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    protected array $commands = [
        OrionRun::class,
        OrionBooster::class,
        ProcessAnomalies::class,
    ];

    /**
     * Register the Orion objects and items and the Orion binding.
     *
     * Done in register() rather than boot(), like the Lifeform module: every provider's register() runs before any
     * boot(), so ObjectService and ItemService already know them when other providers boot. Objects are passed as
     * closures (translated titles are built on first use).
     */
    public function register(): void
    {
        parent::register();

        // The scanner and the Control Centre are ordinary planet objects (core planet columns): they join the core
        // station list, so they count for points, fields and the build queue.
        ObjectService::registerObjects(ObjectService::ORION_SCANNER_KEY, OrionStationObjects::scanner(...), true);
        ObjectService::registerObjects(ObjectService::ORION_CONTROL_CENTRE_KEY, OrionStationObjects::controlCentre(...), true);

        // Orion boosters (own table, see OrionBoosterService), filed under the shop groups they had in core.
        ItemService::registerItems(
            'orion',
            OrionItemConstants::TYPES,
            OrionItemConstants::ITEMS,
            ['orion_resource_booster' => 'resources', 'orion_ship_booster' => 'resources', 'lithium_production' => 'resources', 'anomaly_computer' => 'construction'],
            static function (int $userId, string $type, int $durationSeconds): void {
                resolve(OrionBoosterService::class)->activate($userId, $type, intdiv($durationSeconds, 86400));
            },
        );

        // Transient like the Orion services it delegates to. A plain bind() replaces AppServiceProvider's bindIf()
        // NullOrion fallback whichever provider registers first.
        $this->app->bind(Orion::class, OrionBridge::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Directive VIII – Orion, its mission types and its Lithium reward.
        OrionDirectives::register($this->app->make(DirectiveRegistry::class));

        GameMissionFactory::register(OrionConstants::MISSION_ANOMALY_ENCOUNTER, AnomalyEncounterMission::class);
        GameMissionFactory::register(OrionConstants::MISSION_ANOMALY_REWARD_DELIVERY, AnomalyRewardDeliveryMission::class);
        GameMessageFactory::register('anomaly_dissipating', AnomalyDissipating::class);
        GameMessageFactory::register('anomaly_reward_arrived', AnomalyRewardArrived::class);

        // Left menu: the Interstellar Anomaly Scanner page after Facilities.
        ModuleSlotService::register('ingame.menu.facilities', static function (array $data): string {
            return view('orion::slots.menu-entry')->render();
        });
    }

    /**
     * Settle anomaly waves when their owners are offline, and delete ended anomalies.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        // Five minutes: the lock of a scheduler that was killed ends soon (see routes/console.php).
        $schedule->command(ProcessAnomalies::class)->everyMinute()->withoutOverlapping(5);
    }
}
