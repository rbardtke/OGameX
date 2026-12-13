<?php

namespace OGame\GameObjects\Services\Properties;

use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Services\Properties\Abstracts\ObjectPropertyService;
use OGame\Services\AllianceClassService;
use OGame\Services\CharacterClassService;
use OGame\Services\PlayerService;

/**
 * Class ShieldPropertyService.
 *
 * @package OGame\Services
 */
class ShieldPropertyService extends ObjectPropertyService
{
    protected string $propertyName = 'shield';

    /**
     * Lifeform shield bonus per ship (live OGame).
     */
    protected LifeformEffectType|null $lifeformEffectType = LifeformEffectType::ShipShield;

    /**
     * @inheritdoc
     */
    protected function getBonusPercentage(PlayerService $player): int
    {
        // General: +2 levels in combat (live OGame, confidence: sim; OGameX's battle report shows them too), with the
        // class enhancement floor(2 * (1 + enhancement)) (assumed).
        $shielding_technology_level = $player->getResearchLevel('shielding_technology')
            + app(CharacterClassService::class)->getAdditionalCombatResearchLevels($player->getUser(), $this->getClassEnhancement($player))
            + app(AllianceClassService::class)->getAdditionalCombatResearchLevels($player->getUser());
        // Every level technology gives 10% bonus.
        return $shielding_technology_level * 10;
    }
}
