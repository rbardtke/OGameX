<?php

namespace OGame\GameMissions\Models;

use OGame\Enums\HonourFightType;

/**
 * Honour points awarded for one fight.
 *
 * @package OGame\GameMissions\Models
 */
class BattleHonour
{
    /**
     * @param HonourFightType $attackerFightType How the fight counts for the attackers.
     * @param int $attackerPoints Honour of the whole attacking side (negative when it loses honour).
     * @param int $defenderPoints Honour of the whole defending side (never negative).
     * @param array<int, int> $playerPoints Honour change per player id.
     */
    public function __construct(
        public HonourFightType $attackerFightType,
        public int $attackerPoints,
        public int $defenderPoints,
        public array $playerPoints,
    ) {
    }
}
