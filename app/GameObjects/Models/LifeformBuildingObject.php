<?php

namespace OGame\GameObjects\Models;

use OGame\GameObjects\Models\Abstracts\LifeformObject;
use OGame\GameObjects\Models\Calculations\ExactLevelFormula;
use OGame\GameObjects\Models\Enums\GameObjectType;

/**
 * A lifeform building: per planet, own build queue parallel to the normal building queue, no planet fields.
 */
class LifeformBuildingObject extends LifeformObject
{
    public GameObjectType $type = GameObjectType::LifeformBuilding;

    /**
     * Energy use of the building: floor(energyUseBase * level * energyUseFactor^level). Null when not known.
     */
    public int|null $energyUseBase = null;

    public float $energyUseFactor = 1;

    /**
     * Confidence label of the energy use values.
     */
    public string $energyUseConfidence = 'unverified';

    /**
     * Energy needed to build (not consumed), per level base * factor^(level - 1) * level. Only the four food
     * buildings list it. Stored as data, not enforced. Confidence: unverified (public ogame-go tables).
     */
    public int $buildEnergyBase = 0;

    public float $buildEnergyFactor = 1;

    /**
     * Building requirements as lifeform object id => level, from the public ogame-go tables. Stored as data and
     * not enforced (sandbox; population is not modelled). Confidence: unverified.
     *
     * @var array<int, int>
     */
    public array $lifeformRequirements = [];

    /**
     * Energy this building uses at the given level, or null when the live value is not known.
     *
     * @param int $level
     * @return int|null
     */
    public function getEnergyConsumption(int $level): int|null
    {
        if ($this->energyUseBase === null) {
            return null;
        }

        return (int)ExactLevelFormula::floorBaseTimesPower($this->energyUseBase, $this->energyUseFactor, $level, $level);
    }

    /**
     * Energy needed to start building the given level (not consumed).
     *
     * @param int $level
     * @return int
     */
    public function getBuildEnergy(int $level): int
    {
        if ($level <= 0) {
            return 0;
        }

        return (int)ExactLevelFormula::floorBaseTimesPower($this->buildEnergyBase, $this->buildEnergyFactor, $level - 1, $level);
    }
}
