<?php

namespace OGame\GameObjects\Models\Fields;

use OGame\GameObjects\Models\Calculations\ExactLevelFormula;
use OGame\Models\Resources;

class GameObjectPrice
{
    public Resources $resources;

    /**
     * @param float|null $energyFactor Per-level factor of the energy cost. Null means the energy cost uses $factor.
     * @param bool $timesLevel Lifeform buildings and research: each level costs base * factor^(level - 1) * level.
     */
    public function __construct(int $metal, int $crystal, int $deuterium, int $energy, public float $factor = 1, public bool $roundNearest100 = false, public float|null $energyFactor = null, public bool $timesLevel = false)
    {
        $resources = new Resources($metal, $crystal, $deuterium, $energy);
        $this->resources = $resources;
    }

    /**
     * Per-level factor applied to the energy cost.
     */
    public function getEnergyFactor(): float
    {
        return $this->energyFactor ?? $this->factor;
    }

    /**
     * Price of one specific level of a leveled object (building, station or research), as the player pays it.
     *
     * Each resource is `base * factor^(level - 1)`, floored per level; objects flagged with
     * roundNearest100 (Astrophysics) are then rounded to the nearest 100. Objects flagged with timesLevel
     * (lifeform buildings and research) cost `base * factor^(level - 1) * level`, floored exactly per level.
     * This is the single per-level price formula: cumulative costs sum the result of this method level by level.
     *
     * @param int $level
     * @return Resources
     */
    public function forLevel(int $level): Resources
    {
        if ($level <= 0) {
            return new Resources(0, 0, 0, 0);
        }

        if ($this->timesLevel) {
            // Live OGame lifeform cost: base * factor^(L-1) * L per resource, rounded down (public MIT-licensed
            // ogame-go library). Evaluated exactly so that exact integers are not floored
            // to one below.
            return new Resources(
                ExactLevelFormula::floorBaseTimesPower((int)$this->resources->metal->get(), $this->factor, $level - 1, $level),
                ExactLevelFormula::floorBaseTimesPower((int)$this->resources->crystal->get(), $this->factor, $level - 1, $level),
                ExactLevelFormula::floorBaseTimesPower((int)$this->resources->deuterium->get(), $this->factor, $level - 1, $level),
                ExactLevelFormula::floorBaseTimesPower((int)$this->resources->energy->get(), $this->getEnergyFactor(), $level - 1, $level),
            );
        }

        $multiplier = $this->factor ** ($level - 1);

        $metal = floor($this->resources->metal->get() * $multiplier);
        $crystal = floor($this->resources->crystal->get() * $multiplier);
        $deuterium = floor($this->resources->deuterium->get() * $multiplier);
        $energy = floor($this->resources->energy->get() * ($this->getEnergyFactor() ** ($level - 1)));

        if ($this->roundNearest100) {
            $metal = round($metal / 100) * 100;
            $crystal = round($crystal / 100) * 100;
            $deuterium = round($deuterium / 100) * 100;
        }

        return new Resources($metal, $crystal, $deuterium, $energy);
    }
}
