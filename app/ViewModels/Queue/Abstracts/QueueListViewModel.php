<?php

namespace OGame\ViewModels\Queue\Abstracts;

use OGame\Services\PlayerService;

class QueueListViewModel
{
    /**
     * Queue length with the Commander: 1 being built + 4 waiting.
     */
    public const int MAX_ITEMS_WITH_COMMANDER = 5;

    /**
     * Queue length without the Commander: only the item being built, nothing can wait (the build queue is a
     * Commander benefit).
     */
    public const int MAX_ITEMS_WITHOUT_COMMANDER = 1;

    /**
     * Constructor.
     *
     * @param array<QueueViewModel> $queue
     */
    public function __construct(
        /**
         * List of queue items.
         */
        public array $queue,
        /**
         * Most items the queue may hold.
         */
        public int $maxItems = self::MAX_ITEMS_WITH_COMMANDER,
    ) {
    }

    /**
     * Get amount of items in the queue.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->queue);
    }

    /**
     * Whether no more items can be added.
     */
    /**
     * Queue length for a player: 5 with the Commander, otherwise 1.
     */
    public static function maxItemsFor(PlayerService|null $player): int
    {
        return $player !== null && $player->hasCommander() ? self::MAX_ITEMS_WITH_COMMANDER : self::MAX_ITEMS_WITHOUT_COMMANDER;
    }

    public function isQueueFull(): bool
    {
        return count($this->queue) >= $this->maxItems;
    }
}
