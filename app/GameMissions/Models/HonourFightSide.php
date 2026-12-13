<?php

namespace OGame\GameMissions\Models;

/**
 * One side of a fight as the honour classification sees it.
 *
 * For an ACS fight the military points of all players on the side are summed. Bandit, inactive
 * and alliance status are those of the side's lead player (the initiator or the planet owner).
 *
 * @package OGame\GameMissions\Models
 */
class HonourFightSide
{
    /**
     * @param array<int, int> $playerIds All players fighting on this side.
     * @param int $leadPlayerId The initiator (attackers) or the planet owner (defenders).
     * @param int $militaryPoints Sum of the military points of all players on this side.
     * @param int $militaryRank Best (lowest) military rank on this side, 0 when nobody is ranked.
     * @param bool $bandit Whether the lead player holds a Bandit rank.
     * @param bool $inactive Whether the lead player is inactive.
     * @param int|null $allianceId The lead player's alliance.
     */
    public function __construct(
        public array $playerIds,
        public int $leadPlayerId,
        public int $militaryPoints,
        public int $militaryRank,
        public bool $bandit,
        public bool $inactive,
        public int|null $allianceId,
    ) {
    }
}
