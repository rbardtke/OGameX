<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\BuildingQueue;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\ViewModels\Queue\BuildingQueueListViewModel;
use OGame\ViewModels\Queue\BuildingQueueViewModel;
use RuntimeException;

/**
 * Class BuildingQueueService.
 *
 * BuildingQueue object.
 *
 * @package OGame\Services
 */
class BuildingQueueService
{
    /**
     * Retrieve all build queue items that already should be finished for a planet.
     *
     * @param int $planet_id
     * @param int|null $until The moment they should be finished by (default now).
     * @return Collection<int, BuildingQueue>
     */
    public function retrieveFinished(int $planet_id, int|null $until = null): Collection
    {
        // Fetch queue items from model
        return self::withoutUnknownObjects(BuildingQueue::where([
            ['planet_id', $planet_id],
            ['time_end', '<=', $until ?? Date::now()->timestamp],
            ['building', 1],
            ['processed', 0],
            ['canceled', 0],
        ])
            ->orderBy('time_start', 'asc')
            ->get());
    }

    /**
     * Get building queue items
     *
     * @return Collection<int, BuildingQueue>
     */
    public function retrieveQueueItems(PlanetService $planet): Collection
    {
        // Fetch queue items from model
        // For items not yet started (time_start = 0), order by ID to maintain queue order
        return self::withoutUnknownObjects(BuildingQueue::where([
            ['planet_id', $planet->getPlanetId()],
            ['processed', 0],
            ['canceled', 0],
        ])
            ->orderBy('id', 'asc') // Primary sort by ID (insertion order)
            ->get());
    }

    /**
     * The level each building in the queue of a planet has once the queue is done, by object id. One order can raise it
     * by several levels ("+5"), and a teardown lowers it.
     *
     * @param PlanetService $planet
     * @return array<int, int>
     */
    public function queuedLevels(PlanetService $planet): array
    {
        $levels = [];
        foreach ($this->retrieveQueueItems($planet) as $item) {
            $levels[$item->object_id] = $item->object_level_target;
        }

        return $levels;
    }

    /**
     * The fields of a planet that are used once its building queue is done.
     *
     * @param PlanetService $planet
     * @return int
     */
    public function usedFieldsAfterQueue(PlanetService $planet): int
    {
        $fields = $planet->getBuildingCount();
        foreach ($this->queuedLevels($planet) as $object_id => $level) {
            $object = ObjectService::getObjectById($object_id);
            if ($object->consumesPlanetField) {
                $fields += $level - $planet->getObjectLevel($object->machine_name);
            }
        }

        return $fields;
    }

    /**
     * Which of the given planets have something in their building queue (as PlanetService::isBuilding() decides it
     * planet by planet), in one query: planet id => true.
     *
     * @param array<int> $planetIds
     * @return array<int, true>
     */
    public function planetIdsWithQueue(array $planetIds): array
    {
        if ($planetIds === []) {
            return [];
        }

        $found = [];
        foreach (BuildingQueue::whereIn('planet_id', $planetIds)->where('processed', 0)->where('canceled', 0)->get(['planet_id', 'object_id']) as $item) {
            if (ObjectService::hasObjectId($item->object_id)) {
                $found[(int)$item->planet_id] = true;
            }
        }

        return $found;
    }

    /**
     * Leave out queue items of objects that do not exist (e.g. an Orion building while the Orion module is disabled):
     * they are held as they are, neither shown, started nor finished, until their object exists again.
     *
     * @param Collection<int, BuildingQueue> $items
     * @return Collection<int, BuildingQueue>
     */
    private static function withoutUnknownObjects(Collection $items): Collection
    {
        return $items->filter(fn (BuildingQueue $item): bool => ObjectService::hasObjectId($item->object_id))->values();
    }

    /**
     * Add a building to the building queue for the current planet.
     *
     * @param PlanetService $planet
     * @param int $building_id
     * @throws Exception
     */
    public function add(PlanetService $planet, int $building_id): void
    {
        // Requests at the same moment wait for each other here, so each one sees the queue the other left.
        DB::transaction(function () use ($planet, $building_id): void {
            resolve(PlanetLockService::class)->lock($planet);
            $this->addToQueue($planet, $building_id);
        });
    }

    /**
     * Add a building to the queue. The caller holds the planet lock.
     *
     * @param PlanetService $planet
     * @param int $building_id
     * @throws Exception
     */
    private function addToQueue(PlanetService $planet, int $building_id): void
    {
        $build_queue = $this->retrieveQueue($planet);

        // Max amount of buildings that can be in the queue in a given time.
        // TODO: refactor throw exception into a more user-friendly message.
        if ($build_queue->isQueueFull()) {
            // Max amount of build queue items already exist, throw exception.
            throw new Exception('Maximum number of items already in queue.');
        }

        // Check if user satisfies requirements to build this object.
        $building = ObjectService::getObjectById($building_id);

        // Only buildings and stations can be added to the building queue.
        if ($building->type !== GameObjectType::Building && $building->type !== GameObjectType::Station) {
            throw new Exception('Only buildings and stations can be added to the building queue.');
        }

        // Check if building can be built on this planet type (planet or moon).
        $correct_planet_type = ObjectService::objectValidPlanetType($building->machine_name, $planet);
        if (!$correct_planet_type) {
            throw new Exception('This building can not be built on this planet type (planet or moon specific).');
        }

        // @TODO: add checks that current logged in user is owner of planet
        // and is able to add this object to the building queue.
        // This is the level that the building will be at when this new upgrade starts
        $level_after_queue = $this->queuedLevels($planet)[$building->id] ?? $planet->getObjectLevel($building->machine_name);

        // Next upgrade level should be level_after_queue + 1
        $next_level = $level_after_queue + 1;

        // Check if user satisfies requirements to build this object.
        // TODO: refactor throw exception into a more user-friendly message.
        $requirements_met = ObjectService::objectRequirementsMetWithQueue($building->machine_name, $next_level, $planet);
        if (!$requirements_met) {
            throw new Exception('Requirements not met to build this object.');
        }

        // Check if planet has enough fields for this building (only for buildings that consume fields)
        // Ships, defense units, and certain other objects don't consume planet fields
        if ($building->consumesPlanetField) {
            // The orders before this one use their fields first, and the new building would add 1.
            if ($this->usedFieldsAfterQueue($planet) >= $planet->getPlanetFieldMax()) {
                if ($planet->isMoon()) {
                    throw new Exception('Not enough fields on this moon. Upgrade your Moon Base or use a moon field item to get more fields.');
                } else {
                    throw new Exception('Not enough fields on this planet. Upgrade your Terraformer or use a planet field item to get more fields.');
                }
            }
        }

        $queue = new BuildingQueue();
        $queue->planet_id = $planet->getPlanetId();
        $queue->object_id = $building->id;
        $queue->object_level_target = $next_level;
        $queue->is_downgrade = false; // Explicitly set to false for upgrades

        // Save the new queue item
        $queue->save();
        resolve(UniverseRewardsService::class)->track($planet->getPlayer()?->getId(), 'start_building', $building->machine_name);

        // Set the new queue item to start (if applicable)
        $this->start($planet);
    }

    /**
     * Levels the "+5" button on a building tile builds in one go.
     */
    public const int MULTI_BUILD_LEVELS = 5;

    /**
     * The summed price and construction time of the next $levels levels of a building on a planet.
     *
     * @return array{price: Resources, duration: int}
     */
    public function getLevelsCost(PlanetService $planet, string $machine_name, int $levels): array
    {
        $level = $planet->getObjectLevel($machine_name);
        $price = new Resources(0, 0, 0, 0);
        $duration = 0;
        for ($target = $level + 1; $target <= $level + $levels; $target++) {
            $price->add(ObjectService::getObjectPriceForLevel($machine_name, $planet, $target));
            $duration += $planet->getBuildingConstructionTime($machine_name, $target);
        }

        return ['price' => $price, 'duration' => $duration];
    }

    /**
     * How many of the next levels (up to $max) the planet can pay together.
     */
    public function affordableLevels(PlanetService $planet, string $machine_name, int $max): int
    {
        $level = $planet->getObjectLevel($machine_name);
        $price = new Resources(0, 0, 0, 0);
        for ($levels = 1; $levels <= $max; $levels++) {
            $level_price = ObjectService::getObjectPriceForLevel($machine_name, $planet, $level + $levels);
            $price->add($level_price);
            // Energy is needed, not spent, so it does not add up.
            $price->energy->set($level_price->energy->get());
            if (!$planet->hasResources($price, in_array($machine_name, PlanetService::PRODUCTION_ENERGY_OBJECTS, true))) {
                return $levels - 1;
            }
        }

        return $max;
    }

    /**
     * Builds up to $levels levels of a building at once (the "+5" button), as many as the planet can pay and has
     * fields for: one queue entry that pays them up front and raises the level after their summed construction
     * time. Needs an empty building queue.
     *
     * @throws Exception
     */
    public function addLevels(PlanetService $planet, int $building_id, int $levels): void
    {
        $building = ObjectService::getObjectById($building_id);
        if ($building->type !== GameObjectType::Building && $building->type !== GameObjectType::Station) {
            throw new Exception('Only buildings and stations can be added to the building queue.');
        }
        if (!ObjectService::objectValidPlanetType($building->machine_name, $planet)) {
            throw new Exception('This building can not be built on this planet type (planet or moon specific).');
        }
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }
        if ($building->machine_name === 'research_lab' && $player->isResearching()) {
            throw new Exception('Requirements not met to build this object.');
        }
        if (in_array($building->machine_name, ['shipyard', 'nano_factory'], true) && $player->isBuildingShipsOrDefense()) {
            throw new Exception('The Shipyard is still busy.');
        }

        DB::transaction(function () use ($planet, $building, $levels): void {
            resolve(PlanetLockService::class)->lock($planet);
            if ($this->retrieveQueueItems($planet)->isNotEmpty()) {
                throw new Exception('Maximum number of items already in queue.');
            }
            $level = $planet->getObjectLevel($building->machine_name);
            // The construction starts at once, so what is still being researched does not count.
            if (!ObjectService::objectRequirementsWithLevelsMet($building->machine_name, $level + 1, $planet)) {
                throw new Exception('Requirements not met to build this object.');
            }
            if ($building->consumesPlanetField) {
                $levels = min($levels, $planet->getPlanetFieldMax() - $planet->getBuildingCount());
                if ($levels < 1) {
                    throw new Exception('Not enough fields on this planet. Upgrade your Terraformer or use a planet field item to get more fields.');
                }
            }

            // As many levels as the planet can pay, up to $levels.
            $levels = $this->affordableLevels($planet, $building->machine_name, $levels);
            if ($levels === 0) {
                throw new Exception('Not enough resources.');
            }
            $cost = $this->getLevelsCost($planet, $building->machine_name, $levels);
            try {
                $planet->deductResources($cost['price']);
            } catch (RuntimeException) {
                throw new Exception('Not enough resources.');
            }

            $start = (int)Date::now()->timestamp;
            $queue = new BuildingQueue();
            $queue->planet_id = $planet->getPlanetId();
            $queue->object_id = $building->id;
            $queue->object_level_target = $level + $levels;
            $queue->is_downgrade = false;
            $queue->building = 1;
            $queue->time_start = $start;
            $queue->time_duration = $cost['duration'];
            $queue->time_end = $start + $cost['duration'];
            $queue->metal = $cost['price']->metal->get();
            $queue->crystal = $cost['price']->crystal->get();
            $queue->deuterium = $cost['price']->deuterium->get();
            $queue->save();
            resolve(UniverseRewardsService::class)->track($planet->getPlayer()?->getId(), 'start_building', $building->machine_name);
        });
    }

    /**
     * Why a building can't be torn down right now, as a translation key, or null if it can.
     *
     * @param PlanetService $planet
     * @param string $machine_name
     * @return string|null
     */
    public function teardownBlockedReason(PlanetService $planet, string $machine_name): string|null
    {
        return match ($machine_name) {
            'research_lab' => $planet->getPlayer()?->isResearching() ? 't_ingame.buildings.research_in_progress' : null,
            'shipyard', 'nano_factory' => resolve(UnitQueueService::class)->isBuildingShipsOrDefense($planet->getPlanetId())
                ? 't_ingame.ajax_object.shipyard_busy' : null,
            'missile_silo' => $planet->getObjectAmount('interplanetary_missile') > 0 || $planet->getObjectAmount('anti_ballistic_missile') > 0
                ? 't_ingame.ajax_object.silo_not_empty' : null,
            default => null,
        };
    }

    /**
     * Add a building downgrade to the building queue for the current planet.
     *
     * @param PlanetService $planet
     * @param int $building_id
     * @throws Exception
     */
    public function addDowngrade(PlanetService $planet, int $building_id): void
    {
        DB::transaction(function () use ($planet, $building_id): void {
            resolve(PlanetLockService::class)->lock($planet);
            $this->addDowngradeToQueue($planet, $building_id);
        });
    }

    /**
     * Add a building downgrade to the queue. The caller holds the planet lock.
     *
     * @param PlanetService $planet
     * @param int $building_id
     * @throws Exception
     */
    private function addDowngradeToQueue(PlanetService $planet, int $building_id): void
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        $build_queue = $this->retrieveQueue($planet);

        // Max amount of buildings that can be in the queue in a given time.
        if ($build_queue->isQueueFull()) {
            throw new Exception('Maximum number of items already in queue.');
        }

        // Get the building object
        $building = ObjectService::getObjectById($building_id);

        // Only buildings and stations can be downgraded
        if ($building->type !== GameObjectType::Building &&
            $building->type !== GameObjectType::Station) {
            throw new Exception('This object cannot be downgraded.');
        }

        $current_level = $planet->getObjectLevel($building->machine_name);

        // Cannot downgrade if already at level 0
        if ($current_level <= 0) {
            throw new Exception('Cannot downgrade building at level 0.');
        }

        // Calculate the level after all queue items (upgrades and downgrades) complete
        // This is the level that the building will be at when this new downgrade starts
        $level_after_queue = $this->queuedLevels($planet)[$building->id] ?? $current_level;

        if (!ObjectService::canDowngradeBuilding($building->machine_name, $planet)) {
            throw new Exception('This building cannot be torn down.');
        }

        $blocked_reason = $this->teardownBlockedReason($planet, $building->machine_name);
        if ($blocked_reason !== null) {
            throw new Exception(__($blocked_reason));
        }

        // Cannot downgrade if level_after_queue is already 0
        if ($level_after_queue <= 0) {
            throw new Exception('Cannot downgrade building: it will already be at level 0 after queue completes.');
        }

        // Get downgrade cost based on level_after_queue (after all queue items complete)
        $downgrade_price = ObjectService::getObjectDowngradePrice($building->machine_name, $planet, $level_after_queue);

        // Check if planet has enough resources
        if (!$planet->hasResources($downgrade_price)) {
            throw new Exception('Not enough resources to downgrade this building.');
        }

        // Create queue item for downgrade
        // Target level should be level_after_queue - 1 (after all queue items complete)
        $queue = new BuildingQueue();
        $queue->planet_id = $planet->getPlanetId();
        $queue->object_id = $building->id;
        $queue->object_level_target = $level_after_queue - 1;
        $queue->is_downgrade = true;

        // Save the new queue item
        $queue->save();

        // Set the new queue item to start (if applicable)
        $this->start($planet);
    }

    /**
     * Retrieve full building queue for a planet (including currently building).
     *
     * @param PlanetService $planet
     * @return BuildingQueueListViewModel
     * @throws Exception
     */
    public function retrieveQueue(PlanetService $planet): BuildingQueueListViewModel
    {
        $queue_items = $this->retrieveQueueItems($planet);

        // Convert to ViewModel array
        $list = array();
        foreach ($queue_items as $item) {
            $object = ObjectService::getObjectById($item['object_id']);

            $time_countdown = $item->time_end - (int)Date::now()->timestamp;
            if ($time_countdown < 0) {
                $time_countdown = 0;
            }

            $is_downgrade = (bool)($item['is_downgrade'] ?? false);
            $viewModel = new BuildingQueueViewModel(
                $item['id'],
                $object,
                $time_countdown,
                $item['time_end'] - $item['time_start'],
                $item['building'],
                $item['object_level_target'],
                $is_downgrade,
                (bool)($item['dm_halved'] ?? false),
            );

            $list[] = $viewModel;
        }

        // Create BuildingQueueListViewModel
        return new BuildingQueueListViewModel($list, BuildingQueueListViewModel::maxItemsFor($planet->getPlayer()));
    }

    /**
     * Get the amount of already existing queue items for a particular
     * building.
     *
     * @param PlanetService $planet
     * @param int $building_id
     * @return int
     */
    public function activeBuildingQueueItemCount(PlanetService $planet, int $building_id): int
    {
        // Fetch queue items from model
        return BuildingQueue::where([
            ['planet_id', $planet->getPlanetId()],
            ['object_id', $building_id],
            ['processed', 0],
            ['canceled', 0],
        ])
            ->count();
    }

    /**
     * Start building the next item in the queue (if available).
     *
     * This actually starts the building process and deducts the resources
     * from the planet. If there are not enough resources the build attempt
     * will fail.
     *
     * @param PlanetService $planet
     * @param int $time_start
     *  Optional parameter to indicate when the new item should start, this
     *  is used for when a few build queue items are finished at the exact
     *  same time, e.g. when a user closes its session and logs back in
     *  after a while. The planet must be saved with the resources of that moment.
     * @throws Exception
     */
    public function start(PlanetService $planet, int $time_start = 0): void
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        // TODO: add unittest for case described above with $time_start.
        $queue_items = self::withoutUnknownObjects(BuildingQueue::where([
            ['planet_id', $planet->getPlanetId()],
            ['canceled', 0],
            ['processed', 0],
            ['building', 0],
        ])
            ->orderBy('id', 'asc')
            ->get());

        foreach ($queue_items as $queue_item) {
            $object = ObjectService::getObjectById($queue_item->object_id);
            $is_downgrade = $queue_item->is_downgrade ?? false;

            // Get price and build time based on whether it's an upgrade or downgrade
            if ($is_downgrade) {
                $price = ObjectService::getObjectDowngradePrice($object->machine_name, $planet);
                $build_time = $planet->getBuildingDowngradeTime($object->machine_name);
            } else {
                $price = ObjectService::getObjectPrice($object->machine_name, $planet);
                $build_time = $planet->getBuildingConstructionTime($object->machine_name);
            }

            // Only start the queue item if there are no other queue items building
            // for this planet.
            $current_queue = $this->retrieveQueue($planet);
            $currently_building = $current_queue->getCurrentlyBuildingFromQueue();
            if (!empty($currently_building)) {
                // There already is something else building, don't start a new one.
                break;
            }

            $current_level = $planet->getObjectLevel($object->machine_name);

            // Sanity check: validate target level
            if ($is_downgrade) {
                // For downgrade: target should be current_level - 1
                // If there was an upgrade before this downgrade in queue,
                // the current_level might have changed, so we always recalculate the target
                $expected_target = $current_level - 1;

                // Always update target level to match current level at start time
                // This handles the case where upgrades completed before this downgrade
                if ($queue_item->object_level_target != $expected_target) {
                    $queue_item->object_level_target = $expected_target;
                    $queue_item->save();
                }

                // Ensure target is valid (cannot downgrade below 0)
                if ($expected_target < 0) {
                    $this->cancelItem($planet, $queue_item->id, $queue_item->object_id);
                    continue;
                }

                // Check if the building can still be torn down
                if (!ObjectService::canDowngradeBuilding($object->machine_name, $planet)
                    || $this->teardownBlockedReason($planet, $object->machine_name) !== null) {
                    $this->cancelItem($planet, $queue_item->id, $queue_item->object_id);
                    continue;
                }
            } else {
                // For upgrade: target should be current_level + 1
                if ($queue_item->object_level_target != ($current_level + 1)) {
                    // Error, cancel build queue item.
                    $this->cancelItem($planet, $queue_item->id, $queue_item->object_id);
                    continue;
                }

                // Sanity check: check if the Research Lab is tried to upgrade when research is in progress
                if ($object->machine_name === 'research_lab' && $player->isResearching()) {
                    // Error, cancel build queue item.
                    $this->cancelItem($planet, $queue_item->id, $queue_item->object_id);
                    continue;
                }

                // Sanity check: check if the building requirements are still met. If not,
                // then cancel build request.
                if (!ObjectService::objectRequirementsWithLevelsMet($object->machine_name, $queue_item->object_level_target, $planet)) {
                    $this->cancelItem($planet, $queue_item->id, $queue_item->object_id);
                    continue;
                }

                // The field can be missing now: a teardown queued before this order may have been canceled.
                if ($object->consumesPlanetField && $planet->getBuildingCount() >= $planet->getPlanetFieldMax()) {
                    $this->cancelItem($planet, $queue_item->id, $queue_item->object_id);
                    continue;
                }
            }

            $order_start = $time_start ?: (int)Date::now()->timestamp;

            // Deduct resources
            try {
                if (!$planet->hasEnergyFor($price, $object->machine_name)) {
                    throw new RuntimeException('Planet does not have enough energy.');
                }
                if (!$planet->couldPayAt($price, $order_start)) {
                    throw new RuntimeException('Planet did not have enough resources.');
                }
                $planet->deductResources($price);
            } catch (RuntimeException $e) {
                // Insufficient resources so we cancel the build request.
                $this->cancelItem($planet, $queue_item->id, $queue_item->object_id);
                continue;
            }

            $queue_item->time_duration = $build_time;
            $queue_item->time_start = $order_start;
            $queue_item->time_end = $queue_item->time_start + $queue_item->time_duration;
            $queue_item->building = 1;
            $queue_item->metal = $price->metal->get();
            $queue_item->crystal = $price->crystal->get();
            $queue_item->deuterium = $price->deuterium->get();
            $queue_item->save();

            // If the calculated end time is lower than the current time,
            // we force that the planet is updated again which will grant
            // the building immediately without having to wait for a refresh.
            if ($queue_item->time_end < Date::now()->timestamp) {
                $planet->updateBuildingQueue();
            }

            // One building at a time: the ones behind it start when it is done.
            return;
        }
    }

    /**
     * Cancels an active building queue record.
     *
     * @param PlanetService $planet
     * @param int $building_queue_id
     * @param int $building_id
     *
     * @throws Exception
     */
    public function cancel(PlanetService $planet, int $building_queue_id, int $building_id): void
    {
        DB::transaction(function () use ($planet, $building_queue_id, $building_id): void {
            // Lock without reloading: the planet can hold changes that are not saved yet.
            Planet::where('id', $planet->getPlanetId())->lockForUpdate()->first();
            if ($this->cancelItem($planet, $building_queue_id, $building_id)) {
                // Set the next queue item to start (if applicable)
                $this->start($planet);
            }
        });
    }

    /**
     * Cancel a building queue record, without starting the next one. The caller holds the planet lock.
     *
     * @param PlanetService $planet
     * @param int $building_queue_id
     * @param int $building_id
     * @return bool Whether there was something to cancel.
     *
     * @throws Exception
     */
    private function cancelItem(PlanetService $planet, int $building_queue_id, int $building_id): bool
    {
        $queue_item = BuildingQueue::where([
            ['id', $building_queue_id],
            ['planet_id', $planet->getPlanetId()],
            ['object_id', $building_id],
            ['processed', 0],
            ['canceled', 0],
        ])->lockForUpdate()->first();

        // If object is found: add canceled flag.
        if ($queue_item) {
            // Give back resources if the current entry was already building.
            if ($queue_item->building === 1) {
                $planet->refundResources(new Resources($queue_item->metal, $queue_item->crystal, $queue_item->deuterium, 0));
            }

            // Add canceled flag to the main entry.
            $queue_item->building = 0;
            $queue_item->canceled = 1;

            $queue_item->save();

            // Check if requirements for all other items in the queue are still met.
            // So e.g. if user cancels build order for metal mine
            // level 5 then any other already queued build orders for lvl 6,7,8 etc.
            // will also be canceled. Same applies to building requirements,
            // if user cancels build order for robotics factory which is requirement
            // for shipyard then shipyard will also be canceled.
            // Requirements are checked only for building queue objects as
            // unit queue objects cannot be canceled.
            $this->cancelItemMissingRequirements($planet);

            $player = $planet->getPlayer();
            if ($player === null) {
                throw new Exception('Planet has no owner.');
            }

            $research_queue = resolve(ResearchQueueService::class);
            $research_queue->cancelItemMissingRequirements($player, $planet);
        }

        return $queue_item !== null;
    }

    /**
     * Get is object in building queue
     *
     * @param PlanetService $planet
     * @param string $machine_name
     * @param int|null $level Only an upgrade that brings this level; null for any upgrade or teardown of the object.
     * @return bool
     */
    public function objectInBuildingQueue(PlanetService $planet, string $machine_name, int|null $level = null): bool
    {
        $queue_items = $this->retrieveQueueItems($planet);

        foreach ($queue_items as $item) {
            $object = ObjectService::getObjectById($item->object_id);

            if ($object->machine_name !== $machine_name) {
                continue;
            }

            // The construction underway can bring several levels ("+5"), a waiting one only its own.
            if ($level === null || (!$item->is_downgrade && ($item->object_level_target === $level || ($item->building === 1 && $item->object_level_target > $level)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cancel first building queue item missing requirements.
     * This function will be called recursively when it cancels the item.
     *
     * @return void
     */
    public function cancelItemMissingRequirements(PlanetService $planet): void
    {
        // A construction underway met its requirements when it started, and is only canceled by the player.
        $build_queue_items = $this->retrieveQueueItems($planet)->where('building', 0);

        foreach ($build_queue_items as $build_queue_item) {
            $object = ObjectService::getObjectById($build_queue_item->object_id);

            if (!ObjectService::objectRequirementsMetWithQueue($object->machine_name, $build_queue_item->object_level_target, $planet)) {
                $this->cancelItem($planet, $build_queue_item->id, $object->id);
                break;
            }
        }
    }

    /**
     * Get a queue item by ID and planet ID.
     *
     * @param int $queueItemId The queue item ID
     * @param int $planetId The planet ID
     * @return BuildingQueue|null The queue item or null if not found
     */
    public function getQueueItemById(int $queueItemId, int $planetId): BuildingQueue|null
    {
        return BuildingQueue::where('id', $queueItemId)
            ->where('planet_id', $planetId)
            ->where('processed', 0)
            ->where('canceled', 0)
            ->first();
    }

    /**
     * Update the time_end field of a queue item.
     *
     * @param int $queueItemId The queue item ID
     * @param int $planetId The planet ID
     * @param int $newTimeEnd The new time_end value (Unix timestamp)
     * @return void
     */
    public function updateTimeEnd(int $queueItemId, int $planetId, int $newTimeEnd): void
    {
        BuildingQueue::where('id', $queueItemId)
            ->where('planet_id', $planetId)
            ->update(['time_end' => $newTimeEnd]);
    }
}
