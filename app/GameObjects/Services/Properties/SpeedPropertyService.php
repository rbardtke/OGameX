<?php

namespace OGame\GameObjects\Services\Properties;

use Exception;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\GameObjects\Models\Enums\LifeformEffectType;
use OGame\GameObjects\Models\Fields\GameObjectPropertyDetails;
use OGame\GameObjects\Models\Fields\GameObjectSpeedUpgrade;
use OGame\GameObjects\Services\Properties\Abstracts\ObjectPropertyService;
use OGame\Services\AllianceClassService;
use OGame\Services\CharacterClassService;
use OGame\Services\PlayerService;

/**
 * Class ObjectPropertyService.
 *
 * @package OGame\Services
 */
class SpeedPropertyService extends ObjectPropertyService
{
    protected string $propertyName = 'speed';

    /**
     * Lifeform speed bonus per ship (live OGame).
     */
    protected LifeformEffectType|null $lifeformEffectType = LifeformEffectType::ShipSpeed;

    /**
     * Calculate the total value of the speed property, honoring both:
     * - drive bonus percentage (10/20/30% per level)
     * - base speed override at upgrade thresholds (e.g. SC @ Impulse 5 => 10,000)
     *
     * Research, class and lifeform bonuses are percentages of the (drive) base speed; their sum is rounded once
     * (live OGame).
     *
     * @param PlayerService $player
     * @param float $mission_bonus Speed bonus of the mission flown, as a fraction of the base speed (Telekinetic
     *  Drive on expeditions, see LifeformService::getExpeditionSpeedBonus()).
     * @return GameObjectPropertyDetails
     */
    public function calculateProperty(PlayerService $player, float $mission_bonus = 0.0): GameObjectPropertyDetails
    {
        $effectiveBase = $this->determineEffectiveBase($player);
        $bonusPercentage = $this->getBonusPercentage($player);

        $bonusValue = (($effectiveBase / 100) * $bonusPercentage);
        $totalValue = $effectiveBase + $bonusValue;

        $breakdown = [
            'rawValue' => $effectiveBase,
            'bonuses' => [
                [
                    'type' => 'Research bonus',
                    'value' => $bonusValue,
                    'percentage' => $bonusPercentage,
                ],
            ],
            'totalValue' => $totalValue,
        ];

        // Apply character class speed bonuses (based on base speed only, not including research bonuses)
        $classBonus = $this->getCharacterClassSpeedBonus($player);
        if ($classBonus > 0) {
            $classBonusValue = (($effectiveBase / 100) * $classBonus);
            $totalValue += $classBonusValue;

            $breakdown['bonuses'][] = [
                'type' => 'Character class bonus',
                'value' => $classBonusValue,
                'percentage' => $classBonus,
            ];
        }

        // Alliance class Traders: +10% transporter speed, on the base speed like the class bonus.
        $allianceBonus = app(AllianceClassService::class)->getShipSpeedBonusPercent($player->getUser(), $this->parent_object->id);
        if ($allianceBonus > 0) {
            $allianceBonusValue = (($effectiveBase / 100) * $allianceBonus);
            $totalValue += $allianceBonusValue;

            $breakdown['bonuses'][] = [
                'type' => 'Alliance class bonus',
                'value' => $allianceBonusValue,
                'percentage' => $allianceBonus,
            ];
        }

        // Lifeform speed bonus: a fraction of the base speed (live OGame).
        $lifeformBonus = $this->getLifeformBonus($player);
        if ($lifeformBonus > 0) {
            $lifeformBonusValue = $effectiveBase * $lifeformBonus;
            $totalValue += $lifeformBonusValue;
            $breakdown['bonuses'][] = $this->lifeformBreakdownEntry($lifeformBonusValue, $lifeformBonus);
        }

        if ($mission_bonus > 0) {
            $totalValue += $effectiveBase * $mission_bonus;
        }

        $totalValue = (int)round($totalValue);
        $breakdown['totalValue'] = $totalValue;

        return new GameObjectPropertyDetails($effectiveBase, (int)round($bonusValue), $totalValue, $breakdown);
    }

    /**
     * Determine base speed override based on speed_upgrade thresholds.
     * Higher-index upgrades take precedence (last match wins).
     */
    private function determineEffectiveBase(PlayerService $player): int
    {
        $object = $this->parent_object;
        $effectiveBase = $this->base_value;

        if (!empty($object->properties->speed_upgrade)) {
            foreach ($object->properties->speed_upgrade as $upgrade) {
                if (!($upgrade instanceof GameObjectSpeedUpgrade)) {
                    continue;
                }

                $meetsThreshold = match ($upgrade->object_machine_name) {
                    'combustion_drive'  => $player->getResearchLevel('combustion_drive')  >= $upgrade->level,
                    'impulse_drive'     => $player->getResearchLevel('impulse_drive')     >= $upgrade->level,
                    'hyperspace_drive'  => $player->getResearchLevel('hyperspace_drive')  >= $upgrade->level,
                    default => false,
                };

                if ($meetsThreshold && $upgrade->base_speed !== null) {
                    // Last applicable upgrade wins (matches "higher index takes precedence")
                    $effectiveBase = (int)$upgrade->base_speed;
                }
            }
        }

        return $effectiveBase;
    }

    /**
     * @inheritdoc
     * @throws Exception
     */
    protected function getBonusPercentage(PlayerService $player): int
    {
        // Speed bonus is calculated based on drive technology:
        // Combustion: 10%/lvl, Impulse: 20%/lvl, Hyperspace: 30%/lvl

        $object = $this->parent_object;

        // Drive levels
        $combustion_drive_level = $player->getResearchLevel('combustion_drive');
        $impulse_drive_level = $player->getResearchLevel('impulse_drive');
        $hyperspace_drive_level = $player->getResearchLevel('hyperspace_drive');

        // Allow speed_upgrade to override which drive applies (last match wins)
        $bonus_percentage_per_level = 0;
        $applicable_technology_level = 0;

        if (!empty($object->properties->speed_upgrade)) {
            /** @var GameObjectSpeedUpgrade $upgrade */
            foreach ($object->properties->speed_upgrade as $upgrade) {
                if ($upgrade->object_machine_name == 'combustion_drive' && $combustion_drive_level >= $upgrade->level) {
                    $bonus_percentage_per_level = 10;
                    $applicable_technology_level = $combustion_drive_level;
                } elseif ($upgrade->object_machine_name == 'impulse_drive' && $impulse_drive_level >= $upgrade->level) {
                    $bonus_percentage_per_level = 20;
                    $applicable_technology_level = $impulse_drive_level;
                } elseif ($upgrade->object_machine_name == 'hyperspace_drive' && $hyperspace_drive_level >= $upgrade->level) {
                    $bonus_percentage_per_level = 30;
                    $applicable_technology_level = $hyperspace_drive_level;
                }
            }
        }

        if ($bonus_percentage_per_level === 0) {
            // Fall back to the required drive on the object itself
            foreach ($object->requirements as $requirement) {
                if ($requirement->object_machine_name == 'combustion_drive') {
                    $bonus_percentage_per_level = 10;
                    $applicable_technology_level = $combustion_drive_level;
                } elseif ($requirement->object_machine_name == 'impulse_drive') {
                    $bonus_percentage_per_level = 20;
                    $applicable_technology_level = $impulse_drive_level;
                } elseif ($requirement->object_machine_name == 'hyperspace_drive') {
                    $bonus_percentage_per_level = 30;
                    $applicable_technology_level = $hyperspace_drive_level;
                }
            }
        }

        return $bonus_percentage_per_level * $applicable_technology_level;
    }

    /**
     * Get character class speed bonus percentage, times (1 + class enhancement).
     *
     * @param PlayerService $player
     * @return float Percentage bonus (e.g. 100 for +100%)
     */
    private function getCharacterClassSpeedBonus(PlayerService $player): float
    {
        $characterClassService = app(CharacterClassService::class);
        $user = $player->getUser();
        $object = $this->parent_object;
        $enhancement = $this->getClassEnhancement($player);

        // Collector: +100% transporter speed (Small Cargo: 202, Large Cargo: 203)
        if ($object->id === 202 || $object->id === 203) {
            $multiplier = $characterClassService->getTransporterSpeedBonus($user, $enhancement);
            if ($multiplier > 1.0) {
                return round(($multiplier - 1.0) * 100, 6);
            }
        }

        // General: +100% combat ship speed (all military ships except Espionage Probe: 210 and Deathstar: 214)
        if ($object->type === GameObjectType::Ship) {
            // Check if it's a military ship (not transporter, recycler, colony ship, solar satellite, crawler, espionage probe).
            // The Deathstar does not get the bonus either (live OGame, confidence: sim).
            $nonCombatShips = [202, 203, 208, 209, 210, 212, 214, 217]; // Small/Large Cargo, Colony Ship, Recycler, Espionage Probe, Solar Satellite, Deathstar, Crawler
            if (!in_array($object->id, $nonCombatShips)) {
                $multiplier = $characterClassService->getCombatShipSpeedBonus($user, $enhancement);
                if ($multiplier > 1.0) {
                    return round(($multiplier - 1.0) * 100, 6);
                }
            }
        }

        // General: +100% recycler speed (Recycler: 209)
        if ($object->id === 209) {
            $multiplier = $characterClassService->getRecyclerSpeedBonus($user, $enhancement);
            if ($multiplier > 1.0) {
                return round(($multiplier - 1.0) * 100, 6);
            }
        }

        return 0.0;
    }
}
