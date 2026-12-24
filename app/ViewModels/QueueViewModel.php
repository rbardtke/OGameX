<?php

namespace OGame\ViewModels;

use OGame\GameObjects\Models\Abstracts\GameObject;

abstract class QueueViewModel
{
    public GameObject $object;
    public int $current_level;
    /** The level a new order brings: the one after everything in the queue. */
    public int $next_level = 1;
    /** The level the order underway brings. */
    public ?int $target_level = null;
    public bool $requirements_met;
    public int $count;
    public bool $enough_resources;
    public bool $currently_building;
    public int $bonus_level = 0;
}
