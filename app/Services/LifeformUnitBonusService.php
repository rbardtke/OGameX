<?php

namespace OGame\Services;

use OGame\Contracts\Lifeforms;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Enums\LifeformEffectType;

/**
 * A player's lifeform bonuses per unit, as live OGame's report API data lists them for combat simulators: the class
 * booster (class enhancement) and, per unit, the weapon, shield and armour bonus (and for ships cargo, speed and fuel),
 * each as a fraction of the base value. All zero (left out) without lifeforms.
 */
class LifeformUnitBonusService
{
    /**
     * @param PlayerService $player
     * @return array{class_booster: float, units: array<string, array<string, float>>}
     */
    public function forPlayer(PlayerService $player): array
    {
        $lifeforms = resolve(Lifeforms::class);
        $units = [];
        foreach ([...ObjectService::getShipObjects(), ...ObjectService::getDefenseObjects()] as $unit) {
            $bonuses = [
                'weapon' => $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipWeapon, $unit->id),
                'shield' => $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipShield, $unit->id),
                'armour' => $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipArmour, $unit->id),
            ];
            if ($unit->type === GameObjectType::Ship) {
                $bonuses['cargo'] = $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipCargo, $unit->id);
                $bonuses['speed'] = $lifeforms->sumResearchEffect($player, LifeformEffectType::ShipSpeed, $unit->id);
                $bonuses['fuel'] = $lifeforms->getShipFuelReduction($player, $unit->id);
            }

            $bonuses = array_filter($bonuses, static fn (float $value): bool => $value > 0);
            if ($bonuses !== []) {
                $units[$unit->machine_name] = $bonuses;
            }
        }

        return [
            'class_booster' => $lifeforms->getClassEnhancement($player),
            'units' => $units,
        ];
    }
}
