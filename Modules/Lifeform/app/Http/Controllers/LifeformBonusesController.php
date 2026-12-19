<?php

namespace Modules\Lifeform\Http\Controllers;

use Illuminate\View\View;
use Modules\Lifeform\GameObjects\LifeformResearchObjects;
use Modules\Lifeform\Services\LifeformService;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\Http\Controllers\OGameController;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;

/**
 * The Lifeform Player Bonuses page, linked from the resource settings page.
 */
class LifeformBonusesController extends OGameController
{
    /**
     * All Lifeform Player Bonuses page (button on the resource settings page): XP bonus per species, the global
     * lifeform tech bonuses with their per-planet breakdown, ship and defence bonuses, cost and time reductions,
     * class enhancements and other bonuses, as live OGame lists them.
     *
     * @param PlayerService $player
     * @return View
     */
    public function index(PlayerService $player): View
    {
        $lifeformService = app(LifeformService::class);
        if (!$lifeformService->isEnabled()) {
            abort(404);
        }

        $this->setBodyId('lfbonuses');
        $planet = $player->planets->current();

        $xp = [];
        foreach (LifeformSpecies::playable() as $species) {
            $xp[] = [
                'species' => $species,
                'level' => $lifeformService->getXpLevel($player, $species),
                'bonus' => $lifeformService->xpFactor($player, $species),
            ];
        }

        $breakdown = fn (LifeformEffectType $type, int|null $target = null) => $lifeformService->getResearchEffectBreakdown($player, $type, $target);

        $resources = [
            ['label' => __('t_lifeforms.bonuses.metal'), 'data' => $breakdown(LifeformEffectType::MetalProduction)],
            ['label' => __('t_lifeforms.bonuses.crystal'), 'data' => $breakdown(LifeformEffectType::CrystalProduction)],
            ['label' => __('t_lifeforms.bonuses.deuterium'), 'data' => $breakdown(LifeformEffectType::DeuteriumProduction)],
            // No lifeform research raises storage in OGameX's data.
            ['label' => __('t_lifeforms.bonuses.storage'), 'data' => ['total' => 0.0, 'planets' => []]],
        ];
        $expedition = [
            ['label' => __('t_lifeforms.bonuses.expedition_dark_matter'), 'data' => $breakdown(LifeformEffectType::ExpeditionDarkMatter)],
            ['label' => __('t_lifeforms.bonuses.expedition_resources'), 'data' => $breakdown(LifeformEffectType::ExpeditionResources)],
            ['label' => __('t_lifeforms.bonuses.expedition_ships'), 'data' => $breakdown(LifeformEffectType::ExpeditionShips)],
        ];

        // Ships in live order; columns structural integrity, shield, weapon, speed, cargo, fuel.
        $statTypes = [LifeformEffectType::ShipArmour, LifeformEffectType::ShipShield, LifeformEffectType::ShipWeapon, LifeformEffectType::ShipSpeed, LifeformEffectType::ShipCargo];
        $ships = [];
        foreach ([204, 205, 206, 207, 215, 211, 213, 214, 218, 219, 202, 203, 208, 209, 210] as $shipId) {
            $values = [];
            // Totals summed per planet, as live shows them (Large Cargo 163.79%, not 163.8%).
            foreach ($statTypes as $type) {
                $values[] = $breakdown($type, $shipId)['total'];
            }
            $values[] = min(LifeformResearchObjects::FUEL_REDUCTION_MAX, $breakdown(LifeformEffectType::ShipFuelReduction, $shipId)['total']);
            $ship = ObjectService::getObjectById($shipId);
            $ships[] = ['title' => $ship->title, 'class_name' => $ship->class_name, 'values' => $values];
        }
        $defenses = [];
        foreach ([401, 402, 403, 404, 405, 406, 407, 408] as $defenseId) {
            $values = [];
            foreach ([LifeformEffectType::ShipArmour, LifeformEffectType::ShipShield, LifeformEffectType::ShipWeapon] as $type) {
                $values[] = $breakdown($type, $defenseId)['total'];
            }
            $defense = ObjectService::getObjectById($defenseId);
            $defenses[] = ['title' => $defense->title, 'class_name' => $defense->class_name, 'values' => $values];
        }

        // Cost and time reduction of the classic research, in live order, then lifeform research.
        $reductions = [];
        foreach ([114, 113, 120, 121, 122, 115, 117, 118, 106, 108, 124, 123, 199, 109, 110, 111] as $researchId) {
            $research = ObjectService::getObjectById($researchId);
            $reductions[] = [
                'title' => $research->title,
                'class_name' => $research->class_name,
                'cost' => $lifeformService->getCostReduction($planet, $researchId),
                // Live shows a cost cap only where a research sets one (Improved Stellarator: plasma, 50%).
                'cost_max' => $this->getEffectCap(LifeformEffectType::CostReduction, $researchId),
                'time' => $lifeformService->getResearchTimeReduction($player, $researchId),
                'time_max' => LifeformService::TIME_REDUCTION_MAX,
            ];
        }
        // Lifeform research: the account-wide research part only (live shows 39.88% like the classic research; the
        // planet's own research building cut is not part of this page).
        $reductions[] = [
            'title' => __('t_lifeforms.page.development'),
            'class_name' => null,
            'cost' => 0.0,
            'cost_max' => null,
            'time' => $lifeformService->getResearchTimeReduction($player, LifeformSpecies::Humans->researchId(1)),
            'time_max' => LifeformService::TIME_REDUCTION_MAX,
        ];

        $classes = [];
        foreach (CharacterClass::cases() as $class) {
            $classes[] = ['class' => $class, 'data' => $breakdown(LifeformEffectType::ClassEnhancement, $class->value)];
        }

        $misc = [
            ['label' => __('t_lifeforms.bonuses.exploration_speed'), 'data' => $breakdown(LifeformEffectType::ExplorationFlightSpeed)],
        ];

        return view('lifeform::bonuses.index', [
            'xp' => $xp,
            'resourceBonuses' => $resources,
            'expeditionBonuses' => $expedition,
            'ships' => $ships,
            'fuelMax' => LifeformResearchObjects::FUEL_REDUCTION_MAX,
            'defenses' => $defenses,
            'reductions' => $reductions,
            'classes' => $classes,
            'misc' => $misc,
        ]);
    }

    /**
     * The cap of a lifeform research effect for a target, if one is set (e.g. Improved Stellarator's plasma cost
     * reduction, 50%).
     *
     * @param LifeformEffectType $type
     * @param int $target
     * @return float|null
     */
    private function getEffectCap(LifeformEffectType $type, int $target): float|null
    {
        foreach (ObjectService::getLifeformResearchObjects() as $object) {
            foreach ($object->getEffects($type) as $effect) {
                if ($effect->targets !== [] && in_array($target, $effect->targets, true) && $effect->max !== null) {
                    return $effect->max;
                }
            }
        }

        return null;
    }
}
