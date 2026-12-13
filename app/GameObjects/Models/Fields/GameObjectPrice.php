<?php

namespace OGame\GameObjects\Models\Fields;

use OGame\Models\Resources;

class GameObjectPrice
{
    public Resources $resources;

    /**
     * @param float|null $energyFactor Per-level factor of the energy cost. Null means the energy cost uses $factor.
     */
    public function __construct(int $metal, int $crystal, int $deuterium, int $energy, public float $factor = 1, public bool $roundNearest100 = false, public float|null $energyFactor = null)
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
}
