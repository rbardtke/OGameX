<?php

namespace OGame\Factories;

use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameMissions\AcsDefendMission;
use OGame\GameMissions\AnomalyEncounterMission;
use OGame\GameMissions\AnomalyRewardDeliveryMission;
use OGame\GameMissions\AttackMission;
use OGame\GameMissions\ColonisationMission;
use OGame\GameMissions\DeploymentMission;
use OGame\GameMissions\EspionageMission;
use OGame\GameMissions\ExpeditionMission;
use OGame\GameMissions\MissileMission;
use OGame\GameMissions\Models\MissionPossibleStatus;
use OGame\GameMissions\MoonDestructionMission;
use OGame\GameMissions\RecycleMission;
use OGame\GameMissions\TransportMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Services\FleetMissionService;
use OGame\Services\MessageService;
use OGame\Services\PlanetService;
use OGame\Services\SettingsService;

class GameMissionFactory
{
    /**
     * Core mission types. The key is the mission type ID, the value is the mission class.
     *
     * {
     *   "1": "Attack",
     *   "2": "ACS Attack",
     *   "3": "Transport",
     *   "4": "Deployment",
     *   "5": "ACS Defend",
     *   "6": "Espionage",
     *   "7": "Colonisation",
     *   "8": "Recycle Debris Field",
     *   "9": "Moon Destruction",
     *   "10": "Missile Attack",
     *   "14": "Anomaly Encounter",
     *   "15": "Expedition",
     *   "20": "Anomaly Reward Delivery"
     * }
     *
     * @var array<int, class-string<GameMission>>
     */
    private static array $builtInMissions = [
        1 => AttackMission::class,
        2 => AttackMission::class,
        3 => TransportMission::class,
        4 => DeploymentMission::class,
        5 => AcsDefendMission::class,
        6 => EspionageMission::class,
        7 => ColonisationMission::class,
        8 => RecycleMission::class,
        9 => MoonDestructionMission::class,
        10 => MissileMission::class,
        14 => AnomalyEncounterMission::class,
        15 => ExpeditionMission::class,
        20 => AnomalyRewardDeliveryMission::class,
    ];

    /**
     * Mission types registered by modules (see register()).
     *
     * @var array<int, class-string<GameMission>>
     */
    private static array $registeredMissions = [];

    /**
     * Register an additional mission type (e.g. from a module's service provider). Registering the same type again
     * replaces the earlier registration. Core mission types cannot be replaced.
     *
     * @param int $typeId
     * @param class-string<GameMission> $class
     * @return void
     */
    public static function register(int $typeId, string $class): void
    {
        self::$registeredMissions[$typeId] = $class;
    }

    /**
     * Forget every registered mission type (tests: an application booted with a module disabled must not see the
     * missions an earlier application in the same process registered).
     *
     * @return void
     */
    public static function resetRegistered(): void
    {
        self::$registeredMissions = [];
    }

    /**
     * Whether a mission class is known for this mission type.
     *
     * @param int $typeId
     * @return bool
     */
    public static function isRegistered(int $typeId): bool
    {
        return self::getMissionClass($typeId) !== null;
    }

    /**
     * Get the mission class for a mission type, or null when no mission is registered for it (for example a fleet
     * of a module that has been disabled since it was sent).
     *
     * @param int $typeId
     * @return class-string<GameMission>|null
     */
    public static function getMissionClass(int $typeId): string|null
    {
        return self::getMissionClasses()[$typeId] ?? null;
    }

    /**
     * Get all known mission classes, keyed and sorted by mission type ID.
     *
     * @return array<int, class-string<GameMission>>
     */
    public static function getMissionClasses(): array
    {
        // Core missions take precedence over registered ones.
        $classes = self::$builtInMissions + self::$registeredMissions;
        ksort($classes);
        return $classes;
    }

    /**
     * @return array<GameMission>
     */
    public static function getAllMissions(): array
    {
        $missions = [];
        foreach (self::getMissionClasses() as $typeId => $class) {
            $missions[$typeId] = resolve($class);
        }
        return $missions;
    }

    /**
     * Get the mission object for a mission type. When no mission is registered for the type, a placeholder
     * mission is returned that keeps the fleet where it is (see makeUnregisteredMission()).
     *
     * @param int $missionId
     * @param array<string,mixed> $dependencies
     *
     * @return GameMission
     */
    public static function getMissionById(int $missionId, array $dependencies): GameMission
    {
        $class = self::getMissionClass($missionId);
        if ($class === null) {
            return self::makeUnregisteredMission($dependencies);
        }

        return resolve($class, $dependencies);
    }

    /**
     * Placeholder for a stored fleet whose mission type is not registered (e.g. its module was disabled). The fleet
     * is held as it is: it is not processed, cannot be recalled and no new mission of the type can be sent. Once the
     * mission type is registered again, the fleet is processed normally. Returning the fleet instead is not safe in
     * general, because the real mission may consume its units (e.g. the Exploration Ship of a discovery mission).
     *
     * @param array<string,mixed> $dependencies
     * @return GameMission
     */
    private static function makeUnregisteredMission(array $dependencies): GameMission
    {
        $fleetMissionService = $dependencies['fleetMissionService'] ?? resolve(FleetMissionService::class);
        $messageService = $dependencies['messageService'] ?? resolve(MessageService::class);

        return new class ($fleetMissionService, $messageService, resolve(PlanetServiceFactory::class), resolve(PlayerServiceFactory::class), resolve(SettingsService::class)) extends GameMission {
            protected static string $name = 'Unknown';
            protected static int $typeId = 0;
            protected static bool $hasReturnMission = true;
            protected static FleetSpeedType $fleetSpeedType = FleetSpeedType::peaceful;
            protected static FleetMissionStatus $friendlyStatus = FleetMissionStatus::Neutral;
            protected static bool $allowsEmptyTarget = true;
            protected static bool $recallable = false;

            /**
             * @inheritdoc
             */
            public function isMissionPossible(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units): MissionPossibleStatus
            {
                return new MissionPossibleStatus(false);
            }

            /**
             * @inheritdoc
             */
            public function process(FleetMission $mission): void
            {
                // Hold the fleet until a mission is registered for its type again.
            }

            /**
             * @inheritdoc
             */
            public function cancel(FleetMission $mission): void
            {
                // Hold the fleet until a mission is registered for its type again.
            }

            /**
             * @inheritdoc
             */
            protected function processArrival(FleetMission $mission): void
            {
            }

            /**
             * @inheritdoc
             */
            protected function processReturn(FleetMission $mission): void
            {
            }
        };
    }
}
