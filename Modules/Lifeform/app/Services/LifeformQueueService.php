<?php

namespace Modules\Lifeform\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Lifeform\GameMessages\LifeformQueueCanceled;
use Modules\Lifeform\Models\LifeformQueue;
use OGame\Enums\LifeformQueueKind;
use OGame\GameObjects\Models\LifeformResearchObject;
use OGame\Models\Resources;
use OGame\Services\MessageService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use RuntimeException;

/**
 * The two lifeform queues of a planet (lifeform buildings and lifeform research).
 *
 * Each queue runs in parallel to the normal building and research queues and to the other lifeform queue; one item
 * per queue is in progress at a time. Resources are paid when an item starts and refunded in full when a running
 * item is cancelled.
 *
 * Concurrency: user actions (add, cancel) lock the planet row; finished items are processed from
 * PlanetService::update(), which already holds that lock.
 *
 * @package OGame\Services
 */
class LifeformQueueService
{
    /**
     * Max items per lifeform queue (1 in progress + 4 waiting), as the normal building queue.
     */
    public const MAX_ITEMS = 5;

    public function __construct(private LifeformService $lifeformService)
    {
    }

    /**
     * Queue kind an object id belongs to.
     *
     * @param int $object_id
     * @return LifeformQueueKind
     */
    public static function kindOfObject(int $object_id): LifeformQueueKind
    {
        return ObjectService::getLifeformObjectById($object_id) instanceof LifeformResearchObject
            ? LifeformQueueKind::Research
            : LifeformQueueKind::Building;
    }

    /**
     * Active (in progress and waiting) items of one lifeform queue, in queue order.
     *
     * @param PlanetService $planet
     * @param LifeformQueueKind $kind
     * @return Collection<int, LifeformQueue>
     */
    public function retrieveQueueItems(PlanetService $planet, LifeformQueueKind $kind): Collection
    {
        return LifeformQueue::where([
            ['planet_id', $planet->getPlanetId()],
            ['kind', $kind->value],
            ['processed', 0],
            ['canceled', 0],
        ])
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * The item in progress in one lifeform queue, if any.
     *
     * @param PlanetService $planet
     * @param LifeformQueueKind $kind
     * @return LifeformQueue|null
     */
    public function getCurrentItem(PlanetService $planet, LifeformQueueKind $kind): LifeformQueue|null
    {
        return LifeformQueue::where([
            ['planet_id', $planet->getPlanetId()],
            ['kind', $kind->value],
            ['building', 1],
            ['processed', 0],
            ['canceled', 0],
        ])->first();
    }

    /**
     * Add one level of a lifeform building or research to the matching queue of the planet.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @return void
     * @throws Exception When the object cannot be queued (message is user facing).
     */
    public function add(PlanetService $planet, int $object_id): void
    {
        $object = ObjectService::getLifeformObjectById($object_id);
        $kind = self::kindOfObject($object_id);

        DB::transaction(function () use ($planet, $object, $kind) {
            $this->lifeformService->lockPlanet($planet);

            $error = $this->lifeformService->getQueueError($planet, $object);
            if ($error !== null) {
                throw new Exception($error);
            }

            $queueItems = $this->retrieveQueueItems($planet, $kind);
            if ($queueItems->count() >= self::MAX_ITEMS) {
                throw new Exception(__('t_lifeforms.error.queue_full'));
            }

            // Level the object will have once everything already queued for it is done.
            $level = $planet->getLifeformLevel($object->id);
            foreach ($queueItems as $item) {
                if ($item->object_id === $object->id) {
                    $level = max($level, $item->object_level_target);
                }
            }

            // An item that starts at once must be paid now (later items are paid when they start).
            if ($queueItems->count() === 0 && !$planet->hasResources($this->lifeformService->getPrice($planet, $object->id, $level + 1))) {
                throw new Exception(__('t_lifeforms.error.not_enough_resources'));
            }

            $queueItem = new LifeformQueue();
            $queueItem->planet_id = $planet->getPlanetId();
            $queueItem->kind = $kind;
            $queueItem->object_id = $object->id;
            $queueItem->object_level_target = $level + 1;
            $queueItem->save();

            $this->start($planet, $kind);
        });
    }

    /**
     * Levels the "+10" button on a lifeform building tile adds in one go (lifeform research has "+5").
     */
    public const int MULTI_BUILD_LEVELS = 10;

    /**
     * Levels the "+5" button on a lifeform research tile researches in one go.
     */
    public const int SMALL_MULTI_LEVELS = 5;

    /**
     * The summed price and construction or research time of the next $levels levels of a lifeform building or
     * research.
     *
     * @return array{price: Resources, duration: int}
     */
    public function getLevelsCost(PlanetService $planet, int $object_id, int $levels): array
    {
        $level = $planet->getLifeformLevel($object_id);
        $price = new Resources(0, 0, 0, 0);
        $duration = 0;
        for ($target = $level + 1; $target <= $level + $levels; $target++) {
            $price->add($this->lifeformService->getPrice($planet, $object_id, $target));
            $duration += self::kindOfObject($object_id) === LifeformQueueKind::Building
                ? $this->lifeformService->getBuildingConstructionTime($planet, $object_id, $target)
                : $this->lifeformService->getResearchTime($planet, $object_id, $target);
        }

        return ['price' => $price, 'duration' => $duration];
    }

    /**
     * How many of the next levels (up to $max) of a lifeform building or research the planet can pay together.
     */
    public function affordableLevels(PlanetService $planet, int $object_id, int $max): int
    {
        $level = $planet->getLifeformLevel($object_id);
        $price = new Resources(0, 0, 0, 0);
        for ($levels = 1; $levels <= $max; $levels++) {
            $price->add($this->lifeformService->getPrice($planet, $object_id, $level + $levels));
            if (!$planet->hasResources($price)) {
                return $levels - 1;
            }
        }

        return $max;
    }

    /**
     * Builds or researches up to $levels levels of a lifeform building or research at once (the "+5" and "+10"
     * buttons), as many as the planet can pay: one queue entry that pays them up front and raises the level after
     * their summed time. Needs an empty queue of its kind.
     *
     * @throws Exception When it cannot be built (message is user facing).
     */
    public function addLevels(PlanetService $planet, int $object_id, int $levels): void
    {
        $object = ObjectService::getLifeformObjectById($object_id);
        $kind = self::kindOfObject($object_id);

        DB::transaction(function () use ($planet, $object, $levels, $kind) {
            $this->lifeformService->lockPlanet($planet);

            $error = $this->lifeformService->getQueueError($planet, $object);
            if ($error !== null) {
                throw new Exception($error);
            }
            if ($this->retrieveQueueItems($planet, $kind)->count() > 0) {
                throw new Exception(__('t_lifeforms.error.queue_full'));
            }

            // As many levels as the planet can pay, up to $levels.
            $levels = $this->affordableLevels($planet, $object->id, $levels);
            if ($levels === 0) {
                throw new Exception(__('t_lifeforms.error.not_enough_resources'));
            }
            $cost = $this->getLevelsCost($planet, $object->id, $levels);
            try {
                $planet->deductResources($cost['price']);
            } catch (RuntimeException) {
                throw new Exception(__('t_lifeforms.error.not_enough_resources'));
            }

            $start = (int)Date::now()->timestamp;
            $item = new LifeformQueue();
            $item->planet_id = $planet->getPlanetId();
            $item->kind = $kind;
            $item->object_id = $object->id;
            $item->object_level_target = $planet->getLifeformLevel($object->id) + $levels;
            $item->time_duration = $cost['duration'];
            $item->time_start = $start;
            $item->time_end = $start + $cost['duration'];
            $item->building = 1;
            $item->metal = $cost['price']->metal->get();
            $item->crystal = $cost['price']->crystal->get();
            $item->deuterium = $cost['price']->deuterium->get();
            $item->save();
        });
    }

    /**
     * Start the next waiting item of a lifeform queue if nothing is in progress there.
     *
     * Items that can no longer be built (wrong target level, species or slot changed, not enough resources)
     * are cancelled, as the normal building queue does.
     *
     * @param PlanetService $planet
     * @param LifeformQueueKind $kind
     * @param int $time_start Start time for the item (end time of the previous item when processing a backlog). The
     *  planet must be saved with the resources of that moment.
     * @return void
     */
    public function start(PlanetService $planet, LifeformQueueKind $kind, int $time_start = 0): void
    {
        if ($this->getCurrentItem($planet, $kind) !== null) {
            return;
        }

        $waiting = LifeformQueue::where([
            ['planet_id', $planet->getPlanetId()],
            ['kind', $kind->value],
            ['building', 0],
            ['processed', 0],
            ['canceled', 0],
        ])
            ->orderBy('id', 'asc')
            ->get();

        foreach ($waiting as $item) {
            $object = ObjectService::getLifeformObjectById($item->object_id);

            if ($item->object_level_target !== $planet->getLifeformLevel($object->id) + 1) {
                $this->markCanceled($item);
                continue;
            }

            $error = $this->lifeformService->getQueueError($planet, $object);
            if ($error !== null) {
                $this->markCanceled($item);
                $this->reportCanceled($planet, $item, $error);
                continue;
            }

            $price = $this->lifeformService->getPrice($planet, $object->id, $item->object_level_target);
            $duration = $kind === LifeformQueueKind::Building
                ? $this->lifeformService->getBuildingConstructionTime($planet, $object->id, $item->object_level_target)
                : $this->lifeformService->getResearchTime($planet, $object->id, $item->object_level_target);

            $start = $time_start === 0 ? (int)Date::now()->timestamp : $time_start;

            try {
                if (!$planet->couldPayAt($price, $start)) {
                    throw new RuntimeException('Planet did not have enough resources.');
                }
                $planet->deductResources($price);
            } catch (RuntimeException $e) {
                // Not enough resources: cancel, as the normal building queue does, and tell the player why.
                $this->markCanceled($item);
                $this->reportCanceled($planet, $item, __('t_lifeforms.error.not_enough_resources'));
                continue;
            }

            $item->time_duration = $duration;
            $item->time_start = $start;
            $item->time_end = $start + $duration;
            $item->building = 1;
            $item->metal = $price->metal->get();
            $item->crystal = $price->crystal->get();
            $item->deuterium = $price->deuterium->get();
            $item->save();

            return;
        }
    }

    /**
     * Cancel a lifeform queue item of the planet. A running item is refunded in full; waiting items of the same
     * object with a higher target level are cancelled with it.
     *
     * @param PlanetService $planet
     * @param int $queue_id
     * @return void
     */
    public function cancel(PlanetService $planet, int $queue_id): void
    {
        DB::transaction(function () use ($planet, $queue_id) {
            $this->lifeformService->lockPlanet($planet);

            $item = LifeformQueue::where([
                ['id', $queue_id],
                ['planet_id', $planet->getPlanetId()],
                ['processed', 0],
                ['canceled', 0],
            ])->first();

            if ($item === null) {
                return;
            }

            $this->cancelItem($planet, $item);

            LifeformQueue::where([
                ['planet_id', $planet->getPlanetId()],
                ['kind', $item->kind->value],
                ['object_id', $item->object_id],
                ['object_level_target', '>', $item->object_level_target],
                ['processed', 0],
                ['canceled', 0],
            ])->update(['canceled' => 1]);

            $this->start($planet, $item->kind);
        });
    }

    /**
     * Cancel every lifeform queue item of the planet (both queues), refunding running items. Used when the
     * planet switches species. Expects the caller to hold the planet lock.
     *
     * @param PlanetService $planet
     * @return void
     */
    public function cancelAll(PlanetService $planet): void
    {
        $items = LifeformQueue::where([
            ['planet_id', $planet->getPlanetId()],
            ['processed', 0],
            ['canceled', 0],
        ])->get();

        foreach ($items as $item) {
            $this->cancelItem($planet, $item);
        }
    }

    /**
     * Complete every finished lifeform queue item of the planet in order of end time and start the next items.
     * Called from PlanetService::update() and updateUntil() inside their planet lock.
     *
     * @param PlanetService $planet
     * @return void
     */
    public function processFinished(PlanetService $planet): void
    {
        $now = $planet->getUpdateTime();

        while (true) {
            $item = LifeformQueue::where([
                ['planet_id', $planet->getPlanetId()],
                ['building', 1],
                ['processed', 0],
                ['canceled', 0],
                ['time_end', '<=', $now],
            ])
                ->orderBy('time_end', 'asc')
                ->orderBy('id', 'asc')
                ->first();

            if ($item === null) {
                return;
            }

            // Resources up to the moment the item finished, at the production before it, and the buildings that ended
            // (and started) before that moment.
            $planet->updateBuildingsUntil($item->time_end);

            $item->processed = 1;
            $item->save();

            $planet->setLifeformLevel($item->object_id, $item->object_level_target);

            // Production and energy from the new level count from its end time on: on this planet (lifeform
            // buildings, and research, which also acts here) and, for empire-wide effects, on the other planets. An
            // officer or booster that ended since then still counts, unless the planet was already further.
            $planet->updateResourceProductionStatsAt(max((int)$item->time_end, $planet->getLastUpdateTime()));
            $player = $planet->getPlayer();
            if ($player !== null && $this->lifeformService->affectsEmpireProduction(ObjectService::getLifeformObjectById($item->object_id))) {
                $this->lifeformService->refreshEmpireProduction($player, $item->time_end, $planet->getPlanetId());
            }

            // The next item is paid in the database, so what was produced until now has to be there.
            $planet->save();
            $this->start($planet, $item->kind, $item->time_end);
        }
    }

    /**
     * Cancel one item, refunding it when it was in progress.
     *
     * @param PlanetService $planet
     * @param LifeformQueue $item
     * @return void
     */
    private function cancelItem(PlanetService $planet, LifeformQueue $item): void
    {
        if ($item->building === 1) {
            $planet->addResources(new Resources($item->metal, $item->crystal, $item->deuterium, 0));
        }

        $this->markCanceled($item);
    }

    /**
     * @param LifeformQueue $item
     * @return void
     */
    /**
     * Message the player that a queued item could not be started.
     *
     * @param PlanetService $planet
     * @param LifeformQueue $item
     * @param string $reason
     * @return void
     */
    private function reportCanceled(PlanetService $planet, LifeformQueue $item, string $reason): void
    {
        $player = $planet->getPlayer();
        if ($player === null) {
            return;
        }

        resolve(MessageService::class)->sendSystemMessageToPlayer($player, LifeformQueueCanceled::class, [
            'object' => ObjectService::getLifeformObjectById($item->object_id)->title,
            'level' => (string)$item->object_level_target,
            'planet' => $planet->getPlanetName() . ' [' . $planet->getPlanetCoordinates()->asString() . ']',
            'reason' => $reason,
        ]);
    }

    private function markCanceled(LifeformQueue $item): void
    {
        $item->building = 0;
        $item->canceled = 1;
        $item->save();
    }
}
