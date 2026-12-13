<?php

namespace OGame\Enums;

/**
 * The two lifeform queues of a planet. Each runs in parallel to the normal queues and to the other one.
 */
enum LifeformQueueKind: int
{
    case Building = 1;
    case Research = 2;
}
