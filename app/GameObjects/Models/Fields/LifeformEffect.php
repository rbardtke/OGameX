<?php

namespace OGame\GameObjects\Models\Fields;

use OGame\GameObjects\Models\Enums\LifeformEffectType;

/**
 * One effect of a lifeform building or research, as data.
 *
 * Values are fractions per level (0.02 = 2% per level). Confidence labels follow docs/live-parity.md:
 * live, serverData, GF, wiki, sim, community, 3rd-party, players, unverified.
 */
class LifeformEffect
{
    /**
     * @param LifeformEffectType $type
     * @param float|null $perLevel Effect per level as a fraction; null when the live value is not known.
     * @param string $confidence Confidence label of the per-level value.
     * @param array<int> $targets Object ids (buildings, research, ships) or character class values the effect is
     *  limited to; empty means every applicable object.
     * @param float|null $max Cap of the summed effect as a fraction; null when no cap is known.
     * @param int $fromLevel Level from which the effect applies (below it the effect is 0; from it on, every level
     *  counts, e.g. perLevel * level).
     */
    public function __construct(
        public LifeformEffectType $type,
        public float|null $perLevel,
        public string $confidence,
        public array $targets = [],
        public float|null $max = null,
        public int $fromLevel = 1,
    ) {
    }

    /**
     * Raw effect of the given level (before XP, tech boost and caps), as a fraction.
     *
     * @param int $level
     * @return float
     */
    public function valueAtLevel(int $level): float
    {
        if ($this->perLevel === null || $level < $this->fromLevel) {
            return 0.0;
        }

        return $this->perLevel * $level;
    }

    /**
     * Whether this effect applies to a target: null asks for every effect of the type; effects without targets
     * apply to every object.
     *
     * @param int|null $target
     * @return bool
     */
    public function appliesTo(int|null $target): bool
    {
        return $target === null || $this->targets === [] || in_array($target, $this->targets, true);
    }
}
