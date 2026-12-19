<?php

namespace Modules\Lifeform\GameConstants;

/**
 * Lifeform discovery missions (live mission 18): an Exploration Ship sent from the galaxy view to a position 1–15.
 *
 * Live: needs Intergalactic Envoys (level 1 on any planet); costs 5,000 metal, 1,000 crystal and 500 deuterium and a
 * fleet slot; 50 missions a day that accumulate; a position can be explored once a week; outcomes are nothing,
 * artefacts, a lifeform (a new species, or XP for a known one) or the ship lost. Artefacts stop at the cap, but a
 * single find can pass it. Lifeform level L to L+1 needs 900 × (L+1) XP.
 *
 * From players' measurements (one detailed community guide, not official): the outcome chances, the artefact sizes
 * and amounts, the XP of 1,000–10,000 and the ship's speed (10,000 + 2,000 per Impulse Drive level; Intergalactic
 * Envoys shorten the flight). Assumed: the counter's 50 a day run from the account's creation; the ship flies back
 * after its find (not when lost) and is used up; discovery bonus missions of Artefact Shop events are not built.
 */
final class DiscoveryConstants
{
    public const int MISSION_TYPE = 18;

    /** Intergalactic Envoys (Human research). */
    public const int ENVOYS_ID = 11201;

    /** @var array{metal: int, crystal: int, deuterium: int} */
    public const array COST = ['metal' => 5000, 'crystal' => 1000, 'deuterium' => 500];

    public const int MISSIONS_PER_DAY = 50;

    public const int POSITION_COOLDOWN = 7 * 86400;

    public const int BASE_SPEED = 10000;

    public const int SPEED_PER_IMPULSE_LEVEL = 2000;

    /**
     * Outcome weights (percent).
     *
     * @var array<string, float>
     */
    public const array OUTCOMES = ['nothing' => 60, 'artefacts' => 25, 'lifeform' => 10, 'lost' => 5];

    /**
     * Artefact find sizes: weight (percent) and amount range.
     *
     * @var array<string, array{weight: float, min: int, max: int}>
     */
    public const array ARTEFACT_SIZES = [
        'small' => ['weight' => 79.5, 'min' => 1, 'max' => 19],
        'medium' => ['weight' => 20, 'min' => 19, 'max' => 181],
        'large' => ['weight' => 0.5, 'min' => 181, 'max' => 1819],
    ];

    public const int XP_MIN = 1000;

    public const int XP_MAX = 10000;
}
