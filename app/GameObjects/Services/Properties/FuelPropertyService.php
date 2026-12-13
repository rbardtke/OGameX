<?php

namespace OGame\GameObjects\Services\Properties;

use OGame\GameObjects\LifeformResearchObjects;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\Fields\GameObjectPropertyDetails;
use OGame\GameObjects\Models\Fields\GameObjectSpeedUpgrade;
use OGame\GameObjects\Services\Properties\Abstracts\ObjectPropertyService;
use OGame\Services\CharacterClassService;
use OGame\Services\LifeformService;
use OGame\Services\PlayerService;

/**
 * Class FuelPropertyService.
 *
 * @package OGame\Services
 */
class FuelPropertyService extends ObjectPropertyService
{
    protected string $propertyName = 'fuel';

    /**
     * Units whose fuel usage the class fuel cut does not change: Espionage Probe, Deathstar.
     */
    private const array FUEL_CUT_EXEMPT_UNIT_IDS = [210, 214];

    /**
     * Calculate the fuel usage per unit. The base fuel follows the active drive: a speed upgrade that
     * switches the ship to another drive can also change its fuel usage (e.g. Small Cargo on impulse).
     */
    public function calculateProperty(PlayerService $player): GameObjectPropertyDetails
    {
        $effectiveBase = $this->determineEffectiveBase($player);
        $totalValue = $effectiveBase;

        $breakdown = [
            'rawValue' => $effectiveBase,
            'bonuses' => [
                [
                    'type' => 'Research bonus',
                    'value' => 0,
                    'percentage' => 0,
                ],
            ],
            'totalValue' => $effectiveBase,
        ];

        // Fuel cut per ship: floor(fuel · (100 − cut) / 100), at least 1. Espionage Probe and Deathstar are exempt
        // (live OGame, confidence: sim). The cut is the General's class cut plus the lifeform fuel research, together
        // at most 90%.
        if ($effectiveBase > 0 && !in_array($this->parent_object->id, self::FUEL_CUT_EXEMPT_UNIT_IDS, true)) {
            $classCut = app(CharacterClassService::class)->getFuelConsumptionReductionPercent($player->getUser());
            if ($classCut > 0) {
                $totalValue = max(1, intdiv($effectiveBase * (100 - $classCut), 100));
                $breakdown['bonuses'][] = [
                    'type' => 'Character class bonus',
                    'value' => $totalValue - $effectiveBase,
                    'percentage' => -$classCut,
                ];
                $breakdown['totalValue'] = $totalValue;
            }

            $lifeformCut = $this->getLifeformFuelCutPercent($player);
            if ($lifeformCut > 0) {
                $withoutLifeform = $totalValue;
                $cut = min($classCut + $lifeformCut, CharacterClassService::MAX_FUEL_CONSUMPTION_REDUCTION_PERCENT);
                $totalValue = max(1, (int)floor($effectiveBase * (100 - $cut) / 100 + self::FLOOR_TOLERANCE));
                $breakdown['bonuses'][] = [
                    'type' => __('t_ingame.techtree.tooltip_lifeform_bonus'),
                    'value' => $totalValue - $withoutLifeform,
                    'percentage' => -round($lifeformCut, 2),
                ];
                $breakdown['totalValue'] = $totalValue;
            }
        }

        return new GameObjectPropertyDetails($effectiveBase, $totalValue - $effectiveBase, $totalValue, $breakdown);
    }

    /**
     * Lifeform fuel cut of this ship in percent: Efficiency Module and Heat Recovery, empire-wide, together at most
     * LifeformResearchObjects::FUEL_REDUCTION_MAX (30%; whether the cap is per research or together is unverified,
     * together is assumed).
     *
     * @param PlayerService $player
     * @return float
     */
    private function getLifeformFuelCutPercent(PlayerService $player): float
    {
        $cut = resolve(LifeformService::class)->sumResearchEffect($player, LifeformEffectType::ShipFuelReduction, $this->parent_object->id);

        return min($cut, LifeformResearchObjects::FUEL_REDUCTION_MAX) * 100;
    }

    /**
     * Determine the base fuel usage of the active drive. Higher-index upgrades take precedence
     * (last match wins), the same rule the speed property uses.
     */
    private function determineEffectiveBase(PlayerService $player): int
    {
        $effectiveBase = $this->base_value;

        if (!empty($this->parent_object->properties->speed_upgrade)) {
            foreach ($this->parent_object->properties->speed_upgrade as $upgrade) {
                if (!($upgrade instanceof GameObjectSpeedUpgrade) || $upgrade->fuel === null) {
                    continue;
                }

                if ($player->getResearchLevel($upgrade->object_machine_name) >= $upgrade->level) {
                    $effectiveBase = $upgrade->fuel;
                }
            }
        }

        return $effectiveBase;
    }

    /**
     * @inheritdoc
     */
    protected function getBonusPercentage(PlayerService $player): int
    {
        return 0;
    }
}
