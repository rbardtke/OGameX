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
     * A cost reduction (lifeform discounts, fraction 0..1) is taken off the unrounded cost before rounding down:
     * `floor(raw * (1 - reduction))` (3rd-party rule, as ogame-go does for lifeform research). It applies to
     * metal, crystal and deuterium, not to energy.
     *
     * @param int $level
     * @param float $reduction
     * @return Resources
     */
    public function forLevel(int $level, float $reduction = 0.0): Resources
    {
        if ($level <= 0) {
            return new Resources(0, 0, 0, 0);
        }

        if ($reduction > 0) {
            return $this->forLevelReduced($level, $reduction);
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

    /**
     * Price of one level with a cost reduction taken off the unrounded cost (see forLevel()), evaluated exactly.
     *
     * @param int $level
     * @param float $reduction
     * @return Resources
     */
    private function forLevelReduced(int $level, float $reduction): Resources
    {
        $scale = 1 - min(1.0, $reduction);
        $multiplier = $this->timesLevel ? $level : 1;

        $reduced = [];
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            $base = (int)$this->resources->{$resource}->get();
            if ($this->roundNearest100) {
                $reduced[$resource] = round($base * $this->factor ** ($level - 1) * $scale / 100) * 100;
            } else {
                $reduced[$resource] = ExactLevelFormula::floorBaseTimesPowerScaled($base, $this->factor, $level - 1, $multiplier, $scale);
            }
        }

        $energy = $this->forLevel($level)->energy->get();

        return new Resources($reduced['metal'], $reduced['crystal'], $reduced['deuterium'], $energy);
    }
}
