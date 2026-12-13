<?php

namespace OGame\Enums;

/**
 * Enum that represents how a fight counts for honour points, seen from one side.
 */
enum HonourFightType: string
{
    case honourable = 'honourable';
    case dishonourable = 'dishonourable';
    case neutral = 'neutral';
}
