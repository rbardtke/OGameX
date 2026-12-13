<?php

namespace OGame\GameObjects\Models;

use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Abstracts\LifeformObject;
use OGame\GameObjects\Models\Enums\GameObjectType;

/**
 * A lifeform research: researched on a planet in one of its 18 research slots, own queue per planet.
 */
class LifeformResearchObject extends LifeformObject
{
    public GameObjectType $type = GameObjectType::LifeformResearch;

    /**
     * Research slot (1-18) this research can be placed in.
     */
    public function getSlot(): int
    {
        return LifeformSpecies::slotOfResearchId($this->id);
    }

    /**
     * Research tier (1-3) of this research.
     */
    public function getTier(): int
    {
        return LifeformSpecies::tierOfSlot($this->getSlot());
    }
}
