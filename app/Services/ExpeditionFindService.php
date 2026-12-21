<?php

namespace OGame\Services;

use OGame\Facades\AppUtil;
use OGame\GameObjects\Models\ShipObject;
use OGame\GameObjects\Models\UnitObject;
use OGame\GameObjects\Models\Units\UnitCollection;

/**
 * Expedition find formulas of the live game.
 *
 * A resource find is worth `f × min(expedition points, cap) × class factor` metal, where f is a whole
 * number rolled from the range of the find size. Crystal finds are half of that, deuterium finds a third.
 * Ship finds are worth half a resource find, priced in metal + crystal.
 *
 * @package OGame\Services
 */
class ExpeditionFindService
{
    /**
     * Find sizes with their odds (normal / large / huge, 89 / 10 / 1 %) and the range of the
     * whole-number factor f. Confidence: community data.
     *
     * The size names match the message tiers OGameX uses (normal / rare / exceptional).
     *
     * @var array<string, array{weight: int, f_min: int, f_max: int}>
     */
    public const FIND_SIZES = [
        'normal' => ['weight' => 89, 'f_min' => 10, 'f_max' => 50],
        'rare' => ['weight' => 10, 'f_min' => 50, 'f_max' => 100],
        'exceptional' => ['weight' => 1, 'f_min' => 100, 'f_max' => 200],
    ];

    /**
     * Cap on the fleet's expedition points, by tier of the highest total score in the universe:
     * [tier upper bound (exclusive), cap]. From 100M upwards EXPEDITION_POINTS_CAP_MAX applies.
     * Confidence: tier bounds GF, cap values community calculators.
     *
     * @var array<int, array{0: int, 1: int}>
     */
    public const EXPEDITION_POINTS_CAP_TIERS = [
        [10_000, 200],
        [100_000, 2_500],
        [1_000_000, 6_000],
        [5_000_000, 9_000],
        [25_000_000, 12_000],
        [50_000_000, 15_000],
        [75_000_000, 18_000],
        [100_000_000, 21_000],
    ];

    /**
     * Cap for a highest score of 100M or more. Confidence: community calculators.
     */
    public const EXPEDITION_POINTS_CAP_MAX = 25_000;

    /**
     * Expedition points per ship: structural integrity × 5 / 1000. Confidence: GF (2026 expedition guide).
     */
    public const EXPEDITION_POINTS_PER_STRUCTURAL_INTEGRITY = 5 / 1000;

    /**
     * Resource and ship finds are doubled when the fleet holds at least one Pathfinder (7.1 changelog, GF).
     */
    public const PATHFINDER_FIND_MULTIPLIER = 2;

    /**
     * Crystal finds are half and deuterium finds a third of the metal value. Confidence: community data.
     */
    public const CRYSTAL_FIND_RATIO = 1 / 2;

    public const DEUTERIUM_FIND_RATIO = 1 / 3;

    /**
     * Ship finds are worth half a resource find (metal + crystal of the ships). Confidence: community data.
     */
    public const SHIP_FIND_RATIO = 1 / 2;

    /**
     * Order of the ships an expedition can bring back, weakest first. A fleet can find every ship
     * up to the step after its own highest step. Recyclers, colony ships and Deathstars are not on
     * the list and are never found. Confidence: community data.
     *
     * @var array<int, string>
     */
    public const SHIP_FIND_LADDER = [
        'espionage_probe',
        'small_cargo',
        'light_fighter',
        'large_cargo',
        'heavy_fighter',
        'cruiser',
        'pathfinder',
        'battle_ship',
        'battlecruiser',
        'bomber',
        'destroyer',
        'reaper',
    ];

    /**
     * A Deathstar in the fleet is treated as the highest step, so every ship on the list can be
     * found. Confidence: community data.
     */
    public const SHIP_FIND_LADDER_TOP_SHIP = 'deathstar';

    /**
     * Step assumed for a fleet with no ship on the list (only recyclers or colony ships). No live
     * rule is known for such fleets; this keeps what OGameX did before (probe, Small Cargo, Light
     * Fighter and Large Cargo can be found). Confidence: unverified.
     */
    public const SHIP_FIND_LADDER_FALLBACK_STEP = 'light_fighter';

    /**
     * Get the expedition points of one ship: structural integrity × 5 / 1000.
     *
     * @param UnitObject $unit
     * @return float
     */
    public static function shipExpeditionPoints(UnitObject $unit): float
    {
        if (!$unit instanceof ShipObject) {
            return 0;
        }

        return $unit->properties->structural_integrity->rawValue * self::EXPEDITION_POINTS_PER_STRUCTURAL_INTEGRITY;
    }

    /**
     * Get the expedition points of a fleet.
     *
     * @param UnitCollection $units
     * @return float
     */
    public static function fleetExpeditionPoints(UnitCollection $units): float
    {
        $points = 0;
        foreach ($units->units as $entry) {
            $points += self::shipExpeditionPoints($entry->unitObject) * $entry->amount;
        }

        return $points;
    }

    /**
     * Get the expedition point cap for the highest total score in the universe.
     *
     * @param int $topScore
     * @return int
     */
    public static function expeditionPointsCap(int $topScore): int
    {
        foreach (self::EXPEDITION_POINTS_CAP_TIERS as [$below, $cap]) {
            if ($topScore < $below) {
                return $cap;
            }
        }

        return self::EXPEDITION_POINTS_CAP_MAX;
    }

    /**
     * Get the metal value of a resource find: f × min(points, cap) × factor, floored once.
     *
     * @param int $f The rolled whole-number find factor.
     * @param float $fleetPoints Expedition points of the fleet.
     * @param int $pointsCap Expedition point cap.
     * @param float $factor All multipliers (class, Pathfinder, admin multiplier).
     * @return int
     */
    public static function resourceFindMetalValue(int $f, float $fleetPoints, int $pointsCap, float $factor): int
    {
        return self::floorFind($f * min($fleetPoints, $pointsCap) * $factor);
    }

    /**
     * Get the value (metal + crystal) of the ships of a ship find: half a resource find.
     *
     * @param int $f The rolled whole-number find factor.
     * @param float $fleetPoints Expedition points of the fleet.
     * @param int $pointsCap Expedition point cap.
     * @param float $factor All multipliers (class, Pathfinder, admin multiplier).
     * @return int
     */
    public static function shipFindValue(int $f, float $fleetPoints, int $pointsCap, float $factor): int
    {
        return self::floorFind($f * min($fleetPoints, $pointsCap) * self::SHIP_FIND_RATIO * $factor);
    }

    /**
     * Floor a find value, with a tiny tolerance so that a product that is a whole number in exact arithmetic (e.g.
     * 250,000 * 1.15) is not floored to one below by floating point.
     *
     * @param float $value
     * @return int
     */
    public static function floorFind(float $value): int
    {
        return (int)floor($value + 1e-6);
    }

    /**
     * Get the machine names of the ships a fleet can find, lowest step first.
     *
     * @param UnitCollection $fleet
     * @return array<int, string>
     */
    public static function findableShips(UnitCollection $fleet): array
    {
        $ladder = self::SHIP_FIND_LADDER;
        $topStep = -1;
        foreach ($fleet->units as $entry) {
            if ($entry->amount <= 0) {
                continue;
            }

            if ($entry->unitObject->machine_name === self::SHIP_FIND_LADDER_TOP_SHIP) {
                $step = count($ladder) - 1;
            } else {
                $step = array_search($entry->unitObject->machine_name, $ladder, true);
                if ($step === false) {
                    continue;
                }
            }
            $topStep = max($topStep, $step);
        }

        if ($topStep < 0) {
            $topStep = (int)array_search(self::SHIP_FIND_LADDER_FALLBACK_STEP, $ladder, true);
        }

        return array_slice($ladder, 0, min($topStep + 2, count($ladder)));
    }

    /**
     * Get the price of a ship as counted by ship finds: metal + crystal, deuterium left out.
     *
     * @param UnitObject $ship
     * @return int
     */
    public static function shipFindPrice(UnitObject $ship): int
    {
        return (int)($ship->price->resources->metal->get() + $ship->price->resources->crystal->get());
    }

    /**
     * Roll a find size and its whole-number factor f.
     *
     * @return array{variant: string, f: int}
     */
    public static function rollFindSize(): array
    {
        $variant = (string)AppUtil::selectWeightedRandom(array_map(fn (array $size) => $size['weight'], self::FIND_SIZES));

        /** @var int $min */
        $min = self::FIND_SIZES[$variant]['f_min'];
        /** @var int $max */
        $max = self::FIND_SIZES[$variant]['f_max'];

        return ['variant' => $variant, 'f' => random_int($min, $max)];
    }
}
