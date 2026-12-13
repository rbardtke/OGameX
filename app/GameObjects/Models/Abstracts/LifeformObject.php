<?php

namespace OGame\GameObjects\Models\Abstracts;

use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\Fields\LifeformEffect;

/**
 * Base class of lifeform buildings and lifeform research.
 *
 * Lifeform objects are kept out of ObjectService::getObjects(): their levels live in planet_lifeform_levels, not in
 * planet or user_tech columns. Look them up through LifeformObjects / ObjectService::getLifeformObjectById().
 */
abstract class LifeformObject extends GameObject
{
    public LifeformSpecies $species;

    /**
     * Base seconds of the time formula `level * timeBase * timeFactor^level / ...`.
     */
    public float $timeBase;

    /**
     * Per-level factor of the time formula.
     */
    public float $timeFactor;

    /**
     * Effects of this object, as data for the production, energy, cost, time and fleet hooks.
     *
     * @var array<LifeformEffect>
     */
    public array $effects = [];

    /**
     * Lifeform objects use no planet fields.
     *
     * @var bool
     */
    public bool $consumesPlanetField = false;

    /**
     * Effects of the given type.
     *
     * @param LifeformEffectType $type
     * @return array<LifeformEffect>
     */
    public function getEffects(LifeformEffectType $type): array
    {
        return array_values(array_filter($this->effects, fn (LifeformEffect $effect) => $effect->type === $type));
    }

    /**
     * Base seconds of level $level before any divisor: level * timeBase * timeFactor^level.
     *
     * @param int $level
     * @return float
     */
    public function getBaseSeconds(int $level): float
    {
        return $level * $this->timeBase * $this->timeFactor ** $level;
    }
}
