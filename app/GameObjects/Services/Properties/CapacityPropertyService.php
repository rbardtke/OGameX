<?php

namespace OGame\GameObjects\Services\Properties;

use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\Fields\GameObjectPropertyDetails;
use OGame\GameObjects\Services\Properties\Abstracts\ObjectPropertyService;
use OGame\Services\CharacterClassService;
use OGame\Services\PlayerService;

/**
 * Class CapacityPropertyService.
 *
 * @package OGame\Services
 */
class CapacityPropertyService extends ObjectPropertyService
{
    protected string $propertyName = 'capacity';

    /**
     * Lifeform cargo bonus per ship (live OGame).
     */
    protected LifeformEffectType|null $lifeformEffectType = LifeformEffectType::ShipCargo;

    /**
     * Calculate the total value of the capacity property including character class and lifeform bonuses.
     *
     * @param PlayerService $player
     * @return GameObjectPropertyDetails
     */
    public function calculateProperty(PlayerService $player): GameObjectPropertyDetails
    {
        $bonusPercentage = $this->getBonusPercentage($player);
        // Use integer arithmetic to avoid floating point precision issues
        $bonusValue = intdiv($this->base_value * $bonusPercentage, 100);

        $totalValue = $this->base_value + $bonusValue;

        $breakdown = [
            'rawValue' => $this->base_value,
            'bonuses' => [
                [
                    'type' => 'Research bonus',
                    'value' => $bonusValue,
                    'percentage' => $bonusPercentage,
                ],
            ],
            'totalValue' => $totalValue,
        ];

        // Apply character class cargo bonuses (based on base value only, not including research bonuses)
        $classBonus = $this->getCharacterClassCargoBonus($player);
        if ($classBonus > 0) {
            $classBonusValue = (int)floor($this->base_value * $classBonus / 100 + self::FLOOR_TOLERANCE);
            $totalValue += $classBonusValue;

            $breakdown['bonuses'][] = [
                'type' => 'Character class bonus',
                'value' => $classBonusValue,
                'percentage' => $classBonus,
            ];
            $breakdown['totalValue'] = $totalValue;
        }

        // Lifeform cargo bonus: a fraction of the base value. With a lifeform bonus or a fractional class bonus
        // (class enhancement) all extras are added up and floored once (live OGame).
        $lifeformBonus = $this->getLifeformBonus($player);
        if ($lifeformBonus > 0 || $classBonus !== floor($classBonus)) {
            $withoutLifeform = $totalValue;
            $totalValue = $this->floorSum($this->base_value * ($bonusPercentage + $classBonus) / 100 + $this->base_value * $lifeformBonus);
            if ($lifeformBonus > 0) {
                $breakdown['bonuses'][] = $this->lifeformBreakdownEntry($totalValue - $withoutLifeform, $lifeformBonus);
            }
            $breakdown['totalValue'] = $totalValue;
        }

        return new GameObjectPropertyDetails($this->base_value, $bonusValue, $totalValue, $breakdown);
    }

    /**
     * @inheritDoc
     */
    protected function getBonusPercentage(PlayerService $player): int
    {
        $hyperspace_technology_level = $player->getResearchLevel('hyperspace_technology');
        return 5 * $hyperspace_technology_level;
    }

    /**
     * Get character class cargo bonus percentage, times (1 + class enhancement).
     *
     * @param PlayerService $player
     * @return float Percentage bonus (e.g. 25 for +25%)
     */
    private function getCharacterClassCargoBonus(PlayerService $player): float
    {
        $characterClassService = app(CharacterClassService::class);
        $user = $player->getUser();
        $object = $this->parent_object;
        $enhancement = $this->getClassEnhancement($player);

        // Collector: +25% cargo for transporters (Small Cargo: 202, Large Cargo: 203)
        if ($object->id === 202 || $object->id === 203) {
            $multiplier = $characterClassService->getTransporterCargoBonus($user, $enhancement);
            if ($multiplier > 1.0) {
                // Round to 6 decimals: e.g. (1.2 - 1.0) * 100 is 19.999... in floating point.
                return round(($multiplier - 1.0) * 100, 6);
            }
        }

        // General: +20% cargo for Recycler (209) and Pathfinder (219)
        if ($object->id === 209 || $object->id === 219) {
            $multiplier = $characterClassService->getRecyclerPathfinderCargoBonus($user, $enhancement);
            if ($multiplier > 1.0) {
                // Round to 6 decimals: e.g. (1.2 - 1.0) * 100 is 19.999... in floating point.
                return round(($multiplier - 1.0) * 100, 6);
            }
        }

        return 0.0;
    }
}
