<?php

namespace OGame\GameMissions\Abstracts;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Contracts\Lifeforms;
use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameMessages\FleetLostContact;
use OGame\GameMessages\ReturnOfFleet;
use OGame\GameMessages\ReturnOfFleetWithResources;
use OGame\GameMissions\BattleEngine\Models\AttackerFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleet;
use OGame\GameMissions\BattleEngine\Models\DefenderFleetResult;
use OGame\GameMissions\ExpeditionMission;
use OGame\GameMissions\MissileMission;
use OGame\GameMissions\Models\MissionPossibleStatus;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\DirectiveService;
use OGame\Services\FleetMissionService;
use OGame\Services\FleetUnionService;
use OGame\Services\MessageService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;

abstract class GameMission
{
    /**
     * @var string The name of the mission shown in the GUI.
     */
    protected static string $name;

    /**
     * @var int The type ID of the mission.
     */
    protected static int $typeId;

    /**
     * @var bool Whether this mission has a return mission by default.
     */
    protected static bool $hasReturnMission;

    /**
     * @var bool Whether this mission is blocked when the server-wide attack block is active.
     */
    protected static bool $blockedByServerAttackBlock = false;

    /**
     * @var FleetSpeedType The fleet speed type for this mission.
     */
    protected static FleetSpeedType $fleetSpeedType;

    /**
     * @var FleetMissionStatus The friendly status for UI styling.
     */
    protected static FleetMissionStatus $friendlyStatus;

    /**
     * @var bool Whether this mission may arrive without a target planet/moon (planet_id_to is null), e.g. colonisation
     *  of an empty position, a debris field or an expedition. Other missions return when their target is gone.
     */
    protected static bool $allowsEmptyTarget = false;

    /**
     * @var bool Whether the player can recall this mission while it is underway.
     */
    protected static bool $recallable = true;

    /**
     * @var bool Whether the fleet takes one of the player's fleet slots while it is underway (an NPC transport such as
     *  the Orion reward delivery does not).
     */
    protected static bool $usesFleetSlot = true;

    /**
     * @var bool Whether the holding time is part of time_arrival (ACS Defend, Anomaly Encounter): the mission is
     *  processed when its holding time ends and the fleet physically arrives at time_arrival - time_holding.
     */
    protected static bool $holdingIncludedInArrival = false;

    /**
     * @var bool Whether the fleet holds at its target until the target ends (Anomaly Encounter: the anomaly's last
     *  wave): there are no holding hours to choose (a sent holding time is ignored), and the way back takes as long
     *  as the way there. The fleet page shows the return time from the target's end.
     */
    protected static bool $holdsUntilTargetEnds = false;

    /**
     * @var FleetMissionStatus|null The status the event list shows for this mission whoever sent it (e.g. Neutral
     *  for an NPC transport bringing the player something); null: decided by the sender and the mission type.
     */
    protected static FleetMissionStatus|null $eventListStatus = null;

    /**
     * @param FleetMissionService $fleetMissionService
     * @param MessageService $messageService
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PlayerServiceFactory $playerServiceFactory
     * @param SettingsService $settings
     */
    public function __construct(protected FleetMissionService $fleetMissionService, protected MessageService $messageService, protected PlanetServiceFactory $planetServiceFactory, protected PlayerServiceFactory $playerServiceFactory, protected SettingsService $settings)
    {
    }

    public static function getName(): string
    {
        return static::$name;
    }

    public static function hasReturnMission(): bool
    {
        return static::$hasReturnMission;
    }

    public static function getTypeId(): int
    {
        return static::$typeId;
    }

    public static function isBlockedByServerAttackBlock(): bool
    {
        return static::$blockedByServerAttackBlock;
    }

    /**
     * Whether this mission may arrive without a target planet/moon.
     *
     * @return bool
     */
    public static function allowsEmptyTarget(): bool
    {
        return static::$allowsEmptyTarget;
    }

    /**
     * Whether the player can recall this mission while it is underway.
     *
     * @return bool
     */
    public static function isRecallable(): bool
    {
        return static::$recallable;
    }

    /**
     * Whether the fleet takes one of the player's fleet slots while it is underway.
     *
     * @return bool
     */
    public static function usesFleetSlot(): bool
    {
        return static::$usesFleetSlot;
    }

    /**
     * Whether the holding time of this mission is part of its time_arrival.
     *
     * @return bool
     */
    public static function isHoldingIncludedInArrival(): bool
    {
        return static::$holdingIncludedInArrival;
    }

    /**
     * Whether the fleet holds at its target until the target ends, without holding hours to choose.
     *
     * @return bool
     */
    public static function holdsUntilTargetEnds(): bool
    {
        return static::$holdsUntilTargetEnds;
    }

    /**
     * The status the event list shows for this mission whoever sent it, or null when it depends on the sender.
     *
     * @return FleetMissionStatus|null
     */
    public static function getEventListStatus(): FleetMissionStatus|null
    {
        return static::$eventListStatus;
    }

    /**
     * Get the fleet speed type for this mission.
     *
     * @return FleetSpeedType
     */
    public static function getFleetSpeedType(): FleetSpeedType
    {
        return static::$fleetSpeedType;
    }

    /**
     * Get the friendly status for UI styling.
     *
     * @return FleetMissionStatus
     */
    public static function getFriendlyStatus(): FleetMissionStatus
    {
        return static::$friendlyStatus;
    }

    /**
     * Checks if the mission is possible under the given circumstances.
     * Child classes should call parent::isMissionPossible() first and return early if not possible,
     * then add their own mission-specific checks.
     *
     * @param PlanetService $planet The planet from which the mission is sent.
     * @param Coordinate $targetCoordinate The target coordinate of the mission.
     * @param PlanetType $targetType The type of the target.
     * @param UnitCollection $units The units that are sent on the mission.
     * @return MissionPossibleStatus
     */
    public function isMissionPossible(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units): MissionPossibleStatus
    {
        // Cannot send missions while in vacation mode
        $player = $planet->getPlayer();
        if ($player === null) {
            return new MissionPossibleStatus(false);
        }
        if ($player->isInVacationMode()) {
            return new MissionPossibleStatus(false, __('You cannot send missions while in vacation mode!'));
        }

        if (static::$blockedByServerAttackBlock && $this->settings->attackBlockActive()) {
            return new MissionPossibleStatus(false, __('The attack block is active. In that time only friendly fleets can be started.'));
        }

        // If mission from and to coordinates and types are the same, the mission is not possible.
        if ($planet->getPlanetCoordinates()->equals($targetCoordinate) && $planet->getPlanetType() === $targetType) {
            return new MissionPossibleStatus(false);
        }

        // Default: mission is possible. Child classes should call parent first and then add their own checks.
        return new MissionPossibleStatus(true);
    }

    /**
     * Called before a recall takes its locks, for what has to be settled first.
     */
    public function beforeCancel(FleetMission $mission): void
    {
    }

    /**
     * Cancel an already started mission.
     *
     * @param FleetMission $mission
     * @return void
     */
    public function cancel(FleetMission $mission): void
    {
        // Handle fleet recall from union (remove from union, delete empty union)
        if ($mission->isInUnion()) {
            $fleetUnionService = resolve(FleetUnionService::class);
            $fleetUnionService->handleFleetRecall($mission);
        }

        $currentTime = (int)Date::now()->timestamp;

        // Store the original arrival time before modifying it.
        // For ACS Defend, we need physical arrival time for return trip calculation.
        $originalArrivalTime = $mission->time_arrival;
        if (FleetMission::isHoldingIncludedInArrival($mission->mission_type) && $mission->time_holding !== null) {
            $physicalArrivalTime = $mission->time_arrival - $mission->time_holding;
            $hasArrived = $physicalArrivalTime <= $currentTime;
            // For ACS Defend (and Anomaly Encounter), use physical arrival time for adjustment
            $originalArrivalTimeForAdjustment = $physicalArrivalTime;
        } else {
            $hasArrived = $mission->time_arrival <= $currentTime;
            $originalArrivalTimeForAdjustment = $originalArrivalTime;
        }

        // Always update time_arrival to now for consistency.
        // This ensures startReturn() calculates departure time as "now".
        $mission->time_arrival = $currentTime;

        // Clear the holding time for recalled missions (expeditions, ACS Defend, etc.)
        // The fleet should return immediately without waiting at the destination.
        // Only set to 0 if there was a holding time, to avoid changing null to 0 for missions that don't use holding time.
        if ($mission->time_holding !== null) {
            $mission->time_holding = 0;
        }

        // Mark parent mission as canceled.
        $mission->canceled = 1;
        $mission->processed = 1;
        $mission->save();

        // Start the return mission with the resources and units of the original mission.
        // getResources() already includes parent mission resources.
        // If the mission had already arrived, we need to adjust the return trip calculation.
        // The adjustment ensures the return takes the same time as the original outbound trip,
        // not including any elapsed hold time.
        $returnTripAdjustment = $hasArrived ? ($originalArrivalTimeForAdjustment - $currentTime) : 0;
        $this->startReturn($mission, $this->fleetMissionService->getResources($mission), $this->fleetMissionService->getFleetUnits($mission), $returnTripAdjustment);
    }

    /**
     * Generic sanity checks before starting a mission to make sure all requirements are met.
     *
     * @param PlanetService $planet
     * @param Coordinate $targetCoordinate
     * @param PlanetType $targetType
     * @param UnitCollection $units
     * @param Resources $resources
     * @return void
     * @throws Exception
     */
    public function startMissionSanityChecks(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units, Resources $resources): void
    {
        if (!$planet->hasResources($resources)) {
            throw new Exception('Not enough resources on the planet to send the fleet.');
        }

        if (!$planet->hasUnits($units)) {
            $unitNames = [];
            foreach ($units->units as $unit) {
                $unitNames[] = $unit->unitObject->machine_name;
            }

            $unitNames = implode(', ', $unitNames);
            throw new Exception('Not enough units on the planet to send the fleet. Units required: ' . $unitNames);
        }

        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Mission origin planet has no owner.');
        }
        // Only the fleet slots here: what a mission type adds is checked after whether the mission is possible at all.
        self::checkFreeSlots($player);

        $missionPossibleStatus = $this->isMissionPossible($planet, $targetCoordinate, $targetType, $units);
        if (!$missionPossibleStatus->possible) {
            throw new Exception($missionPossibleStatus->error !== '' ? $missionPossibleStatus->error : __('This mission is not possible.'));
        }
    }

    /**
     * Check that the player can send one more fleet of this mission type. Checked again with the player locked, right
     * before the fleet is saved.
     *
     * @throws Exception
     */
    protected function checkFreeSlots(PlayerService $player): void
    {
        if ($player->getFleetSlotsInUse() >= $player->getFleetSlotsMax()) {
            throw new Exception('Maximum number of fleets reached.');
        }
    }

    /**
     * Deduct mission resources from the planet (when starting mission).
     * Uses atomic database operations to prevent race conditions from concurrent fleet dispatches.
     * Both resources and units are deducted in a single transaction - if either fails, both are rolled back.
     *
     * @throws Exception If insufficient resources or units (atomic check failed).
     */
    public function deductMissionResources(PlanetService $planet, Resources $resources, UnitCollection $units): void
    {
        if (!$planet->deductResourcesAndUnitsAtomic($resources, $units)) {
            throw new Exception(__('Not enough resources or units on the planet to send the fleet.'));
        }
    }

    /**
     * Start a new mission.
     *
     * @param PlanetService $planet The planet where the fleet is sent from.
     * @param Coordinate $targetCoordinate The target coordinate of the mission.
     * @param PlanetType $targetType The type of the target.
     * @param UnitCollection $units The units that are sent on the mission.
     * @param Resources $resources The resources that are sent on the mission.
     * @param float $speedPercent The speed percent of the fleet.
     * @param int $holdingHours The holding time of the fleet. The number represents the amount of hours the fleet will wait at the target planet and/or how long expedition will last.
     * @param int $parentId The parent mission ID if this is a follow-up mission.
     * @param float $food Lifeform food loaded: carried like the resources, delivered by Transport and Deployment,
     *     otherwise brought back.
     * @return FleetMission The created fleet mission.
     * @throws Exception
     */
    public function start(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, UnitCollection $units, Resources $resources, float $speedPercent, int $holdingHours = 0, int $parentId = 0, bool $retreatAfterDefenderRetreat = false, float $food = 0): FleetMission
    {
        if ($units->getAmount() < 1) {
            throw new Exception(__('t_ingame.fleet.err_no_ships'));
        }

        $food = floor($food);
        if ($food < 0) {
            throw new Exception(__('Resource amounts cannot be negative.'));
        }
        if ($food > 0 && (!resolve(Lifeforms::class)->enabled() || $food > floor(resolve(Lifeforms::class)->getFood($planet)))) {
            throw new Exception('Not enough resources on the planet to send the fleet.');
        }

        $consumption = $this->fleetMissionService->calculateConsumption($planet, $units, $targetCoordinate, $holdingHours, $speedPercent);
        $consumption_resources = new Resources(0, 0, $consumption, 0);

        $total_deuterium = $resources->deuterium->get() + $consumption_resources->deuterium->get();
        $deduct_resources = new Resources($resources->metal->get(), $resources->crystal->get(), $total_deuterium, 0);

        $this->startMissionSanityChecks($planet, $targetCoordinate, $targetType, $units, $deduct_resources);

        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Mission origin planet has no owner.');
        }
        $totalCargoCapacity = $units->getTotalCargoCapacity($player);
        $totalFuelCapacity = $units->getTotalFuelCapacity($player);

        // Check if the player has sufficient deuterium storage capacity for the fleet.
        if ($totalFuelCapacity < $consumption) {
            throw new Exception(__('You don\'t have sufficient storage capacity!'));
        }

        // Check if the fleet will exceed the fleet cargo capacity.
        $total_resources = $resources->sum() + $food;
        if ($total_resources > $totalCargoCapacity) {
            throw new Exception('Resources exceed fleet cargo capacity.');
        }

        // Time this fleet mission will depart (now).
        $time_start = (int)Date::now()->timestamp;

        // Time fleet mission will arrive.
        // TODO: refactor calculate to gamemission base class?
        $time_end = $time_start + $this->fleetMissionService->calculateFleetMissionDuration($planet, $targetCoordinate, $units, $this, $speedPercent);

        $mission = new FleetMission();

        // Set the parent mission if it exists. This indicates that this mission is a follow-up (return)
        // mission linked to a previous mission.
        if (!empty($parentId)) {
            $parentMission = $this->fleetMissionService->getFleetMissionById($parentId);
            if ($parentMission === null) {
                throw new Exception('Parent mission not found.');
            }
            $mission->parent_id = $parentMission->id;
        }

        $mission->user_id = $player->getId();

        $mission->type_from = $planet->getPlanetType()->value;
        $mission->planet_id_from = $planet->getPlanetId();
        $mission->galaxy_from = $planet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $planet->getPlanetCoordinates()->system;
        $mission->position_from = $planet->getPlanetCoordinates()->position;

        $mission->mission_type = static::$typeId;
        $mission->time_departure = $time_start;

        // Holding time is the amount of time the fleet will wait at the target planet and/or how long expedition will last.
        // The $holdingHours is in hours, so we convert it to seconds.
        // Applies to expeditions and ACS Defend missions.
        // Note: time_holding stores the "game time" (e.g., 1 hour = 3600 seconds) not the actual real-world duration.
        // The fleet_speed_holding multiplier is applied when calculating actual mission timings (see startReturn).
        if (static::class === ExpeditionMission::class) {
            $mission->time_holding = $holdingHours * 3600;
            $targetType = PlanetType::DeepSpace;
            $mission->time_arrival = $time_end;
        } elseif (static::$holdingIncludedInArrival) {
            $holdingSeconds = $this->getHoldingSeconds($holdingHours, $time_end, $targetCoordinate, $planet);
            $mission->time_holding = $holdingSeconds;
            // For ACS Defend (and Anomaly Encounter), time_arrival includes the hold time.
            // This means the mission won't be processed until hold time expires.
            // Hold time is stored as raw game time (not affected by fleet speed).
            $mission->time_arrival = $time_end + $holdingSeconds;
        } else {
            $mission->time_arrival = $time_end;
        }

        $mission->type_to = $targetType->value;

        $mission->deuterium_consumption = $consumption_resources->deuterium->get();

        // Only set the target planet ID if the target is a planet or moon.
        if ($targetType === PlanetType::Planet) {
            $targetPlanet = $this->planetServiceFactory->makePlanetForCoordinate($targetCoordinate);
            if ($targetPlanet !== null) {
                $mission->planet_id_to = $targetPlanet->getPlanetId();
            }
        } elseif ($targetType === PlanetType::Moon) {
            $targetPlanet = $this->planetServiceFactory->makeMoonForCoordinate($targetCoordinate);
            if ($targetPlanet !== null) {
                $mission->planet_id_to = $targetPlanet->getPlanetId();
            }
        }

        $mission->galaxy_to = $targetCoordinate->galaxy;
        $mission->system_to = $targetCoordinate->system;
        $mission->position_to = $targetCoordinate->position;

        foreach ($units->units as $unit) {
            $mission->{$unit->unitObject->machine_name} = $unit->amount;
        }

        $mission->metal = $resources->metal->getRounded();
        $mission->crystal = $resources->crystal->getRounded();
        $mission->deuterium = $resources->deuterium->getRounded();
        $mission->retreat_after_defender_retreat = $retreatAfterDefenderRetreat;

        // Let the mission add its own fields (e.g. the anomaly an Anomaly Encounter flies to).
        $this->prepareMission($mission, $planet, $targetCoordinate);

        DB::transaction(function () use ($planet, $player, $mission, $deduct_resources, $units, $food): void {
            $this->lockForDispatch($mission);

            // Another fleet of the player can have taken the last slot since the checks above.
            $this->checkFreeSlots($player);

            // Deduct the food, then the mission resources from the planet (the food goes back when the rest fails).
            if ($food > 0) {
                $this->deductFood($planet, $food);
                $mission->food = $food;
            }
            try {
                $this->deductMissionResources($planet, $deduct_resources, $units);
            } catch (Exception $e) {
                if ($food > 0) {
                    // The transaction puts it back in the database, this in the loaded planet.
                    $planet->setLifeformPopulationAndFood($planet->getLifeformPopulation(), ($planet->getLifeformFood() ?? 0.0) + $food, false, false);
                }
                throw $e;
            }

            // Save the new fleet mission.
            $mission->save();
        });

        // Directives: a mission asks to send a fleet with resources to position 16.
        if ($targetCoordinate->position === 16 && $resources->sum() > 0) {
            resolve(DirectiveService::class)->recordEvent($player->getId(), 'fleet_to_16');
        }

        // Check if the created mission arrival time is in the past. This can happen if the planet hasn't been updated
        // for some time and missions have already played out in the meantime.
        // If the mission is in the past, process it immediately.
        if ($mission->time_arrival < Date::now()->timestamp) {
            $this->process($mission);
        }

        return $mission;
    }

    /**
     * Lock the player who sends a fleet, so that their fleets start one after another. Saving the fleet also locks the
     * rows it refers to (foreign keys), so these are locked first, in the order used everywhere: the anomaly, the
     * planets, the player.
     */
    private function lockForDispatch(FleetMission $mission): void
    {
        if ($mission->anomaly_id !== null) {
            DB::table('anomalies')->where('id', $mission->anomaly_id)->sharedLock()->first(['id']);
        }
        Planet::whereIn('id', array_filter([$mission->planet_id_from, $mission->planet_id_to]))->orderBy('id')->lockForUpdate()->get(['id']);
        User::whereKey($mission->user_id)->lockForUpdate()->first(['id']);
    }

    /**
     * Take food from the planet's stock for a fleet, atomically (concurrent dispatches cannot overdraw it).
     *
     * @throws Exception When the planet has not that much food.
     */
    private function deductFood(PlanetService $planet, float $food): void
    {
        $deducted = Planet::where('id', $planet->getPlanetId())->where('lifeform_food', '>=', $food)->decrement('lifeform_food', $food);
        if ($deducted === 0) {
            throw new Exception(__('Not enough resources or units on the planet to send the fleet.'));
        }
        $planet->setLifeformPopulationAndFood($planet->getLifeformPopulation(), max(0.0, ($planet->getLifeformFood() ?? 0.0) - $food), false, false);
    }

    /**
     * Unload the food a fleet carries into a planet's food stock.
     *
     * @param FleetMission $mission
     * @param PlanetService $planet
     * @return void
     */
    protected function unloadFood(FleetMission $mission, PlanetService $planet): void
    {
        if ((float)$mission->food <= 0) {
            return;
        }
        resolve(Lifeforms::class)->refundFood($planet, (float)$mission->food);
        $planet->save();
        $mission->food = 0;
    }

    /**
     * Process the mission.
     *
     * @param FleetMission $mission
     * @return void
     */
    public function process(FleetMission $mission): void
    {
        if (empty($mission->parent_id)) {
            // Target planet was relocated or is gone — the fleet returns, a Deployment too. Missiles are lost.
            // Only applies to mission types that normally target an existing planet/moon. Missions that legitimately
            // have a null planet_id_to (colonisation, recycle, expedition, ...) set $allowsEmptyTarget.
            // The same goes for a moon that was destroyed (e.g. abandoned with its planet) before the fleet arrived:
            // nothing happens there and every fleet returns untouched.
            $targetIsGone = $mission->isTargetGoneAt($mission->time_arrival);
            if ($targetIsGone || ($mission->planet_id_to === null && !$this->allowsEmptyTargetFor($mission))) {
                if ($targetIsGone && $mission->isInUnion()) {
                    resolve(FleetUnionService::class)->handleFleetRecall($mission);
                }
                $mission->processed = 1;
                $mission->save();
                if (!$this instanceof MissileMission) {
                    $this->startReturn($mission, $this->fleetMissionService->getResources($mission), $this->fleetMissionService->getFleetUnits($mission));
                }
                return;
            }

            // This is an arrival mission as it has no parent mission.
            // Process arrival.
            $this->processArrival($mission);
        } else {
            // This is a return mission as it has a parent mission.
            if ($mission->planet_id_to === null) {
                $this->sendToMainPlanet($mission);
            }
            $this->processReturn($mission);

            // The food it brings back goes into the planet's food stock.
            if ($mission->processed && (float)$mission->food > 0 && $mission->planet_id_to !== null) {
                $home = $this->planetServiceFactory->make($mission->planet_id_to, true);
                if ($home !== null) {
                    $this->unloadFood($mission, $home);
                    $mission->save();
                }
            }
        }
    }

    /**
     * Whether this fleet may arrive without a target planet or moon (see $allowsEmptyTarget). A mission can allow it
     * for some of its fleets only.
     *
     * @param FleetMission $mission
     * @return bool
     */
    protected function allowsEmptyTargetFor(FleetMission $mission): bool
    {
        return static::$allowsEmptyTarget;
    }

    /**
     * Helper method for child classes to check if target player is in vacation mode.
     * Should be called after verifying target planet exists.
     *
     * @param PlanetService|null $targetPlanet The target planet/moon.
     * @return MissionPossibleStatus|null Returns MissionPossibleStatus if vacation mode blocks mission, null otherwise.
     */
    protected function checkTargetVacationMode(PlanetService|null $targetPlanet): MissionPossibleStatus|null
    {
        // Destroyed planets are Deep space / not player-controlled; vacation of the former
        // owner must not block attack, espionage, or transport (classic OGame).
        if ($targetPlanet !== null && $targetPlanet->isDestroyed()) {
            return null;
        }

        if ($targetPlanet !== null && $targetPlanet->getPlayer()?->isInVacationMode()) {
            return new MissionPossibleStatus(false, __('This player is in vacation mode!'));
        }
        return null;
    }

    /**
     * Helper method to check if target belongs to a protected admin user.
     *
     * @param PlanetService|null $targetPlanet The target planet/moon.
     * @param string $errorMessage Custom error message if protected.
     * @return MissionPossibleStatus|null Returns MissionPossibleStatus if protected, null otherwise.
     */
    protected function checkAdminProtection(PlanetService|null $targetPlanet, string $errorMessage): MissionPossibleStatus|null
    {
        // An abandoned planet is no longer the admin's.
        if ($targetPlanet !== null && !$targetPlanet->isDestroyed() && $targetPlanet->getPlayer()?->isProtectedFromAttacks()) {
            return new MissionPossibleStatus(false, $errorMessage);
        }
        return null;
    }

    /**
     * Helper method to check if target planet belongs to the same player (own planet check).
     *
     * @param PlanetService $planet The origin planet.
     * @param PlanetService|null $targetPlanet The target planet/moon.
     * @return MissionPossibleStatus|null Returns MissionPossibleStatus if same player, null otherwise.
     */
    protected function checkOwnPlanet(PlanetService $planet, PlanetService|null $targetPlanet): MissionPossibleStatus|null
    {
        if ($targetPlanet !== null && $planet->getPlayer()?->equals($targetPlanet->getPlayer())) {
            return new MissionPossibleStatus(false);
        }
        return null;
    }

    /**
     * Helper method to check destroyed-planet / destroyed-moon targeting rules.
     *
     * Destroyed moons cannot be targeted at all. Destroyed planets are only allowed
     * when $allowDestroyedPlanet is true (attack / espionage / transport / missile).
     *
     * @param PlanetService|null $targetPlanet
     * @param PlanetType $targetType
     * @param bool $allowDestroyedPlanet
     * @return MissionPossibleStatus|null
     */
    protected function checkDestroyedTarget(PlanetService|null $targetPlanet, PlanetType $targetType, bool $allowDestroyedPlanet = false): MissionPossibleStatus|null
    {
        if ($targetPlanet === null || !$targetPlanet->isDestroyed()) {
            return null;
        }

        if ($targetType === PlanetType::Moon) {
            return new MissionPossibleStatus(false, __('Fleets cannot target a destroyed moon.'));
        }

        if (!$allowDestroyedPlanet) {
            return new MissionPossibleStatus(false);
        }

        return null;
    }

    /**
     * The planet a returning fleet came from is gone: it lands on its owner's main planet instead.
     */
    private function sendToMainPlanet(FleetMission $mission): void
    {
        $home = $this->playerServiceFactory->make($mission->user_id, true)->planets->first() ?? throw new RuntimeException('The owner of a returning fleet has no planet.');
        $coordinates = $home->getPlanetCoordinates();

        $mission->planet_id_to = $home->getPlanetId();
        $mission->type_to = $home->getPlanetType()->value;
        $mission->galaxy_to = $coordinates->galaxy;
        $mission->system_to = $coordinates->system;
        $mission->position_to = $coordinates->position;
    }

    /**
     * Start the return mission.
     *
     * @param FleetMission $parentMission The parent mission that the return mission is linked to.
     * @param Resources $resources The resources that are to be returned. Should include parent mission resources if they need to be preserved.
     * @param UnitCollection $units The units that are to be returned.
     * @param int $additionalReturnTripTime Time in seconds to add to the return trip duration (optional, used by expeditions). Can be positive or negative.
     * @param int|null $overrideReturnDuration If set, use this duration (in seconds) for the return trip instead of calculating from parent mission times.
     * @param float $plunderedFood Lifeform food to bring home on top of the food the fleet carried.
     * @return void
     */
    protected function startReturn(FleetMission $parentMission, Resources $resources, UnitCollection $units, int $additionalReturnTripTime = 0, array|null $wreckFieldData = null, int|null $overrideReturnDuration = null, float $plunderedFood = 0): void
    {
        if ($units->getAmount() === 0) {
            // No units to return, no need to create a return mission.
            // This can happen after a battle where all units were destroyed or after colonisation mission
            // which consumed the colony ship and had no other units.
            return;
        }

        // No need to check for resources and units, as the return mission takes the units from the original
        // mission and the resources are already delivered. Nothing is deducted from the planet.
        // Time this fleet mission will depart (arrival time of the parent mission + holding time if applicable)
        // For expeditions, the holding time must be included as the mission doesn't complete until after the hold.
        // For ACS Defend, time_arrival already includes the hold time.
        // IMPORTANT: Holding time is always real time (not affected by fleet speed)
        $actualHoldingTime = $parentMission->time_holding ?? 0;

        // For ACS Defend (type 5) and Anomaly Encounter (type 14), time_arrival already includes hold time
        // For other missions with hold time (like Expeditions), add actual holding time
        if (FleetMission::isHoldingIncludedInArrival($parentMission->mission_type)) {
            $time_start = $parentMission->time_arrival;
        } else {
            $time_start = $parentMission->time_arrival + $actualHoldingTime;
        }

        // Time fleet mission will arrive (departure time + one-way duration)
        // If an override duration is provided (e.g. recalculated natural speed after battle), use it.
        // For ACS Defend, one-way duration = physical arrival - departure
        // For other missions, one-way duration = arrival - departure
        if ($overrideReturnDuration !== null) {
            $oneWayDuration = $overrideReturnDuration;
        } elseif (FleetMission::isHoldingIncludedInArrival($parentMission->mission_type) && $parentMission->time_holding !== null) {
            $oneWayDuration = ($parentMission->time_arrival - $parentMission->time_holding) - $parentMission->time_departure;
        } else {
            $oneWayDuration = $parentMission->time_arrival - $parentMission->time_departure;
        }
        $time_end = $time_start + $oneWayDuration + $additionalReturnTripTime;

        // Create new return mission object
        $mission = new FleetMission();
        $mission->parent_id = $parentMission->id;
        $mission->user_id = $parentMission->user_id;

        // Set the type_from and type_to to the opposite of the parent mission.
        $mission->type_from = $parentMission->type_to;
        $mission->type_to = $parentMission->type_from;

        // Set planet_id_from if the return mission is coming from a planet or moon.
        // If planet_id_to is not set on the parent mission, it can mean that the target planet was colonized or the mission was canceled.
        // In this case, we attempt to load the planet from the target coordinates.
        if ($mission->type_from === PlanetType::Planet->value || $mission->type_from === PlanetType::Moon->value) {
            if ($parentMission->planet_id_to === null) {
                // Attempt to load it from the target coordinates.
                if ($parentMission->galaxy_to === null || $parentMission->system_to === null || $parentMission->position_to === null) {
                    throw new Exception('Return mission parent has no target coordinate.');
                }
                $targetPlanet = $this->planetServiceFactory->makeForCoordinate(new Coordinate($parentMission->galaxy_to, $parentMission->system_to, $parentMission->position_to));
                $mission->planet_id_from = $targetPlanet?->getPlanetId();
            } else {
                $mission->planet_id_from = $parentMission->planet_id_to;
            }
        }

        $mission->mission_type = $parentMission->mission_type;
        $mission->time_departure = $time_start;
        $mission->time_arrival = $time_end;
        $mission->planet_id_to = $parentMission->planet_id_from;

        // Coordinates
        $mission->galaxy_from = $parentMission->galaxy_to;
        $mission->system_from = $parentMission->system_to;
        $mission->position_from = $parentMission->position_to;

        $mission->galaxy_to = $parentMission->galaxy_from;
        $mission->system_to = $parentMission->system_from;
        $mission->position_to = $parentMission->position_from;

        // Fill in the units
        foreach ($units->units as $unit) {
            $mission->{$unit->unitObject->machine_name} = $unit->amount;
        }

        // Set return mission resources.
        // Each mission type should explicitly add parent mission resources to the $resources parameter
        // before calling this method if they want to preserve them.
        $mission->metal = (int)$resources->metal->get();
        $mission->crystal = (int)$resources->crystal->get();
        $mission->deuterium = (int)$resources->deuterium->get();
        // Lifeform food still aboard comes back (Transport and Deployment unload it first), after a battle as much of
        // it as of the other cargo.
        $carriedFood = in_array($parentMission->mission_type, [1, 2, 9], true) ? $this->getSurvivingFood($parentMission, $units) : (float)$parentMission->food;
        $mission->food = $carriedFood + $plunderedFood;

        // Set wreck field data if provided (for General class attacks)
        if ($wreckFieldData !== null) {
            $mission->wreck_field_data = $wreckFieldData;
        }

        // Save the new fleet return mission.
        $mission->save();

        // Check if the created mission arrival time is in the past.
        // If the mission is in the past, process it immediately.
        $currentTime = (int)Date::now()->timestamp;
        if ($mission->time_arrival < $currentTime) {
            $this->process($mission);
        }
    }

    /**
     * The food a fleet still carries with the ships it has left: food is lost at the rate the cargo capacity is, like
     * the other cargo (see BattleEngine::distributeResources()).
     *
     * @param FleetMission $mission The mission with the ships and the food it had before the battle.
     * @param UnitCollection $survivors
     * @return float
     */
    protected function getSurvivingFood(FleetMission $mission, UnitCollection $survivors): float
    {
        $food = (float)$mission->food;
        if ($food <= 0) {
            return 0.0;
        }
        $owner = $this->playerServiceFactory->make($mission->user_id);
        $capacity = $this->fleetMissionService->getFleetUnits($mission)->getTotalCargoCapacity($owner);

        return $capacity > 0 ? floor($food * $survivors->getTotalCargoCapacity($owner) / $capacity) : 0.0;
    }

    /**
     * Send a message to the player that a fleet has returned.
     *
     * @param FleetMission $mission
     * @param PlayerService $targetPlayer
     * @return void
     */
    protected function sendFleetReturnMessage(FleetMission $mission, PlayerService $targetPlayer): void
    {
        $return_resources = $this->fleetMissionService->getResources($mission);

        // Define from string based on whether the planet is available or not.
        $from = "[coordinates]{$mission->galaxy_from}:{$mission->system_from}:{$mission->position_from}[/coordinates]";
        switch ($mission->type_from) {
            case PlanetType::Planet->value:
            case PlanetType::Moon->value:
                if ($mission->planet_id_from !== null) {
                    $from = __('planet') . " [planet]{$mission->planet_id_from}[/planet]";
                }
                break;
            case PlanetType::DebrisField->value:
                $from = "[debrisfield]{$mission->galaxy_from}:{$mission->system_from}:{$mission->position_from}[/debrisfield]";
                break;
        }

        $to = __('planet') . " [planet]{$mission->planet_id_to}[/planet]";

        if ($return_resources->any()) {
            $params = [
                'from' => $from,
                'to' => $to,
                'metal' => (string)$mission->metal,
                'crystal' => (string)$mission->crystal,
                'deuterium' => (string)$mission->deuterium,
            ];

            $this->messageService->sendSystemMessageToPlayer($targetPlayer, ReturnOfFleetWithResources::class, $params);
        } else {
            $params = [
                'from' => $from,
                'to' => $to,
            ];

            $this->messageService->sendSystemMessageToPlayer($targetPlayer, ReturnOfFleet::class, $params);
        }
    }

    /**
     * Collect all defending fleets at a planet (planet owner + ACS defend fleets).
     *
     * @param PlanetService $planet The planet being defended.
     * @param int $battleTime When the attack arrived. It can be settled much later, on the next page load.
     * @return array<DefenderFleet> Array of all defending fleets.
     */
    protected function collectDefendingFleets(PlanetService $planet, int $battleTime): array
    {
        $defenders = [];

        // Always add the planet owner's forces first
        $defenders[] = DefenderFleet::fromPlanet($planet);

        // Find all ACS Defend fleets that were holding at this planet when the attack arrived
        // For ACS Defend, time_arrival includes hold time, so we need to check:
        // - physical_arrival (time_arrival - time_holding) <= battle time (fleet had arrived)
        // - time_arrival > battle time (still holding, hold hadn't expired)
        // A fleet whose hold ended or that was recalled since then settled the attack before it left
        // (see FleetMissionService::settleBattlesOfHoldingFleet()), so only missions that are not processed can fight.
        $defendMissions = FleetMission::query()
            ->where('mission_type', 5)  // ACS Defend
            ->where('planet_id_to', $planet->getPlanetId())
            ->where('processed', 0)  // Still active
            ->whereRaw('time_arrival - COALESCE(time_holding, 0) <= ?', [$battleTime])  // Had physically arrived
            ->where('time_arrival', '>', $battleTime)  // Still holding (hold hadn't expired)
            ->lockForUpdate()  // A fleet recalled in the meantime does not fight
            ->get();

        // Add each defending fleet
        foreach ($defendMissions as $mission) {
            $defenders[] = DefenderFleet::fromFleetMission(
                $mission,
                $this->fleetMissionService,
                $this->playerServiceFactory
            );
        }

        return $defenders;
    }

    /**
     * Collect all attacking fleets from a union (if the mission belongs to one).
     *
     * @param FleetMission $mission The fleet mission to check for union participation.
     * @return array<AttackerFleet> Array of attacking fleets. Single fleet if no union.
     */
    protected function collectAttackingFleets(FleetMission $mission): array
    {
        $attackers = [];

        // Check if this mission is part of a union
        if (!$mission->isInUnion()) {
            // Single attacker - create AttackerFleet from this mission only
            $attackers[] = AttackerFleet::fromFleetMission(
                $mission,
                $this->fleetMissionService,
                $this->playerServiceFactory,
                true // isInitiator
            );
            return $attackers;
        }

        // Collect all fleets from the union
        /** @var FleetUnion $union */
        $union = $mission->union;
        if (!$union) {
            // Union was deleted or doesn't exist
            $attackers[] = AttackerFleet::fromFleetMission(
                $mission,
                $this->fleetMissionService,
                $this->playerServiceFactory,
                true // isInitiator
            );
            return $attackers;
        }

        $fleetMissions = $union->activeFleetMissions()
            ->where('processed', 0)
            ->where('canceled', 0)
            ->orderBy('union_slot')
            ->lockForUpdate()  // A fleet recalled in the meantime does not fight
            ->get();

        foreach ($fleetMissions as $fleetMission) {
            $isInitiator = ($fleetMission->union_slot === 1);
            $attackers[] = AttackerFleet::fromFleetMission(
                $fleetMission,
                $this->fleetMissionService,
                $this->playerServiceFactory,
                $isInitiator
            );
        }

        return $attackers;
    }

    /**
     * Holding time in seconds of a mission whose holding time is part of time_arrival. By default the
     * chosen hours; a mission may shorten it (an Anomaly Encounter holds until the last wave at most).
     *
     * @param int $holdingHours The chosen holding time in hours.
     * @param int $physicalArrival The moment the fleet arrives at the target.
     * @param Coordinate $targetCoordinate
     * @param PlanetService $planet The planet the fleet is sent from.
     * @return int
     */
    protected function getHoldingSeconds(int $holdingHours, int $physicalArrival, Coordinate $targetCoordinate, PlanetService $planet): int
    {
        return $holdingHours * 3600;
    }

    /**
     * Set mission specific fields on a new mission before it is saved.
     *
     * @param FleetMission $mission
     * @param PlanetService $planet The planet the fleet is sent from.
     * @param Coordinate $targetCoordinate
     * @return void
     */
    protected function prepareMission(FleetMission $mission, PlanetService $planet, Coordinate $targetCoordinate): void
    {
    }

    /**
     * Process the mission arrival (first stage, required).
     *
     * @param FleetMission $mission
     * @return void
     */
    abstract protected function processArrival(FleetMission $mission): void;

    /**
     * Process the mission return (second stage, optional).
     *
     * @param FleetMission $mission
     * @return void
     */
    abstract protected function processReturn(FleetMission $mission): void;

    /**
     * Apply a battle's outcome to an ACS defend (holding) fleet that fought at the target: a destroyed fleet's
     * mission ends (its owner is told contact was lost); a surviving fleet keeps holding with its surviving ships
     * and a proportional share of its cargo, and returns once when its hold ends (AcsDefendMission).
     *
     * No return mission is started here: it would show a second fleet at once, and the holding mission would still
     * return its original ships when the hold ends or on a recall, doubling them.
     *
     * @param DefenderFleetResult $fleetResult
     * @param PlanetService $target
     * @return void
     */
    protected function applyHoldingFleetBattleResult(DefenderFleetResult $fleetResult, PlanetService $target): void
    {
        $defendMission = FleetMission::where('id', $fleetResult->fleetMissionId)->lockForUpdate()->first();
        if ($defendMission === null) {
            return;
        }

        $fleetOwner = $this->playerServiceFactory->make($fleetResult->ownerId);
        if ($fleetResult->completelyDestroyed) {
            $defendMission->processed = 1;
            $defendMission->save();

            $coordinates = '[coordinates]' . $target->getPlanetCoordinates()->asString() . '[/coordinates]';
            $this->messageService->sendSystemMessageToPlayer($fleetOwner, FleetLostContact::class, [
                'coordinates' => $coordinates,
            ]);

            return;
        }

        $originalUnits = $this->fleetMissionService->getFleetUnits($defendMission);
        $originalCargoCapacity = $originalUnits->getTotalCargoCapacity($fleetOwner);
        $remainingCargoCapacity = $fleetResult->unitsResult->getTotalCargoCapacity($fleetOwner);
        $survivalRate = $originalCargoCapacity > 0 ? $remainingCargoCapacity / $originalCargoCapacity : 0;

        // Zero every ship column first (ship types fully destroyed in the battle), then set the survivors.
        foreach ($originalUnits->units as $unit) {
            $defendMission->{$unit->unitObject->machine_name} = 0;
        }
        foreach ($fleetResult->unitsResult->units as $unit) {
            $defendMission->{$unit->unitObject->machine_name} = $unit->amount;
        }

        $defendMission->metal = max(0, (int)($defendMission->metal * $survivalRate));
        $defendMission->crystal = max(0, (int)($defendMission->crystal * $survivalRate));
        $defendMission->deuterium = max(0, (int)($defendMission->deuterium * $survivalRate));
        if ((float)$defendMission->food > 0) {
            $defendMission->food = floor((float)$defendMission->food * $remainingCargoCapacity / max(1, $originalCargoCapacity));
        }
        $defendMission->save();
    }
}
