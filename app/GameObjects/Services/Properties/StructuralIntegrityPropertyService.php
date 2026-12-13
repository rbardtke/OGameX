<?php

namespace OGame\GameObjects\Services\Properties;

use Exception;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Services\Properties\Abstracts\ObjectPropertyService;
use OGame\Services\AllianceClassService;
use OGame\Services\CharacterClassService;
use OGame\Services\PlayerService;

/**
 * Class StructuralIntegrityPropertyService.
 *
 * @package OGame\Services
 */
class StructuralIntegrityPropertyService extends ObjectPropertyService
{
    protected string $propertyName = 'structural_integrity';

    /**
     * Lifeform armour bonus per ship (live OGame).
     */
    protected LifeformEffectType|null $lifeformEffectType = LifeformEffectType::ShipArmour;

    /**
     * @inheritdoc
     * @throws Exception
     */
    protected function getBonusPercentage(PlayerService $player): int
    {
        // General: +2 levels in combat (live OGame, confidence: sim; OGameX's battle report shows them too), with the
        // class enhancement floor(2 * (1 + enhancement)) (assumed).
        $armor_technology_level = $player->getResearchLevel('armor_technology')
            + app(CharacterClassService::class)->getAdditionalCombatResearchLevels($player->getUser(), $this->getClassEnhancement($player))
            + app(AllianceClassService::class)->getAdditionalCombatResearchLevels($player->getUser());
        // Every level of armor technology gives 10% bonus.
        return $armor_technology_level * 10;
    }
}
