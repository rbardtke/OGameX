<?php

namespace Modules\Orion\GameConstants;

/**
 * Orion booster items (live, December 2026): bought with Dark Matter, active for 7, 30 or 90 days.
 *
 * - Anomaly Computer: the level of new anomaly missions is rolled within a range of the scan level
 *   instead of the usual ±20%. Only the Gold tier (100% – 140%) is known.
 * - Lithium Production: the scanners' Lithium production is multiplied; the extra Lithium costs no
 *   extra resources. Only Epic ×2 is known.
 * - Orion Resource Booster: the metal, crystal and deuterium received as Orion rewards +10% to +40%.
 * - Orion Ship Booster: the number of ships received as Orion rewards +10% to +40%.
 *
 * The Resource Booster adds its percent to the Control Centre bonus (live, see REWARD_BOOSTERS_MULTIPLY).
 * Unknown, so assumed: that the Ship Booster adds to the Recovery Centre bonus the same way, that the
 * Lithium booster leaves storage capacity and claim costs alone, and that a second booster of a kind
 * already active is refused unless it is the same item, which extends it.
 */
final class OrionBoosterConstants
{
    public const string KIND_ANOMALY_COMPUTER = 'anomaly_computer';
    public const string KIND_LITHIUM_PRODUCTION = 'lithium_production';
    public const string KIND_RESOURCE = 'resource';
    public const string KIND_SHIP = 'ship';

    /**
     * Durations an item exists in, in days. Live.
     *
     * @var array<int>
     */
    public const array DURATIONS_DAYS = [7, 30, 90];

    /**
     * Reward booster steps in percent (resource and ship). Live.
     *
     * @var array<int>
     */
    public const array REWARD_BOOSTER_PERCENTS = [10, 15, 20, 25, 30, 35, 40];

    /**
     * Live: a reward booster adds its percent to the Control Centre bonus (1.64 + 0.4) rather than
     * multiplying it (1.64 × 1.4); an overview shows 112% + 40% = 152%. Kept as a switch in case live
     * changes the rule. The Ship Booster is assumed to add to the Recovery Centre bonus the same way.
     */
    public const bool REWARD_BOOSTERS_MULTIPLY = false;

    /**
     * Fixed items: key => kind and effect. The reward boosters are added by items().
     *
     * - anomaly_computer: [low, high] share of the scan level the offer level is rolled in. Live (Gold).
     * - lithium_production: factor on the Lithium produced. Live (Epic ×2).
     *
     * @var array<string, array{kind: string, level_range?: array{0: float, 1: float}, factor?: float}>
     */
    private const array FIXED_ITEMS = [
        'anomaly_computer_gold' => ['kind' => self::KIND_ANOMALY_COMPUTER, 'level_range' => [1.0, 1.4]],
        'lithium_production_epic_x2' => ['kind' => self::KIND_LITHIUM_PRODUCTION, 'factor' => 2.0],
    ];

    /**
     * Dark Matter prices known from live, item => [days => price]. The other prices are unknown.
     *
     * @var array<string, array<int, int>>
     */
    public const array PRICES = [
        'anomaly_computer_gold' => [30 => 1_000_000],
        'lithium_production_epic_x2' => [7 => 250_000],
        'orion_resource_booster_40' => [90 => 2_000_000],
        'orion_ship_booster_40' => [30 => 450_000],
    ];

    /**
     * The highest item of every kind (used by the simulation).
     *
     * @var array<string>
     */
    public const array HIGHEST = ['anomaly_computer_gold', 'lithium_production_epic_x2', 'orion_resource_booster_40', 'orion_ship_booster_40'];

    /**
     * Every item: key => kind and effect (reward boosters: factor = 1 + percent / 100).
     *
     * @return array<string, array{kind: string, level_range?: array{0: float, 1: float}, factor?: float, percent?: int}>
     */
    public static function items(): array
    {
        $items = self::FIXED_ITEMS;
        foreach (self::REWARD_BOOSTER_PERCENTS as $percent) {
            $items['orion_resource_booster_' . $percent] = ['kind' => self::KIND_RESOURCE, 'factor' => 1 + $percent / 100, 'percent' => $percent];
            $items['orion_ship_booster_' . $percent] = ['kind' => self::KIND_SHIP, 'factor' => 1 + $percent / 100, 'percent' => $percent];
        }

        return $items;
    }
}
