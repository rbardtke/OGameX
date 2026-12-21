<?php

namespace Modules\Orion\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use OGame\Contracts\Lifeforms;
use OGame\Models\BuildingQueue;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use RuntimeException;

/**
 * Class ControlCentreService.
 *
 * The Orion Control Centre: seven buildings (ids 4001–4007) whose bonuses are summed over all planets
 * of a player (live). This service answers whether a building is unlocked and exposes the known
 * per-level effects for the code that pays anomaly rewards and converts Lithium.
 *
 * Effects with their confidence label (see OrionConstants):
 * - 4003 Metal Recycling Unit: +0.2% metal rewards per level (players).
 * - 4004 Crystal Finishing Station: +0.2% crystal rewards per level (players).
 * - 4006 High-Pressure Deuterium Tanks: +0.2% deuterium rewards per level, applied when a wave pays
 *   (live, one observation).
 * - 4007 Catalytic Convertor: −0.05% per level off the conversion fee (live for food; assumed for
 *   metal, crystal and deuterium). It does not cut scan or claim costs (live).
 * 4001, 4002 and 4005 have no effect in OGameX yet (ship rewards, Lithium refund, artefacts).
 *
 * @package OGame\Services
 */
class ControlCentreService
{
    /**
     * Whether a Control Centre building is unlocked for a user: it needs a completed anomaly mission
     * of at least its unlock level (50, 100, … 350 in id order, live).
     *
     * @param User $user
     * @param string $machine_name
     * @return bool
     */
    public function isUnlocked(User $user, string $machine_name): bool
    {
        return (int)$user->orion_max_completed_mission_level >= $this->getUnlockMissionLevel($machine_name);
    }

    /**
     * The anomaly mission level that unlocks a Control Centre building.
     *
     * @param string $machine_name
     * @return int
     */
    public function getUnlockMissionLevel(string $machine_name): int
    {
        return OrionConstants::CONTROL_CENTRE_UNLOCK_MISSION_LEVEL[$machine_name] ?? 0;
    }

    /**
     * The level of every Control Centre building summed over all planets of a user.
     *
     * @param int $userId
     * @return array<string, int> Keyed by machine name.
     */
    public function getSummedLevels(int $userId): array
    {
        $machineNames = array_keys(OrionConstants::CONTROL_CENTRE_UNLOCK_MISSION_LEVEL);

        $summed = [];
        foreach ($machineNames as $machineName) {
            $summed[$machineName] = 0;
        }

        foreach (Planet::where('user_id', $userId)->where('destroyed', 0)->get($machineNames) as $planet) {
            foreach ($machineNames as $machineName) {
                $summed[$machineName] += (int)$planet->{$machineName};
            }
        }

        return $summed;
    }

    /**
     * The level of one Control Centre building summed over all planets of a user.
     *
     * @param int $userId
     * @param string $machine_name
     * @return int
     */
    public function getSummedLevel(int $userId, string $machine_name): int
    {
        return $this->getSummedLevels($userId)[$machine_name] ?? 0;
    }

    /**
     * Multiplier for metal rewards: 1 + 0.2% × summed Metal Recycling Unit levels (4003, players).
     * Applied when an anomaly wave pays.
     *
     * @param int $userId
     * @return float
     */
    public function getMetalRewardFactor(int $userId): float
    {
        return 1 + OrionConstants::METAL_RECYCLING_UNIT_BONUS_PER_LEVEL * $this->getSummedLevel($userId, 'metal_recycling_unit');
    }

    /**
     * Multiplier for crystal rewards: 1 + 0.2% × summed Crystal Finishing Station levels (4004, players).
     * Applied when an anomaly wave pays.
     *
     * @param int $userId
     * @return float
     */
    public function getCrystalRewardFactor(int $userId): float
    {
        return 1 + OrionConstants::CRYSTAL_FINISHING_STATION_BONUS_PER_LEVEL * $this->getSummedLevel($userId, 'crystal_finishing_station');
    }

    /**
     * Multiplier for deuterium rewards: 1 + 0.2% × summed High-Pressure Deuterium Tanks levels
     * (4006, live, one observation). Included in the listed rewards and applied when an anomaly wave pays.
     *
     * @param int $userId
     * @return float
     */
    public function getDeuteriumRewardFactor(int $userId): float
    {
        return 1 + OrionConstants::HIGH_PRESSURE_DEUTERIUM_TANKS_BONUS_PER_LEVEL * $this->getSummedLevel($userId, 'high_pressure_deuterium_tanks');
    }

    /**
     * Multiplier for ship rewards: 1 + 0.2% × summed Intergalactic Recovery Centre levels (4001, live per
     * planet row; that it scales the share of a combat wave's ships is the players' fit).
     *
     * @param int $userId
     * @return float
     */
    public function getShipRewardFactor(int $userId): float
    {
        return 1 + OrionConstants::CONTROL_CENTRE_DEFAULT_BONUS_PER_LEVEL * $this->getSummedLevel($userId, 'intergalactic_recovery_centre');
    }

    /**
     * Multiplier for lifeform experience and artefacts from Lifeform Rescue: 1 + 0.2% × summed Anomaly Analysis
     * Centre levels (4005; live: logged ranges of accounts with 0, 124 and 153 summed levels).
     */
    public function getLifeformRewardFactor(int $userId): float
    {
        return 1 + OrionConstants::CONTROL_CENTRE_DEFAULT_BONUS_PER_LEVEL * $this->getSummedLevel($userId, 'anomaly_analysis_centre');
    }

    /**
     * Multiplier on the resources a scanner needs per Lithium: 1 − 0.05% × summed Catalytic Convertor
     * levels (4007), never below 0. Live for food conversion; assumed for metal, crystal and deuterium.
     *
     * @param int $userId
     * @return float
     */
    public function getConversionFeeFactor(int $userId): float
    {
        return $this->getConversionFeeFactorForLevels($this->getSummedLevel($userId, 'catalytic_convertor'));
    }

    /**
     * See getConversionFeeFactor(), for an already summed Catalytic Convertor level.
     *
     * @param int $summedLevels
     * @return float
     */
    public function getConversionFeeFactorForLevels(int $summedLevels): float
    {
        return max(0.0, 1 - OrionConstants::CATALYTIC_CONVERTOR_FEE_CUT_PER_LEVEL * $summedLevels);
    }

    /**
     * Summed price of the next $levels levels of a Control Centre building on a planet, with the planet's
     * lifeform cost reduction.
     *
     * @param PlanetService $planet
     * @param string $machine_name
     * @param int $levels
     * @return Resources
     * @throws Exception
     */
    public function getLevelsPrice(PlanetService $planet, string $machine_name, int $levels): Resources
    {
        $object = ObjectService::getObjectByMachineName($machine_name);
        $reduction = resolve(Lifeforms::class)->getCostReduction($planet, $object->id);
        $current = $planet->getObjectLevel($machine_name);
        $total = new Resources(0, 0, 0, 0);
        for ($level = $current + 1; $level <= $current + $levels; $level++) {
            $total->add($object->price->forLevel($level, $reduction));
        }

        return $total;
    }

    /**
     * How many of the next levels (up to $max) the planet can pay together.
     */
    public function affordableLevels(PlanetService $planet, string $machine_name, int $max): int
    {
        for ($levels = 1; $levels <= $max; $levels++) {
            if (!$planet->hasResources($this->getLevelsPrice($planet, $machine_name, $levels))) {
                return $levels - 1;
            }
        }

        return $max;
    }

    /**
     * Builds up to $levels levels of a Control Centre building at once (the "+10" button), as many as the planet can
     * pay: one building queue entry that pays them up front and raises the level after their summed build time.
     * Needs an empty building queue on the planet.
     *
     * @throws Exception
     */
    public function buildLevels(PlanetService $planet, int $object_id, int $levels): void
    {
        $object = ObjectService::getObjectById($object_id);
        if (!ObjectService::isControlCentreObject($object->machine_name)) {
            throw new Exception('Not a Control Centre building.');
        }
        $player = $planet->getPlayer();
        if ($player === null || !$planet->isPlanet()) {
            throw new Exception('This building can not be built on this planet type (planet or moon specific).');
        }
        if (!$this->isUnlocked($player->getUser(), $object->machine_name)) {
            throw new Exception('Requirements not met to build this object.');
        }
        if (!ObjectService::objectRequirementsMet($object->machine_name, $planet)) {
            throw new Exception('Requirements not met to build this object.');
        }

        DB::transaction(function () use ($planet, $object, $levels): void {
            Planet::where('id', $planet->getPlanetId())->lockForUpdate()->first();
            $busy = BuildingQueue::where('planet_id', $planet->getPlanetId())
                ->where('processed', 0)->where('canceled', 0)->exists();
            if ($busy) {
                throw new Exception('Maximum number of items already in queue.');
            }

            // As many levels as the planet can pay, up to $levels.
            $levels = $this->affordableLevels($planet, $object->machine_name, $levels);
            if ($levels === 0) {
                throw new Exception('Not enough resources.');
            }
            $price = $this->getLevelsPrice($planet, $object->machine_name, $levels);
            try {
                $planet->deductResources($price);
            } catch (RuntimeException) {
                throw new Exception('Not enough resources.');
            }

            $start = (int)Date::now()->timestamp;
            $queue = new BuildingQueue();
            $queue->planet_id = $planet->getPlanetId();
            $queue->object_id = $object->id;
            $queue->object_level_target = $planet->getObjectLevel($object->machine_name) + $levels;
            $queue->is_downgrade = false;
            $queue->building = 1;
            $queue->time_start = $start;
            $queue->time_duration = $levels * OrionConstants::CONTROL_CENTRE_BUILD_TIME_SECONDS;
            $queue->time_end = $start + $queue->time_duration;
            $queue->metal = $price->metal->get();
            $queue->crystal = $price->crystal->get();
            $queue->deuterium = $price->deuterium->get();
            $queue->save();
        });
    }
}
