<?php

namespace OGame\Factories;

use Illuminate\Contracts\Container\BindingResolutionException;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\GameMessages\AcsDefendArrivalHost;
use OGame\GameMessages\AcsDefendArrivalSender;
use OGame\GameMessages\AllianceApplicationReceived;
use OGame\GameMessages\AllianceBroadcast;
use OGame\GameMessages\AnomalyDissipating;
use OGame\GameMessages\AnomalyRewardArrived;
use OGame\GameMessages\BattleReport;
use OGame\GameMessages\BuddyRemoved;
use OGame\GameMessages\BuddyRequestAccepted;
use OGame\GameMessages\BuddyRequestReceived;
use OGame\GameMessages\ColonyEstablished;
use OGame\GameMessages\ColonyEstablishFailAstrophysics;
use OGame\GameMessages\DebrisFieldHarvest;
use OGame\GameMessages\DefenderEspionageDetected;
use OGame\GameMessages\EspionageReport;
use OGame\GameMessages\ExpeditionBattle;
use OGame\GameMessages\ExpeditionBattleAliens;
use OGame\GameMessages\ExpeditionBattlePirates;
use OGame\GameMessages\ExpeditionFailed;
use OGame\GameMessages\ExpeditionFailedAndDelay;
use OGame\GameMessages\ExpeditionFailedAndSpeedup;
use OGame\GameMessages\ExpeditionGainDarkMatter;
use OGame\GameMessages\ExpeditionGainItem;
use OGame\GameMessages\ExpeditionGainResources;
use OGame\GameMessages\ExpeditionGainShips;
use OGame\GameMessages\ExpeditionLossOfFleet;
use OGame\GameMessages\ExpeditionMerchantFound;
use OGame\GameMessages\FleetDeployment;
use OGame\GameMessages\FleetDeploymentWithResources;
use OGame\GameMessages\FleetLostContact;
use OGame\GameMessages\FleetUnionInvite;
use OGame\GameMessages\MissileAttackReport;
use OGame\GameMessages\MissileDefenseReport;
use OGame\GameMessages\MoonDestroyed;
use OGame\GameMessages\MoonDestructionCatastrophic;
use OGame\GameMessages\MoonDestructionFailure;
use OGame\GameMessages\MoonDestructionMissionFailed;
use OGame\GameMessages\MoonDestructionRepelled;
use OGame\GameMessages\MoonDestructionSuccess;
use OGame\GameMessages\PlanetRelocationSuccess;
use OGame\GameMessages\ReturnOfFleet;
use OGame\GameMessages\ReturnOfFleetWithResources;
use OGame\GameMessages\TransportArrived;
use OGame\GameMessages\TransportReceived;
use OGame\GameMessages\WelcomeMessage;
use OGame\GameMessages\WreckFieldRepairCompleted;
use OGame\Models\Message;
use RuntimeException;

class GameMessageFactory
{
    /**
     * Keys added by register() (modules), so resetRegistered() can remove them again.
     *
     * @var array<string, true>
     */
    private static array $registeredKeys = [];

    /**
     * Array of all game message classes. The key is the message key, the value is the class name.
     * This is used to create a new instance of a game message based on a message model.
     *
     * When adding a new core game message class, make sure to add it here. Modules use register() instead.
     *
     * @var array<string, class-string<GameMessage>>
     */
    private static array $gameMessageClasses = [
        'welcome_message' => WelcomeMessage::class,
        'return_of_fleet_with_resources' => ReturnOfFleetWithResources::class,
        'return_of_fleet' => ReturnOfFleet::class,
        'transport_arrived' => TransportArrived::class,
        'transport_received' => TransportReceived::class,
        'colony_established' => ColonyEstablished::class,
        'colony_establish_fail_astrophysics' => ColonyEstablishFailAstrophysics::class,
        'fleet_deployment' => FleetDeployment::class,
        'fleet_deployment_with_resources' => FleetDeploymentWithResources::class,
        'acs_defend_arrival_sender' => AcsDefendArrivalSender::class,
        'acs_defend_arrival_host' => AcsDefendArrivalHost::class,
        'espionage_report' => EspionageReport::class,
        'espionage_detected' => DefenderEspionageDetected::class,
        'battle_report' => BattleReport::class,
        'fleet_lost_contact' => FleetLostContact::class,
        'debris_field_harvest' => DebrisFieldHarvest::class,

        'expedition_battle' => ExpeditionBattle::class,
        'expedition_battle_pirates' => ExpeditionBattlePirates::class,
        'expedition_battle_aliens' => ExpeditionBattleAliens::class,
        'expedition_gain_dark_matter' => ExpeditionGainDarkMatter::class,
        'expedition_failed' => ExpeditionFailed::class,
        'expedition_failed_and_delay' => ExpeditionFailedAndDelay::class,
        'expedition_loss_of_fleet' => ExpeditionLossOfFleet::class,
        'expedition_failed_and_speedup' => ExpeditionFailedAndSpeedup::class,
        'expedition_gain_item' => ExpeditionGainItem::class,
        'expedition_gain_resources' => ExpeditionGainResources::class,
        'expedition_gain_ships' => ExpeditionGainShips::class,
        'expedition_merchant_found' => ExpeditionMerchantFound::class,

        // Buddy system messages
        'buddy_request_received' => BuddyRequestReceived::class,
        'buddy_request_accepted' => BuddyRequestAccepted::class,
        'buddy_removed' => BuddyRemoved::class,

        // Missile attack messages
        'missile_attack_report' => MissileAttackReport::class,
        'missile_defense_report' => MissileDefenseReport::class,

        // Alliance messages
        'alliance_broadcast' => AllianceBroadcast::class,
        'alliance_application_received' => AllianceApplicationReceived::class,

        // Fleet union messages
        'fleet_union_invite' => FleetUnionInvite::class,

        // Planet relocation messages
        'planet_relocation_success' => PlanetRelocationSuccess::class,

        // Moon destruction messages
        'moon_destruction_success' => MoonDestructionSuccess::class,
        'moon_destruction_failure' => MoonDestructionFailure::class,
        'moon_destruction_catastrophic' => MoonDestructionCatastrophic::class,
        'moon_destroyed' => MoonDestroyed::class,
        'moon_destruction_mission_failed' => MoonDestructionMissionFailed::class,
        'moon_destruction_repelled' => MoonDestructionRepelled::class,

        // Wreck field messages
        'wreck_field_repair_completed' => WreckFieldRepairCompleted::class,

        // Orion anomaly messages
        'anomaly_dissipating' => AnomalyDissipating::class,
        'anomaly_reward_arrived' => AnomalyRewardArrived::class,
    ];

    /**
     * Register an additional game message (e.g. from a module's service provider). Registering the same key again
     * replaces the earlier registration.
     *
     * @param string $key
     * @param class-string<GameMessage> $class
     * @return void
     */
    public static function register(string $key, string $class): void
    {
        self::$gameMessageClasses[$key] = $class;
        self::$registeredKeys[$key] = true;
    }

    /**
     * Forget every registered game message (tests: an application booted with a module disabled must not see the
     * messages an earlier application in the same process registered).
     *
     * @return void
     */
    public static function resetRegistered(): void
    {
        foreach (array_keys(self::$registeredKeys) as $key) {
            unset(self::$gameMessageClasses[$key]);
        }
        self::$registeredKeys = [];
    }

    /**
     * Whether a game message class is known for this message key.
     *
     * @param string $key
     * @return bool
     */
    public static function isRegistered(string $key): bool
    {
        return isset(self::$gameMessageClasses[$key]);
    }

    /**
     * @return array<GameMessage>
     */
    public static function getAllGameMessages(): array
    {
        $gameMessages = [];
        foreach (self::$gameMessageClasses as $id => $class) {
            try {
                // Create a new instance of the game message class and pass a new (empty) Message object to it.
                $gameMessages[$id] = resolve($class, ['message' => new Message()]);
            } catch (BindingResolutionException $e) {
                throw new RuntimeException('Game message not found: ' . $class);
            }
        }
        return $gameMessages;
    }

    /**
     * Create a game message instance based on a message model.
     *
     * @param Message $message
     * @return GameMessage
     */
    public static function createGameMessage(Message $message): GameMessage
    {
        if (!self::isRegistered($message->key)) {
            return self::makeUnregisteredGameMessage($message);
        }

        try {
            return resolve(self::$gameMessageClasses[$message->key], ['message' => $message]);
        } catch (BindingResolutionException $e) {
            throw new RuntimeException('Game message not found: ' . $message->key);
        }
    }

    /**
     * Placeholder for a stored message whose key is not registered (e.g. its module was disabled). The message tabs
     * only list registered keys, so this is only reached when a message is opened by its ID. It renders through the
     * normal translation lookup (showing the raw translation key when the texts are not loaded) instead of failing.
     *
     * @param Message $message
     * @return GameMessage
     */
    private static function makeUnregisteredGameMessage(Message $message): GameMessage
    {
        return new class ($message, resolve(PlanetServiceFactory::class), resolve(PlayerServiceFactory::class)) extends GameMessage {
            protected function initialize(): void
            {
                $this->key = $this->message->key;
                $this->params = [];
                $this->tab = 'universe';
                $this->subtab = 'universe';
            }
        };
    }

    /**
     * Get all class keys that have a certain tab and optionally subtab. This is for knowing which messages to display
     * in the game messages page in what tab/subtab.
     *
     * @param string $tab
     * @param string|null $subtab
     * @return array<int, string>
     */
    public static function GetGameMessageKeysByTab(string $tab, string|null $subtab = null): array
    {
        $matchingKeys = [];

        foreach (self::$gameMessageClasses as $id => $className) {
            try {
                $gameMessage = resolve($className);
                if ($gameMessage->getTab() === $tab && ($subtab === null || $gameMessage->getSubtab() === $subtab)) {
                    $matchingKeys[] = $id;
                }
            } catch (BindingResolutionException $e) {
                throw new RuntimeException('Game message not found: ' . $className);
            }
        }

        return $matchingKeys;
    }
}
