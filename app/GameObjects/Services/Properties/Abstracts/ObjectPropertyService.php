<?php

namespace OGame\GameObjects\Services\Properties\Abstracts;

use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\Fields\GameObjectPropertyDetails;
use OGame\Services\LifeformService;
use OGame\Services\PlayerService;

/**
 * Class ObjectPropertyService.
 *
 * @package OGame\Services
 */
abstract class ObjectPropertyService
{
    /**
     * Tolerance before flooring a sum of fractional bonuses, so that a sum that is a whole number in exact
     * arithmetic (e.g. 20000 * 0.2) is not floored to one below by floating point.
     */
    protected const float FLOOR_TOLERANCE = 1e-6;

    /**
     * This is a placeholder for the property name set by the child class.
     *
     * @var string
     */
    protected string $propertyName = '';

    /**
     * Lifeform research effect that raises this property per unit, as a fraction of the base value (null: none).
     */
    protected LifeformEffectType|null $lifeformEffectType = null;

    public function __construct(protected GameObject $parent_object, protected int $base_value)
    {
    }

    /**
     * Get the bonus percentage for a property.
     *
     * @return int
     *  Bonus percentage as integer (e.g. 10 for 10% bonus, 110 for 110% bonus, etc.)
     */
    abstract protected function getBonusPercentage(PlayerService $player): int;

    /**
     * Calculate the total value of a property.
     *
     * Live OGame: the lifeform bonus (a fraction of the base value) is added next to the research bonus and the
     * sum is floored once. Without a lifeform bonus the integer path below gives the same result.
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

        // Prepare the breakdown for future-proofing (assuming more components might be added)
        // TODO: add model for breakdown
        // TODO: Add more components to the breakdown if necessary like class bonuses, premium member
        // bonuses, item bonuses etc.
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

        $lifeformBonus = $this->getLifeformBonus($player);
        if ($lifeformBonus > 0) {
            $totalValue = $this->floorSum($this->base_value * $bonusPercentage / 100 + $this->base_value * $lifeformBonus);
            $breakdown['bonuses'][] = $this->lifeformBreakdownEntry($totalValue - $this->base_value - $bonusValue, $lifeformBonus);
            $breakdown['totalValue'] = $totalValue;
        }

        return new GameObjectPropertyDetails($this->base_value, $bonusValue, $totalValue, $breakdown);
    }

    /**
     * Lifeform bonus on this property for the parent unit: the empire-wide sum of the lifeform research that raises
     * it, as a fraction of the base value (0 without lifeforms).
     *
     * @param PlayerService $player
     * @return float
     */
    protected function getLifeformBonus(PlayerService $player): float
    {
        if ($this->lifeformEffectType === null) {
            return 0.0;
        }

        return resolve(LifeformService::class)->sumResearchEffect($player, $this->lifeformEffectType, $this->parent_object->id);
    }

    /**
     * Class enhancement of the player (lifeform slot-18 research): every bonus of the player's own class is
     * multiplied by (1 + this). 0 without lifeforms.
     *
     * @param PlayerService $player
     * @return float
     */
    protected function getClassEnhancement(PlayerService $player): float
    {
        return resolve(LifeformService::class)->getClassEnhancement($player);
    }

    /**
     * Base value plus the given extras, floored once.
     *
     * @param float $extras
     * @param int|null $base Base value, defaults to the property's base value.
     * @return int
     */
    protected function floorSum(float $extras, int|null $base = null): int
    {
        return ($base ?? $this->base_value) + (int)floor($extras + self::FLOOR_TOLERANCE);
    }

    /**
     * Breakdown entry for the lifeform bonus.
     *
     * @param int|float $value
     * @param float $fraction
     * @return array<string, float|int|string>
     */
    protected function lifeformBreakdownEntry(int|float $value, float $fraction): array
    {
        return [
            'type' => __('t_ingame.techtree.tooltip_lifeform_bonus'),
            'value' => $value,
            'percentage' => round($fraction * 100, 2),
        ];
    }
}
