<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\ViewModels\Queue\ResearchQueueListViewModel;
use OGame\ViewModels\Queue\ResearchQueueViewModel;
use RuntimeException;

/**
 * Class ResearchQueueService.
 *
 * ResearchQueueService object.
 *
 * @package OGame\Services
 */
class ResearchQueueService
{
    /**
     * The queue model where this class should get its data from.
     *
     * @var ResearchQueue
     */
    private ResearchQueue $model;

    /**
     * ResearchQueueService constructor.
     */
    public function __construct()
    {
        $this->model = new ResearchQueue();
    }

    /**
     * Retrieve queued items that are not being built yet.
     *
     * @return \Illuminate\Support\Collection
     *  Array when an item exists. False if it does not.
     */
    public function retrieveQueuedFromQueue(\Illuminate\Support\Collection $queue_items): \Illuminate\Support\Collection
    {
        foreach ($queue_items as $key => $record) {
            if ($record['building'] === 1) {
                unset($queue_items[$key]);
            }
        }

        return $queue_items;
    }

    /**
     * Retrieve all build queue items that already should be finished for a planet.
     *
     * @param int $planet_id
     * The planet ID for which to retrieve the finished items.
     *
     * @return Collection<int, ResearchQueue>
     */
    public function retrieveFinished(int $planet_id): Collection
    {
        // Fetch queue items from model
        return $this->model->where([
            ['planet_id', $planet_id],
            ['time_end', '<=', Date::now()->timestamp],
            ['building', 1],
            ['processed', 0],
            ['canceled', 0],
        ])
            ->orderBy('time_start', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Retrieve all build queue items that already should be finished for a given user.
     */
    public function retrieveFinishedForUser(PlayerService $player): \Illuminate\Support\Collection
    {
        // Fetch queue items from model
        return $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['research_queues.time_end', '<=', Date::now()->timestamp],
                ['research_queues.building', 1],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
            ])
            ->select('research_queues.*')
            ->orderBy('research_queues.time_start', 'asc')
            ->orderBy('research_queues.id', 'asc')
            ->get();
    }

    /**
     * The level each research in the player's queue has once the queue is done, by object id. One order can bring
     * several levels ("+5").
     *
     * @param PlayerService $player
     * @return array<int, int>
     */
    public function queuedLevels(PlayerService $player): array
    {
        $items = $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->where([
                ['planets.user_id', $player->getId()],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
            ])
            ->select('research_queues.*')
            ->get();

        $levels = [];
        foreach ($items as $item) {
            $levels[$item->object_id] = max($levels[$item->object_id] ?? 0, $item->object_level_target);
        }

        return $levels;
    }

    /**
     * Add a research object to the research queue for the current planet.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param int $research_object_id
     * @return void
     * @throws Exception
     */
    public function add(PlayerService $player, PlanetService $planet, int $research_object_id): void
    {
        // Requests at the same moment wait for each other here, so each one sees the queue the other left.
        DB::transaction(function () use ($player, $planet, $research_object_id): void {
            // The planets are locked before the player, as everywhere else. Research can wait on each of them.
            $player->lockPlanets();
            resolve(PlanetLockService::class)->lock($planet);
            User::where('id', $player->getId())->lockForUpdate()->first();
            $this->addToQueue($player, $planet, $research_object_id);
        });
    }

    /**
     * Add a research to the queue. The caller holds the player's user lock.
     *
     * @param PlayerService $player
     * @param PlanetService $planet
     * @param int $research_object_id
     * @return void
     * @throws Exception
     */
    private function addToQueue(PlayerService $player, PlanetService $planet, int $research_object_id): void
    {
        $research_queue = $this->retrieveQueue($planet);

        // Max amount of research items that can be in the queue at a given time.
        // TODO: refactor throw exception into a more user-friendly message.
        if ($research_queue->isQueueFull()) {
            // Max amount of research queue items already exist, throw exception.
            throw new Exception('Maximum number of items already in queue.');
        }

        $object = ObjectService::getObjectById($research_object_id);

        // Only research objects can be added to the research queue.
        if ($object->type !== GameObjectType::Research) {
            throw new Exception('Only research objects can be added to the research queue.');
        }

        // @TODO: add checks that current logged in user is owner of planet
        // and is able to add this object to the research queue.
        // Orders of this technology that are already in the queue come first, so the level needs to be higher than theirs.
        $next_level = ($this->queuedLevels($player)[$object->id] ?? $player->getResearchLevel($object->machine_name)) + 1;

        // Check if user satisifes requirements to research this object.
        // TODO: refactor throw exception into a more user-friendly message.
        $requirements_met = ObjectService::objectRequirementsMetWithQueue($object->machine_name, $next_level, $planet);
        if (!$requirements_met) {
            throw new Exception('Requirements not met to build this object.');
        }

        $queue = new $this->model();
        $queue->planet_id = $planet->getPlanetId();
        $queue->object_id = $research_object_id;
        $queue->object_level_target = $next_level;

        // Save the new queue item
        $queue->save();

        // Set the new queue item to start (if applicable)
        $this->start($player);
    }

    /**
     * Levels the "+5" button on a research tile researches in one go.
     */
    public const int MULTI_RESEARCH_LEVELS = 5;

    /**
     * The summed price and research time of the next $levels levels of a research, from a planet.
     *
     * @return array{price: Resources, duration: int}
     */
    public function getLevelsCost(PlayerService $player, PlanetService $planet, string $machine_name, int $levels): array
    {
        $level = $player->getResearchLevel($machine_name);
        $price = new Resources(0, 0, 0, 0);
        $duration = 0;
        for ($target = $level + 1; $target <= $level + $levels; $target++) {
            $price->add(ObjectService::getObjectPriceForLevel($machine_name, $planet, $target));
            $duration += (int)$planet->getTechnologyResearchTime($machine_name, $target);
        }

        return ['price' => $price, 'duration' => $duration];
    }

    /**
     * How many of the next research levels (up to $max) the planet can pay together.
     */
    public function affordableLevels(PlayerService $player, PlanetService $planet, string $machine_name, int $max): int
    {
        $level = $player->getResearchLevel($machine_name);
        $price = new Resources(0, 0, 0, 0);
        for ($levels = 1; $levels <= $max; $levels++) {
            $level_price = ObjectService::getObjectPriceForLevel($machine_name, $planet, $level + $levels);
            $price->add($level_price);
            // Energy is needed, not spent, so it does not add up.
            $price->energy->set($level_price->energy->get());
            if (!$planet->hasResources($price)) {
                return $levels - 1;
            }
        }

        return $max;
    }

    /**
     * Researches up to $levels levels at once (the "+5" button), as many as the planet can pay: one queue entry paid
     * up front from the planet that raises the research after their summed research time. Needs an empty research
     * queue.
     *
     * @throws Exception
     */
    public function addLevels(PlayerService $player, PlanetService $planet, int $research_object_id, int $levels): void
    {
        $object = ObjectService::getObjectById($research_object_id);
        if ($object->type !== GameObjectType::Research) {
            throw new Exception('Only research objects can be added to the research queue.');
        }
        if ($player->isBuildingObject('research_lab')) {
            throw new Exception('Requirements not met to build this object.');
        }

        DB::transaction(function () use ($player, $planet, $object, $levels): void {
            // The planet is locked before the player, as everywhere else.
            resolve(PlanetLockService::class)->lock($planet);
            User::where('id', $player->getId())->lockForUpdate()->first();
            if ($this->activeQueueCount($player) > 0) {
                throw new Exception('Maximum number of items already in queue.');
            }
            $level = $player->getResearchLevel($object->machine_name);
            if (!ObjectService::objectRequirementsMetWithQueue($object->machine_name, $level + 1, $planet)) {
                throw new Exception('Requirements not met to build this object.');
            }

            // As many levels as the planet can pay, up to $levels.
            $levels = $this->affordableLevels($player, $planet, $object->machine_name, $levels);
            if ($levels === 0) {
                throw new Exception('Not enough resources.');
            }
            $cost = $this->getLevelsCost($player, $planet, $object->machine_name, $levels);
            try {
                $planet->deductResources($cost['price']);
            } catch (RuntimeException) {
                throw new Exception('Not enough resources.');
            }

            $start = (int)Date::now()->timestamp;
            $queue = new ResearchQueue();
            $queue->planet_id = $planet->getPlanetId();
            $queue->object_id = $object->id;
            $queue->object_level_target = $level + $levels;
            $queue->building = 1;
            $queue->time_start = $start;
            $queue->time_duration = $cost['duration'];
            $queue->time_end = $start + $cost['duration'];
            $queue->metal = $cost['price']->metal->get();
            $queue->crystal = $cost['price']->crystal->get();
            $queue->deuterium = $cost['price']->deuterium->get();
            $queue->save();
        });
    }

    /**
     * Research queue items of the player that are waiting or running, on any planet.
     */
    private function activeQueueCount(PlayerService $player): int
    {
        return $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->where([
                ['planets.user_id', $player->getId()],
                ['processed', 0],
                ['canceled', 0],
            ])
            ->count();
    }

    /**
     * Retrieve current research queue for a player.
     *
     * @param PlanetService $planet
     * @return ResearchQueueListViewModel
     * @throws Exception
     */
    public function retrieveQueue(PlanetService $planet): ResearchQueueListViewModel
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        // Fetch queue items from model
        $queue_items = $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
            ])
            ->select('research_queues.*')
            ->orderBy('research_queues.time_start', 'asc')
            ->orderBy('research_queues.id', 'asc')
            ->get();

        // Convert to ViewModel array
        $list = [];
        foreach ($queue_items as $item) {
            $object = ObjectService::getResearchObjectById($item->object_id);
            $planetService = $player->planets->getById($item['planet_id']);
            $time_countdown = $item->time_end - (int)Date::now()->timestamp;
            if ($time_countdown < 0) {
                $time_countdown = 0;
            }

            $viewModel = new ResearchQueueViewModel(
                $item['id'],
                $object,
                $time_countdown,
                $item['time_end'] - $item['time_start'],
                $planetService,
                $item['building'],
                $item['object_level_target'],
                (bool)($item['dm_halved'] ?? false),
            );

            $list[] = $viewModel;
        }

        return new ResearchQueueListViewModel($list, ResearchQueueListViewModel::maxItemsFor($player));
    }

    /**
     * Retrieve current research queue for a specific planet only (not all player planets).
     * Used by planet relocation to check if research is running on the planet being moved.
     *
     * @param PlanetService $planet
     * @return ResearchQueueListViewModel
     * @throws Exception
     */
    public function retrieveQueueForPlanet(PlanetService $planet): ResearchQueueListViewModel
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            throw new Exception('Planet has no owner.');
        }

        // Fetch queue items from model scoped to this specific planet.
        $queue_items = $this->model
            ->where([
                ['research_queues.planet_id', $planet->getPlanetId()],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
            ])
            ->orderBy('research_queues.time_start', 'asc')
            ->orderBy('research_queues.id', 'asc')
            ->get();

        // Convert to ViewModel array
        $list = [];
        foreach ($queue_items as $item) {
            $object = ObjectService::getResearchObjectById($item->object_id);
            $planetService = $player->planets->getById($item['planet_id']);
            $time_countdown = $item->time_end - (int)Date::now()->timestamp;
            if ($time_countdown < 0) {
                $time_countdown = 0;
            }

            $viewModel = new ResearchQueueViewModel(
                $item['id'],
                $object,
                $time_countdown,
                $item['time_end'] - $item['time_start'],
                $planetService,
                $item['building'],
                $item['object_level_target'],
                (bool)($item['dm_halved'] ?? false),
            );

            $list[] = $viewModel;
        }

        return new ResearchQueueListViewModel($list, ResearchQueueListViewModel::maxItemsFor($player));
    }

    /**
     * Get the amount of player active research queue items.
     *
     * @param PlayerService $player
     * @param int $tech_id
     * @return int
     */
    public function activeResearchQueueItemCount(PlayerService $player, int $tech_id = 0): int
    {
        // Fetch queue items from model
        return $this->model::query()
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
            ])
            ->when($tech_id, function ($q) use ($tech_id) {
                return $q->where('research_queues.object_id', '=', $tech_id);
            })
            ->count();
    }

    /**
     * Start researching the next item in the queue (if available).
     *
     * This actually starts the research process and deducts the resources
     * from the planet. If there are not enough resources the build attempt
     * will fail.
     *
     * @param PlayerService $player
     *
     * @param int $time_start
     *  Optional parameter to indicate when the new item should start, this
     *  is used for when a few research queue items are finished at the exact
     *  same time, e.g. when a user closes its session and logs back in
     *  after a while. The planet that pays is locked and brought to that moment first, so unsaved changes to it are
     *  lost. The caller holds the locks on the player's planets, and on the player after them.
     * @return void
     * @throws Exception
     */
    public function start(PlayerService $player, int $time_start = 0): void
    {
        $queue_items = $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['building', 0],
                ['processed', 0],
                ['canceled', 0],
            ])
            ->select('research_queues.*')
            ->orderBy('research_queues.id', 'asc')
            ->get();

        foreach ($queue_items as $queue_item) {
            $planet = $player->planets->getById($queue_item->planet_id);
            $object = ObjectService::getResearchObjectById($queue_item->object_id);

            // Only start the queue item if there are no other queue items researching
            // for this planet.
            $research_queue = $this->retrieveQueue($planet);
            $currently_researching = $research_queue->getCurrentlyBuildingFromQueue();

            if ($currently_researching !== null) {
                // There already is something else researching, don't start a new one.
                break;
            }

            // The planet pays with what it had when the research before this one ended.
            $planet->updateUntil($time_start ?: (int)Date::now()->timestamp);

            // See if the planet has enough resources for this research attempt.
            $price = ObjectService::getObjectPrice($object->machine_name, $planet);
            $research_time = $planet->getTechnologyResearchTime($object->machine_name);

            // Sanity check: check if the Research Lab is being upgraded
            if ($player->isBuildingObject('research_lab')) {
                // Error, cancel research queue item.
                $this->cancelItem($player, $queue_item->id, $queue_item->object_id);

                continue;
            }

            // Sanity check: check if the target level as stored in the database
            // is 1 higher than the current level. If not, then it means something
            // is wrong.
            $current_level = $player->getResearchLevel($object->machine_name);
            if ($queue_item->object_level_target !== ($current_level + 1)) {
                // Error, cancel research queue item.
                $this->cancelItem($player, $queue_item->id, $queue_item->object_id);

                continue;
            }

            // Sanity check: check if the researching requirements are still met. If not,
            // then cancel research request.
            if (!ObjectService::objectRequirementsWithLevelsMet($object->machine_name, $queue_item->object_level_target, $planet)) {
                $this->cancelItem($player, $queue_item->id, $queue_item->object_id);

                continue;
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
                // Insufficient resources so we cancel the research request.
                $this->cancelItem($player, $queue_item->id, $queue_item->object_id);
                continue;
            }

            $queue_item->time_duration = (int)$research_time;
            $queue_item->time_start = $order_start;
            $queue_item->time_end = $queue_item->time_start + $queue_item->time_duration;
            $queue_item->building = 1;
            $queue_item->metal = $price->metal->get();
            $queue_item->crystal = $price->crystal->get();
            $queue_item->deuterium = $price->deuterium->get();
            $queue_item->save();

            // If the calculated end time is lower than the current time,
            // we force that the planet is updated again which will grant
            // the research immediately without having to wait for a refresh.
            if ($queue_item->time_end < Date::now()->timestamp) {
                $player->updateResearchQueue();
            }

            // One research at a time: the ones behind it start when it is done.
            return;
        }
    }

    /**
     * Cancels an active research queue record.
     *
     * @param PlayerService $player
     * @param int $research_queue_id
     * @param int $research_id
     * @throws Exception
     */
    public function cancel(PlayerService $player, int $research_queue_id, int $research_id): void
    {
        DB::transaction(function () use ($player, $research_queue_id, $research_id): void {
            // The planets are locked before the player, as everywhere else: one gets the price back, and the next
            // research can be paid by another one.
            $player->lockPlanets();
            User::where('id', $player->getId())->lockForUpdate()->first();
            if ($this->cancelItem($player, $research_queue_id, $research_id)) {
                // Set the next queue item to start (if applicable)
                $this->start($player);
            }
        });
    }

    /**
     * Cancel a research queue record, without starting the next one.
     *
     * @param PlayerService $player
     * @param int $research_queue_id
     * @param int $research_id
     * @return bool Whether there was something to cancel.
     * @throws Exception
     */
    private function cancelItem(PlayerService $player, int $research_queue_id, int $research_id): bool
    {
        // Two requests cannot cancel, and pay back, the same research.
        ResearchQueue::where('id', $research_queue_id)->lockForUpdate()->first();

        $queue_item = $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['research_queues.id', $research_queue_id],
                ['object_id', $research_id],
                ['processed', 0],
                ['canceled', 0],
            ])
            ->select('research_queues.*')
            ->first();

        // If object is found: add canceled flag.
        if ($queue_item) {
            // Typecast to a new object to avoid issues with the model.
            $queue_item = $queue_item instanceof ResearchQueue ? $queue_item : new ResearchQueue($queue_item->getAttributes());
            $planet = $player->planets->getById($queue_item->planet_id);

            // Gets all research queue records of this target level and all that
            // come after it. So e.g. if user cancels build order for metal mine
            // level 5 then any other already queued build orders for lvl 6,7,8 etc.
            // will also be canceled. Same applies to research requirements,
            // if user cancels research order for Energy Technology which is requirement
            // for Impulse Drive then Impulse Drive will also be canceled.

            // Give back resources if the current entry was already building.
            if ($queue_item->building === 1) {
                $planet->refundResources(new Resources($queue_item->metal, $queue_item->crystal, $queue_item->deuterium, 0));
            }

            // Add canceled flag to the main entry.
            $queue_item->building = 0;
            $queue_item->canceled = 1;

            $queue_item->save();

            $this->cancelItemMissingRequirements($player, $planet);

            $build_queue = resolve(BuildingQueueService::class);
            $build_queue->cancelItemMissingRequirements($planet);
        }

        return $queue_item !== null;
    }

    /**
     * Get is object in research queue
     *
     * @param PlayerService $player
     * @param string $machine_name
     * @param int $level
     * @return bool
     */
    public function objectInResearchQueue(PlayerService $player, string $machine_name, int $level): bool
    {
        // Fetch queue items from model
        $queue_items =  $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['research_queues.canceled', 0],
                ['research_queues.processed', 0],
            ])
            ->select('research_queues.*')
            ->orderBy('research_queues.time_start', 'asc')
            ->orderBy('research_queues.id', 'asc')
            ->get();

        foreach ($queue_items as $item) {
            $object = ObjectService::getObjectById($item->object_id);

            // The research underway can bring several levels ("+5"), a waiting one only its own.
            if ($object->machine_name === $machine_name && ($item->object_level_target === $level || ($item->building === 1 && $item->object_level_target > $level))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cancel first research queue item missing requirements.
     * This function will be called recursively when it cancels the item.
     *
     * @return void
     */
    public function cancelItemMissingRequirements(PlayerService $player, PlanetService $planet): void
    {
        // Research underway met its requirements when it started, and is only canceled by the player.
        $research_queue_items = $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->join('users', 'planets.user_id', '=', 'users.id')
            ->where([
                ['users.id', $player->getId()],
                ['research_queues.processed', 0],
                ['research_queues.canceled', 0],
                ['research_queues.building', 0],
            ])
            ->select('research_queues.*')
            ->orderBy('research_queues.time_start', 'asc')
            ->orderBy('research_queues.id', 'asc')
            ->get();

        foreach ($research_queue_items as $research_queue_item) {
            $object = ObjectService::getObjectById($research_queue_item->object_id);
            // Research can wait on another planet than the one something was canceled on.
            $research_planet = $research_queue_item->planet_id === $planet->getPlanetId() ? $planet : $player->planets->getById($research_queue_item->planet_id);

            if (!ObjectService::objectRequirementsMetWithQueue($object->machine_name, $research_queue_item->object_level_target, $research_planet)) {
                $this->cancelItem($player, $research_queue_item->id, $object->id);
                break;
            }
        }
    }

    /**
     * Get a queue item by ID and user ID.
     *
     * @param int $queueItemId The queue item ID
     * @param int $userId The user ID
     * @return ResearchQueue|null The queue item or null if not found
     */
    public function getQueueItemById(int $queueItemId, int $userId): ResearchQueue|null
    {
        return $this->model
            ->join('planets', 'research_queues.planet_id', '=', 'planets.id')
            ->where('research_queues.id', $queueItemId)
            ->where('planets.user_id', $userId)
            ->where('research_queues.processed', 0)
            ->where('research_queues.canceled', 0)
            ->select('research_queues.*')
            ->first();
    }

    /**
     * Update the time_end field of a queue item.
     *
     * @param int $queueItemId The queue item ID
     * @param int $userId The user ID
     * @param int $newTimeEnd The new time_end value (Unix timestamp)
     * @return void
     */
    public function updateTimeEnd(int $queueItemId, int $userId, int $newTimeEnd): void
    {
        ResearchQueue::where('id', $queueItemId)->update(['time_end' => $newTimeEnd]);
    }
}
