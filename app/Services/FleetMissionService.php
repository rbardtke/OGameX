<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Contracts\Lifeforms;
use OGame\Enums\FleetSpeedType;
use OGame\Factories\GameMissionFactory;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameMessages\AcsDefendArrivalHost;
use OGame\GameMessages\AcsDefendArrivalSender;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameMissions\ExpeditionMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use RuntimeException;

/**
 * Class FleetMissionService.
 *
 * FleetMissionService object.
 *
 * @package OGame\Services
 */
class FleetMissionService
{
    /**
     * The queue model where this class should get its data from.
     *
     * @var FleetMission
     */
    private FleetMission $model;

    /**
     * FleetMissionService constructor.
     */
    public function __construct(private PlayerService $player, private MessageService $messageService, private GameMissionFactory $gameMissionFactory, private SettingsService $settingsService, private CoordinateDistanceCalculator $coordinateDistanceCalculator)
    {
        $this->model = new FleetMission();
    }

    /**
     * Calculate the duration of a fleet mission based on the current planet, target coordinates and fleet.
     *
     * @param PlanetService $fromPlanet
     * @param Coordinate $to
     * @param UnitCollection $units
     * @param GameMission|null $mission
     * @param float $speed_percent
     * @return int
     */
    public function calculateFleetMissionDuration(PlanetService $fromPlanet, Coordinate $to, UnitCollection $units, GameMission|null $mission = null, float $speed_percent = 10): int
    {
        // Get slowest unit speed.
        $player = $fromPlanet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        // Expeditions fly faster with Telekinetic Drive (lifeform research) and the Researchers alliance class,
        // there and back; Warriors fly faster to other alliance members. Consumption is calculated without these
        // (no mission is passed), as the fleet page does.
        $mission_bonus = 0.0;
        if ($mission instanceof ExpeditionMission) {
            $mission_bonus = resolve(Lifeforms::class)->getExpeditionSpeedBonus($player)
                + resolve(AllianceClassService::class)->getExpeditionSpeedBonus($player->getUser());
        } elseif ($mission !== null) {
            $mission_bonus = resolve(AllianceClassService::class)->getMemberFlightSpeedBonus($player->getUser(), $this->getCoordinateOwnerId($to));
        }
        $slowest_speed = $units->getSlowestUnitSpeed($player, $mission_bonus);
        $distance = $this->calculateFleetMissionDistance($fromPlanet, $to);

        // Determine which fleet speed to use based on mission type.
        // If no mission is provided, use the old fleet_speed for backward compatibility (e.g., for consumption calculations).
        if ($mission === null) {
            $fleetSpeed = $this->settingsService->fleetSpeed();
        } else {
            $fleetSpeed = match ($mission->getFleetSpeedType()) {
                FleetSpeedType::war => $this->settingsService->fleetSpeedWar(),
                FleetSpeedType::holding => $this->settingsService->fleetSpeedHolding(),
                FleetSpeedType::peaceful => $this->settingsService->fleetSpeedPeaceful(),
            };
        }
        return (int) max(
            round(
                (35000 / $speed_percent * sqrt($distance * 10 / $slowest_speed) + 10) / $fleetSpeed
            ),
            1
        );
    }

    /**
     * Owner of the planet (or moon) at a coordinate, or null when the position is empty.
     *
     * @param Coordinate $coordinate
     * @return int|null
     */
    public function getCoordinateOwnerId(Coordinate $coordinate): int|null
    {
        $owner = Planet::where('galaxy', $coordinate->galaxy)
            ->where('system', $coordinate->system)
            ->where('planet', $coordinate->position)
            ->whereNotNull('user_id')
            ->value('user_id');

        return $owner === null ? null : (int)$owner;
    }

    /**
     * Calculates the fleet mission distance between two coordinates in a galaxy map.
     *
     * The method determines the distance based on the differences in galaxy, system,
     * and planet positions, while accounting for features like donut-shaped galaxy
     * and system mechanics, empty systems, and inactive systems.
     *
     * Distance Calculation Rules:
     * 1. If the galaxies differ:
     *    Distance = 20,000 * |galaxy1 - galaxy2|
     *    If "donut galaxy" is enabled, the shortest path between galaxies is used.
     *
     * 2. If the systems differ (within the same galaxy):
     *    Distance = 2,700 + (19 * 5 * max(|system1 - system2| - emptySystems - inactiveSystems, 1))
     *    If "donut system" is enabled, the shortest path between systems is used.
     *
     * 3. If only the planets differ (within the same system):
     *    Distance = 1,000 + (5 * |planet1 - planet2|)
     *
     * 4. If the coordinates are identical (same galaxy, system, and planet):
     *    Distance = 5 (minimum distance for same location).
     *
     * Parameters:
     * - $fromPlanet: The starting planet's coordinates (PlanetService object).
     * - $to: The target coordinates (Coordinate object).
     * - $maxGalaxy: Maximum number of galaxies in the map.
     * - $maxSystem: Maximum number of systems in each galaxy.
     * - $emptySystems: Number of empty systems between start and target.
     * - $inactiveSystems: Number of inactive systems between start and target.
     *
     * Returns:
     * - int: The calculated fleet mission distance.
     */
    public function calculateFleetMissionDistance(PlanetService $fromPlanet, Coordinate $to): int
    {
        $fromCoordinate = $fromPlanet->getPlanetCoordinates();

        $diffGalaxy = abs($fromCoordinate->galaxy - $to->galaxy);
        $diffSystem = abs($fromCoordinate->system - $to->system);
        $diffPlanet = abs($fromCoordinate->position - $to->position);

        // If the galaxies are different
        if ($diffGalaxy != 0) {
            $diff2 = abs($diffGalaxy -  $this->settingsService->numberOfGalaxies());

            if ($this->settingsService->galaxyWrapAround() && $diff2 < $diffGalaxy) {
                return $diff2 * 20000;
            } else {
                return $diffGalaxy * 20000;
            }
        }

        // If the system are different
        if ($diffSystem != 0) {
            $diff2 = abs($diffSystem - $this->settingsService->numberOfSystems());
            $deltaSystem = 0;

            if ($this->settingsService->systemWrapAround() && $diff2 < $diffSystem) {
                $deltaSystem = $diff2;
            } else {
                $deltaSystem = $diffSystem;
            }

            // Calculate empty and inactive systems to subtract from distance
            $emptySystems = $this->coordinateDistanceCalculator->getNumEmptySystems($fromCoordinate, $to);
            $inactiveSystems = $this->coordinateDistanceCalculator->getNumInactiveSystems($fromCoordinate, $to);

            $deltaSystem = max($deltaSystem - $emptySystems - $inactiveSystems, 1);
            return $deltaSystem * 5 * 19 + 2700;
        }

        // If the planet are different
        if ($diffPlanet != 0) {
            return $diffPlanet * 5 + 1000;
        }

        // If the coordinates are the same
        return 5;
    }

    /**
     * Calculate the consumption of a fleet mission based on the current planet, target coordinates and fleet.
     *
     * @param PlanetService $fromPlanet The planet where the fleet is sent from.
     * @param UnitCollection $ships The units that are sent on the mission.
     * @param Coordinate $targetCoordinate The target coordinate of the mission.
     * @param int $holdingHours The holding time of the fleet. The number represents the amount of hours the fleet will wait at the target planet and/or how long expedition will last.
     * @param float $speedPercent The speed percent of the fleet.
     * @return float|mixed The consumption of the fleet mission.
     */
    public function calculateConsumption(PlanetService $fromPlanet, UnitCollection $ships, Coordinate $targetCoordinate, int $holdingHours, float $speedPercent)
    {
        $player = $fromPlanet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        $consumption = 0;
        $holdingCosts = 0;

        $distance = $this->calculateFleetMissionDistance($fromPlanet, $targetCoordinate);
        $duration = $this->calculateFleetMissionDuration($fromPlanet, $targetCoordinate, $ships, null, $speedPercent);
        $speedValue = max(0.5, $duration * $this->settingsService->fleetSpeed() - 10);
        foreach ($ships->units as $shipEntry) {
            // Get the ship object and amount
            $ship = $shipEntry->unitObject; // Ship object
            $shipAmount = $shipEntry->amount; // Amount of ships

            // Calculate the speed of the ship
            $ship_speed = $ship->properties->speed->calculate($player)->totalValue;

            if (!empty($shipAmount)) {
                // Fuel usage per unit of the active drive.
                $shipFuel = $ship->properties->fuel->calculate($player)->totalValue;
                $shipSpeedValue = 35000 / $speedValue * sqrt($distance * 10 / $ship_speed);
                $holdingCosts += $shipFuel * $shipAmount * $holdingHours;

                // Rounded per ship type, then summed (live OGame, confidence: sim).
                $consumption += (int)round(
                    max($shipFuel * $shipAmount, 1) * $distance / 35000 *
                    (pow(($shipSpeedValue / 10 + 1), 2))
                );
            }
        }

        // Holding costs
        if ($holdingHours > 0) {
            $consumption += (int)max(floor($holdingCosts / 10), 1);
        }

        // A flight with ships always costs at least 1 deuterium (live OGame shows 1 for a probe hop
        // within a system; confidence: unverified rounding, same minimum OGameX applied before).
        if ($ships->getAmount() > 0 && $consumption < 1) {
            $consumption = 1;
        }

        return $consumption;
    }

    /**
     * Convert a mission type to a human readable label.
     *
     * @param int $missionType
     * @return string
     */
    public function missionTypeToLabel(int $missionType): string
    {
        // ACS Attack (type 2) uses the same class as Attack (type 1) and displays as "Attack"
        if ($missionType === 2) {
            return 'Attack';
        }

        return GameMissionFactory::getMissionById($missionType, [])->getName();
    }

    /**
     * Returns whether a mission type has a return mission by default.
     *
     * @param int $missionType
     * @return bool
     */
    public function missionHasReturnMission(int $missionType): bool
    {
        return GameMissionFactory::getMissionById($missionType, [])->hasReturnMission();
    }

    /**
     * Get all missions that the current player has sent themselves (excluding incoming missions by other players).
     *
     * @return Collection<int, FleetMission>
     */
    public function getActiveFleetMissionsSentByCurrentPlayer(): Collection
    {
        // Note: this only includes missions that the current player has sent themselves
        // so it does not include any incoming missions by other players (e.g. hostile attacks, espionage, transports etc.)
        // Canceled missions are automatically excluded because they have processed = 1
        $query = $this->model->where('user_id', $this->player->getId())
            ->where('processed', 0);
        return $query->orderBy('time_arrival')->get();
    }

    /**
     * Get all active fleet missions for the current user.
     * This includes both hostile/friendly incoming missions and all player outgoing missions.
     *
     * @return Collection<int, FleetMission>
     */
    public function getActiveFleetMissionsForCurrentPlayer(): Collection
    {
        $query = $this->model;

        // Query returns:
        // 1. All missions sent by current user.
        // - AND -
        // 2. All missions against any of current users planets (by other players).
        $planetIds = [];
        foreach ($this->player->planets->all() as $planet) {
            $planetIds[] = $planet->getPlanetId();
        }

        $missions = $query->where(function ($query) use ($planetIds) {
            $query->where('user_id', $this->player->getId())
                ->orWhereIn('planet_id_to', $planetIds);
        })
            ->where('canceled', 0) // Exclude canceled missions
            ->where('processed', 0)
            ->get();

        // Order the list taking into account the time_holding. This ensures that the order of missions is correct
        // for the event list that assumes the first mission is the next mission to arrive.
        $missions = $missions->sortBy(function ($mission) {
            // If the mission has not arrived yet, return the time_arrival.
            if ($mission->time_arrival >= Date::now()->timestamp) {
                return $mission->time_arrival;
            }

            // If the mission has arrived AND has a waiting time, return the time_arrival + holding time.
            // IMPORTANT: Holding time is always real time (not affected by fleet speed)
            $actualHoldingTime = $mission->time_holding ?? 0;

            return $mission->time_arrival + $actualHoldingTime;
        });

        return $missions;
    }

    /**
     * Returns whether the current user is under attack.
     *
     * @return bool
     */
    public function currentPlayerUnderAttack(): bool
    {
        $planetIds = [];
        foreach ($this->player->planets->all() as $planet) {
            $planetIds[] = $planet->getPlanetId();
        }

        // Mission types that are considered hostile:
        // 1: Attack
        // 2: ACS Attack
        // 6: Espionage
        // 9: Moon Destruction
        return $this->model->whereIn('planet_id_to', $planetIds)
            ->where('user_id', '!=', $this->player->getId())
            ->whereIn('mission_type', [1, 2, 6, 9])
            ->where('processed', 0)
            ->exists();
    }

    /**
     * Get the total unit count of a fleet mission.
     *
     * @param FleetMission $mission
     * @return int
     */
    public function getFleetUnitCount(FleetMission $mission): int
    {
        // Loop through all known unit types and sum them up.
        $unit_count = 0;

        foreach (ObjectService::getShipObjects() as $ship) {
            $unit_count += $mission->{$ship->machine_name};
        }

        // Add missiles (they're not in ship objects but can be on missions)
        if (isset($mission->interplanetary_missile)) {
            $unit_count += $mission->interplanetary_missile;
        }

        return $unit_count;
    }

    /**
     * Returns the units of a fleet mission.
     *
     * @param FleetMission $mission
     * @return UnitCollection
     */
    public function getFleetUnits(FleetMission $mission): UnitCollection
    {
        $units = new UnitCollection();

        foreach (ObjectService::getShipObjects() as $ship) {
            $amount = $mission->{$ship->machine_name};
            if ($amount > 0) {
                $units->addUnit($ship, $mission->{$ship->machine_name});
            }
        }

        // Add missiles if present
        if (isset($mission->interplanetary_missile) && $mission->interplanetary_missile > 0) {
            try {
                $missile = ObjectService::getUnitObjectByMachineName('interplanetary_missile');
                $units->addUnit($missile, $mission->interplanetary_missile);
            } catch (Exception $e) {
                // If missile object not found, skip adding it
            }
        }

        return $units;
    }

    /**
     * Returns the resources a fleet mission carries. Fuel is not part of it: once a fleet is launched its fuel is
     * gone (live); only a deployment credits half of it on arrival (DeploymentMission).
     *
     * @param FleetMission $mission
     * @return Resources
     */
    public function getResources(FleetMission $mission): Resources
    {
        return new Resources(
            $mission->metal,
            $mission->crystal,
            $mission->deuterium,
            0
        );
    }

    /**
     * Get missions that are either from or to the given planets that have reached the arrival + waiting time
     * but are not processed yet.
     *
     * @param int[] $planetIds
     * @return Collection<int, FleetMission>
     */
    public function getArrivedMissionsByPlanetIds(array $planetIds): Collection
    {
        $currentTime = Date::now()->timestamp;

        // Get unprocessed missions that have arrived.
        // For ACS Defend (type 5), time_arrival = physical_arrival + time_holding, so we also
        // include missions where the physical arrival time has passed (to send arrival messages on time).
        $missions = $this->model
            ->where(function ($query) use ($planetIds) {
                $query->whereIn('planet_id_from', $planetIds)
                    ->orWhereIn('planet_id_to', $planetIds);
            })
            ->where('processed', 0)
            ->where(function ($query) use ($currentTime) {
                $query->where('time_arrival', '<=', $currentTime)
                    // ACS Defend: also include missions that have physically arrived but are still holding
                    ->orWhere(function ($query) use ($currentTime) {
                        $query->where('mission_type', 5)
                            ->whereNull('parent_id')
                            ->whereNotNull('time_holding')
                            ->whereRaw('(time_arrival - time_holding) <= ?', [$currentTime]);
                    });
            })
            ->get();

        // Filter based on mission type and hold time, in the order things happened.
        return $missions->filter(function ($mission) use ($currentTime) {
            // ACS Defend and Anomaly Encounter outbound: time_arrival includes hold time, process immediately when arrived
            $isHoldingIncludedOutbound = (FleetMission::isHoldingIncludedInArrival($mission->mission_type) && $mission->parent_id === null);
            if ($isHoldingIncludedOutbound) {
                return true;
            }

            // Holding time is always real time (not affected by fleet speed modifier)
            if ($mission->time_holding !== null) {
                return ($mission->time_arrival + $mission->time_holding) <= $currentTime;
            }

            return true;
        })->sortBy(static fn (FleetMission $mission): array => [
            $mission->time_arrival + (FleetMission::isHoldingIncludedInArrival($mission->mission_type) ? 0 : (int)$mission->time_holding),
            $mission->id,
        ])->values();
    }

    /**
     * Get missions that are either from or to the given planets that are currently
     * underway and have not been processed yet.
     *
     * @param int[] $planetIds
     * @return Collection<int, FleetMission>
     */
    public function getActiveMissionsByPlanetIds(array $planetIds): Collection
    {
        return $this->model
            ->where(function ($query) use ($planetIds) {
                $query->whereIn('planet_id_from', $planetIds)
                    ->orWhereIn('planet_id_to', $planetIds);
            })
            ->where('processed', 0)
            ->get();
    }

    /**
     * Get a fleet mission by its ID.
     *
     * @param int $id
     * @param bool $only_active
     * @return FleetMission|null
     */
    public function getFleetMissionById(int $id, bool $only_active = true): FleetMission|null
    {
        if ($only_active) {
            return $this->model
                ->where('id', $id)
                ->where('processed', 0)
                ->first();
        } else {
            return $this->model
                ->where('id', $id)
                ->first();
        }
    }

    /**
     * Get a fleet mission by its parent ID. E.g. this can be used to find the return trip mission launched for a given parent mission ID.
     *
     * @param int $parent_id
     * @param bool $only_active
     * @return FleetMission
     */
    public function getFleetMissionByParentId(int $parent_id, bool $only_active = true): FleetMission
    {
        if ($only_active) {
            $mission = $this->model
                ->where('parent_id', $parent_id)
                ->where('processed', 0)
                ->first();
        } else {
            $mission = $this->model
                ->where('parent_id', $parent_id)
                ->first();
        }

        if ($mission === null) {
            throw new Exception('Fleet mission not found.');
        }

        return $mission;
    }

    /**
     * Creates a new fleet mission for the current planet.
     *
     * @param PlanetService $planet The planet where the fleet is sent from.
     * @param Coordinate $targetCoordinate The target coordinate.
     * @param PlanetType $targetType The type of the target.
     * @param int $missionType The type of the mission.
     * @param UnitCollection $units The units that are sent.
     * @param Resources $resources The resources that are sent.
     * @param float $speedPercent The speed percent of the fleet.
     * @param int $holdingHours The holding time of the fleet.
     * @param int $parent_id Optionally the parent mission ID if this is a follow-up mission.
     * @param float $food Lifeform food loaded (0 without lifeforms).
     * @return FleetMission
     * @throws Exception
     */
    public function createNewFromPlanet(PlanetService $planet, Coordinate $targetCoordinate, PlanetType $targetType, int $missionType, UnitCollection $units, Resources $resources, float $speedPercent, int $holdingHours = 0, int $parent_id = 0, bool $retreatAfterDefenderRetreat = false, float $food = 0): FleetMission
    {
        if (!GameMissionFactory::isRegistered($missionType)) {
            throw new RuntimeException('Mission not found: ' . $missionType);
        }

        $missionObject = $this->gameMissionFactory->getMissionById($missionType, [
            'fleetMissionService' => $this,
            'messageService' => $this->messageService,
        ]);
        return $missionObject->start($planet, $targetCoordinate, $targetType, $units, $resources, $speedPercent, $holdingHours, $parent_id, $retreatAfterDefenderRetreat, $food);
    }

    /**
     * Process a fleet mission.
     *
     * @param FleetMission $mission
     * @return void
     */
    public function updateMission(FleetMission $mission): void
    {
        // All or nothing, and the locks last until everything is saved.
        DB::transaction(fn () => $this->processMission($mission));
    }

    /**
     * Process a mission inside the transaction of updateMission().
     */
    private function processMission(FleetMission $mission): void
    {
        // The attacks come before the lock on this fleet: they lock it themselves, and can change or destroy it.
        if ($mission->mission_type === 5 && $mission->parent_id === null && $mission->time_arrival <= Date::now()->timestamp) {
            $this->settleBattlesOfHoldingFleet($mission);
        }

        // Load the mission object again from database to ensure we have the latest data. The locking read also sees
        // what another request committed after this transaction began.
        $mission = $this->model->where('id', $mission->id)->lockForUpdate()->first();
        if ($mission === null) {
            return;
        }

        // Sanity check: only process missions that have arrived AND potential waiting time has passed.
        // Different mission types handle hold time differently:
        // - ACS Defend outbound (type 5, no parent): Send arrival messages at physical arrival, create return mission after hold
        // - ACS Defend return (type 5, with parent): Normal processing, no hold time
        // - Expedition (type 15): Process after hold time (exploration period)
        // - Other missions: No hold time
        // IMPORTANT: Holding time is always real time for ALL missions (not affected by fleet speed)
        $holdTime = 0;
        $isAcsDefendOutbound = ($mission->mission_type === 5 && $mission->parent_id === null);
        // ACS Defend and Anomaly Encounter outbound: time_arrival already includes the hold time.
        $isHoldingIncludedOutbound = (FleetMission::isHoldingIncludedInArrival($mission->mission_type) && $mission->parent_id === null);

        if ($mission->time_holding !== null && !$isHoldingIncludedOutbound) {
            $holdTime = $mission->time_holding;
        }

        // Special handling for ACS Defend outbound: send arrival messages at physical arrival time
        // This must happen BEFORE the time check so messages are sent even if time has passed
        // For ACS Defend, time_arrival = physical_arrival + time_holding (game time)
        // So physical_arrival = time_arrival - time_holding
        if ($isAcsDefendOutbound && $mission->time_holding !== null && $mission->processed_hold == 0) {
            $physicalArrivalTime = $mission->time_arrival - $mission->time_holding;

            if ($physicalArrivalTime <= Date::now()->timestamp && ($mission->planet_id_to === null || $mission->isTargetGoneAt($physicalArrivalTime))) {
                // There is no planet or moon to hold at any more: the fleet turns around on arrival (see GameMission::process()).
                $mission->time_arrival = $physicalArrivalTime;
                $mission->time_holding = 0;
                $mission->save();
            } elseif ($physicalArrivalTime <= Date::now()->timestamp) {
                // We've reached physical arrival and haven't sent hold-processed messages yet.
                // Mark as processed_hold to avoid sending messages multiple times
                $mission->processed_hold = 1;
                $mission->save();

                // Send arrival messages to sender and host
                $this->sendAcsDefendArrivalMessages($mission);
            }
        }

        $arrivalTimeWithWaitingTime = $mission->time_arrival + $holdTime;
        if ($arrivalTimeWithWaitingTime > Date::now()->timestamp) {
            return;
        }

        // Sanity check: only process missions that have not been processed yet.
        if ($mission->processed) {
            return;
        }

        $missionObject = $this->gameMissionFactory->getMissionById($mission->mission_type, [
            'fleetMissionService' => $this,
            'messageService' => $this->messageService,
        ]);
        $missionObject->process($mission);
    }

    /**
     * Settle the attacks that arrived at the target of an ACS Defend fleet while it held there, in the order they
     * arrived. The owner of the fleet is no part of these missions, so nobody may have settled them yet when the fleet
     * is about to leave (hold ended or recalled); after that it could not fight in them any more.
     *
     * @param FleetMission $mission The ACS Defend mission, not locked yet.
     * @return void
     */
    public function settleBattlesOfHoldingFleet(FleetMission $mission): void
    {
        if ($mission->parent_id !== null || $mission->planet_id_to === null || $mission->processed) {
            return;
        }

        DB::transaction(function () use ($mission): void {
            // The missions that fight the fleets at their target, see GameMission::collectDefendingFleets().
            $attacks = $this->model
                ->whereIn('mission_type', [1, 2, 6, 9])
                ->where('planet_id_to', $mission->planet_id_to)
                ->whereNull('parent_id')
                ->where('processed', 0)
                ->where('time_arrival', '>=', $mission->time_arrival - (int)$mission->time_holding)
                ->where('time_arrival', '<', $mission->time_arrival)
                ->where('time_arrival', '<=', Date::now()->timestamp)
                ->orderBy('time_arrival')
                ->orderBy('id')
                ->get();
            if ($attacks->isEmpty()) {
                return;
            }

            // The planet before its missions, like the owner of the planet does.
            Planet::where('id', $mission->planet_id_to)->lockForUpdate()->first(['id']);
            foreach ($attacks as $attack) {
                $this->updateMission($attack);
            }
        });
    }

    /**
     * Send arrival messages for ACS Defend missions.
     * Called when the fleet physically arrives at the destination (start of hold time).
     *
     * @param FleetMission $mission
     * @return void
     */
    private function sendAcsDefendArrivalMessages(FleetMission $mission): void
    {
        $planetServiceFactory = app(PlanetServiceFactory::class);

        if ($mission->planet_id_from === null || $mission->planet_id_to === null) {
            throw new Exception('Fleet mission is missing origin or target planet.');
        }

        $origin_planet = $planetServiceFactory->make($mission->planet_id_from, true);
        $target_planet = $planetServiceFactory->make($mission->planet_id_to, true);

        if ($origin_planet === null || $target_planet === null) {
            throw new Exception('Origin or target planet not found.');
        }

        $origin_player = $origin_planet->getPlayer();
        $target_player = $target_planet->getPlayer();

        if ($origin_player === null || $target_player === null) {
            throw new Exception('Origin or target planet has no owner.');
        }

        // Send message to sender (Fleet Command)
        $this->messageService->sendSystemMessageToPlayer($origin_player, AcsDefendArrivalSender::class, [
            'to' => '[planet]' . $mission->planet_id_to . '[/planet]',
        ]);

        // Send message to host/target (Space Monitoring)
        $this->messageService->sendSystemMessageToPlayer($target_player, AcsDefendArrivalHost::class, [
            'to' => '[planet]' . $mission->planet_id_to . '[/planet]',
        ]);
    }

    /**
     * Cancel a fleet mission.
     *
     * @param FleetMission $mission
     * @return void
     */
    public function cancelMission(FleetMission $mission): void
    {
        // Planet relocation ship transfers (deployment to self) cannot be recalled.
        if ($mission->mission_type === 4 && $mission->planet_id_from === $mission->planet_id_to) {
            return;
        }

        // Missions that cannot be recalled (e.g. lifeform discovery, the Orion reward delivery), and fleets whose mission type is no longer
        // registered (e.g. its module was disabled), stay underway.
        $missionClass = GameMissionFactory::getMissionClass($mission->mission_type);
        if ($missionClass === null || !$missionClass::isRecallable()) {
            return;
        }

        $missionObject = $this->gameMissionFactory->getMissionById($mission->mission_type, [
            'fleetMissionService' => $this,
            'messageService' => $this->messageService,
        ]);
        $missionObject->beforeCancel($mission);

        DB::transaction(function () use ($mission, $missionObject) {
            // Lock like the arrival processing does, the own planet first, and decide on the mission as it is now:
            // it may have been recalled or processed since it was loaded.
            foreach (array_filter([$mission->planet_id_from, $mission->planet_id_to]) as $planetId) {
                Planet::where('id', $planetId)->lockForUpdate()->first(['id']);
            }
            // The union before its fleets, like a fleet that joins it does.
            if ($mission->union_id !== null) {
                FleetUnion::whereKey($mission->union_id)->lockForUpdate()->first(['id']);
            }
            $current = FleetMission::where('id', $mission->id)->lockForUpdate()->first();
            if ($current === null || $current->canceled || FleetMission::where('parent_id', $mission->id)->exists()) {
                return;
            }
            $mission->setRawAttributes($current->getAttributes(), true);
            $mission->setRelations([]);

            // Sanity check: a fleet on its way home cannot be recalled (it would fly to the other player's planet).
            if ($mission->parent_id !== null) {
                return;
            }

            // Sanity check: only allow cancelling missions that have not yet arrived.
            // For ACS Defend (type 5), time_arrival already includes the hold time, so when
            // time_arrival <= now the hold period has also expired and recall is no longer allowed.
            // For other missions with hold time (e.g. expeditions), canceling is not allowed after arrival.
            if ($mission->time_arrival <= Date::now()->timestamp) {
                return;
            }

            // Determine if this is an ACS Defend mission currently within its hold period.
            // For ACS Defend: time_arrival = physical_arrival + time_holding
            // The fleet is in hold when: (time_arrival - time_holding) <= now < time_arrival
            $isAcsDefendInHoldTime = (
                FleetMission::isHoldingIncludedInArrival($mission->mission_type)
                && $mission->time_holding !== null
                && $mission->time_holding > 0
                && ($mission->time_arrival - $mission->time_holding) <= Date::now()->timestamp
            );

            // Sanity check: only allow canceling missions that have not been processed yet. A holding fleet is only
            // processed when a battle destroyed it.
            if ($mission->processed) {
                return;
            }

            // If an ACS Defend fleet is recalled during hold time and the arrival messages have not
            // been sent yet (processed_hold == 0), send them now. The fleet did physically arrive
            // at the destination even though it is being recalled, so both sender and host must be
            // informed. Without this, a recall before the first page load since physical arrival
            // would skip the messages entirely because cancel() sets processed=1, causing the
            // query in getArrivedMissionsByPlanetIds() to exclude this mission permanently.
            if ($isAcsDefendInHoldTime && $mission->mission_type === 5 && $mission->processed_hold == 0) {
                $this->sendAcsDefendArrivalMessages($mission);
                $mission->processed_hold = 1;
                $mission->save();
            }

            $missionObject->cancel($mission);

            // Directives: a mission asks to recall a fleet.
            resolve(DirectiveService::class)->recordEvent($mission->user_id, 'recall');
        }, 3);
    }
}
