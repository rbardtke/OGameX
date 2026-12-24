<?php

namespace OGame\Http\Controllers\Admin;

use Cache;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use OGame\Contracts\Lifeforms;
use OGame\Contracts\Orion;
use OGame\Enums\HighscoreTypeEnum;
use OGame\Facades\AppUtil;
use OGame\Http\Controllers\OGameController;
use OGame\Services\ItemService;
use OGame\Services\OfficerHireService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class ServerSettingsController extends OGameController
{
    /**
     * The number fields without a default: field => [label in t_ingame.admin, lowest value]. The lowest value is what
     * the game can run with: it divides by the speeds, for example, and every player needs a planet.
     *
     * @var array<string, array{string, int}>
     */
    private const array REQUIRED_NUMBERS = [
        'economy_speed' => ['economy_speed', 1],
        'research_speed' => ['research_speed', 1],
        'fleet_speed_war' => ['fleet_speed_war', 1],
        'fleet_speed_holding' => ['fleet_speed_holding', 1],
        'fleet_speed_peaceful' => ['fleet_speed_peaceful', 1],
        'planet_fields_bonus' => ['planet_fields_bonus', 0],
        'basic_income_metal' => ['income_metal', 0],
        'basic_income_crystal' => ['income_crystal', 0],
        'basic_income_deuterium' => ['income_deuterium', 0],
        'basic_income_energy' => ['income_energy', 0],
        'registration_planet_amount' => ['registration_planet_amount', 1],
        'dark_matter_bonus' => ['dm_bonus', 0],
        'debris_field_from_ships' => ['debris_ships', 0],
        'debris_field_from_defense' => ['debris_defense', 0],
        'maximum_moon_chance' => ['moon_chance', 0],
        'number_of_galaxies' => ['galaxy_count', 1],
    ];

    /**
     * The number fields that get their default when left empty, in the same form.
     *
     * @var array<string, array{string, int}>
     */
    private const array OPTIONAL_NUMBERS = [
        'alliance_cooldown_days' => ['alliance_cooldown', 0],
        'dark_matter_regen_amount' => ['dm_regen_amount', 0],
        // The scheduler looks every five minutes, so a shorter period cannot work.
        'dark_matter_regen_period' => ['dm_regen_period', 300],
        'planet_relocation_cost' => ['relocation_cost', 0],
        'planet_relocation_duration' => ['relocation_duration', 0],
        'wreck_field_min_resources_loss' => ['wreck_min_resources', 0],
        'wreck_field_min_fleet_percentage' => ['wreck_min_fleet_pct', 0],
        'wreck_field_lifetime_hours' => ['wreck_lifetime', 0],
        'wreck_field_repair_max_hours' => ['wreck_repair_max', 1],
        'wreck_field_repair_min_minutes' => ['wreck_repair_min', 0],
        'hamill_probability' => ['hamill_probability', 1],
        'bonus_expedition_slots' => ['expedition_bonus_slots', 0],
        'number_of_systems' => ['system_count', 1],
        'orion_lithium_per_dark_matter' => ['orion_lithium_per_dm', 1],
        'lifeform_reset_dark_matter' => ['lifeform_reset_dark_matter', 0],
    ];

    /**
     * The fields that take a fraction, none below 0; empty means their default: field => label in t_ingame.admin.
     *
     * @var array<string, string>
     */
    private const array FRACTIONS = [
        'combat_debris_field_limit' => 'reaper_debris_limit',
        'general_fuel_consumption_reduction' => 'general_fuel_consumption_reduction',
        'expedition_reward_multiplier_resources' => 'expedition_multiplier_res',
        'expedition_reward_multiplier_ships' => 'expedition_multiplier_ships',
        'expedition_reward_multiplier_dark_matter' => 'expedition_multiplier_dm',
        'expedition_reward_multiplier_items' => 'expedition_multiplier_items',
        'expedition_weight_ships' => 'weight_ships',
        'expedition_weight_resources' => 'weight_resources',
        'expedition_weight_delay' => 'weight_delay',
        'expedition_weight_speedup' => 'weight_speedup',
        'expedition_weight_nothing' => 'weight_nothing',
        'expedition_weight_black_hole' => 'weight_black_hole',
        'expedition_weight_pirates' => 'weight_pirates',
        'expedition_weight_aliens' => 'weight_aliens',
        'expedition_weight_dark_matter' => 'weight_dm',
        'expedition_weight_merchant' => 'weight_merchant',
        'expedition_weight_items' => 'weight_items',
        'miner_bonus_resource_production' => 'class_miner_production',
        'miner_bonus_energy' => 'class_miner_energy',
        'miner_bonus_faster_trading_ships' => 'class_miner_trading_speed',
        'miner_bonus_increased_cargo_capacity_for_trading_ships' => 'class_miner_trading_cargo',
        'warrior_bonus_faster_combat_ships' => 'class_warrior_combat_speed',
        'warrior_bonus_faster_recyclers' => 'class_warrior_recycler_speed',
        'warrior_bonus_recycler_cargo_capacity' => 'class_warrior_recycler_cargo',
        'explorer_bonus_increased_research_speed' => 'class_explorer_research',
        'explorer_bonus_increased_expedition_outcome' => 'class_explorer_expedition',
    ];

    /**
     * Shows the server settings page.
     *
     * @param PlayerService $player
     * @param SettingsService $settingsService
     * @return View
     */
    public function index(PlayerService $player, SettingsService $settingsService): View
    {
        return view('ingame.admin.serversettings')->with([
            'fleet_speed_war' => $settingsService->fleetSpeedWar(),
            'fleet_speed_holding' => $settingsService->fleetSpeedHolding(),
            'fleet_speed_peaceful' => $settingsService->fleetSpeedPeaceful(),
            'economy_speed' => $settingsService->economySpeed(),
            'research_speed' => $settingsService->researchSpeed(),
            'basic_income_metal' => $settingsService->basicIncomeMetal(),
            'basic_income_crystal' => $settingsService->basicIncomeCrystal(),
            'basic_income_deuterium' => $settingsService->basicIncomeDeuterium(),
            'basic_income_energy' => $settingsService->basicIncomeEnergy(),
            'registration_planet_amount' => $settingsService->registrationPlanetAmount(),
            'universe_name' => $settingsService->universeName(),
            'planet_fields_bonus' => $settingsService->planetFieldsBonus(),
            'dark_matter_bonus' => $settingsService->darkMatterBonus(),
            'alliance_combat_system_on' => $settingsService->allianceCombatSystemOn(),
            'directives_enabled' => $settingsService->directivesEnabled(),
            'directives_scale_economy' => $settingsService->directivesScaleWithEconomy(),
            'alliance_cooldown_days' => $settingsService->allianceCooldownDays(),
            // The Orion settings section is shown while the Orion module is enabled.
            'orion_enabled' => app(Orion::class)->enabled(),
            'orion_lithium_per_dark_matter' => $settingsService->orionLithiumPerDarkMatter(),
            'orion_chaos_mission_factor' => $settingsService->orionChaosMissionFactor(),
            'orion_ias_extra_fields' => $settingsService->orionIasExtraFields(),
            'orion_show_msu_per_lithium' => $settingsService->orionShowMsuPerLithium(),
            'officer_prices' => resolve(OfficerHireService::class)->prices(),
            'auction_item_rows' => $this->auctionItemRows($settingsService),
            'debris_field_from_ships' => $settingsService->debrisFieldFromShips(),
            'debris_field_from_defense' => $settingsService->debrisFieldFromDefense(),
            'debris_field_deuterium_on' => $settingsService->debrisFieldDeuteriumOn(),
            'wreck_field_min_resources_loss' => $settingsService->wreckFieldMinResourcesLoss(),
            'wreck_field_min_fleet_percentage' => $settingsService->wreckFieldMinFleetPercentage(),
            'wreck_field_lifetime_hours' => $settingsService->wreckFieldLifetimeHours(),
            'wreck_field_repair_max_hours' => $settingsService->wreckFieldRepairMaxHours(),
            'wreck_field_repair_min_minutes' => $settingsService->wreckFieldRepairMinMinutes(),
            'maximum_moon_chance' => $settingsService->maximumMoonChance(),
            'ignore_empty_systems_on' => $settingsService->ignoreEmptySystemsOn(),
            'ignore_inactive_systems_on' => $settingsService->ignoreInactiveSystemsOn(),
            'number_of_galaxies' => $settingsService->numberOfGalaxies(),
            'number_of_systems' => $settingsService->numberOfSystems(),
            'donut_galaxy' => $settingsService->galaxyWrapAround(),
            'donut_system' => $settingsService->systemWrapAround(),
            'battle_engine' => $settingsService->battleEngine(),
            'dark_matter_regen_enabled' => (bool)$settingsService->get('dark_matter_regen_enabled', 0),
            'dark_matter_regen_amount' => (int)$settingsService->get('dark_matter_regen_amount', 150000),
            'dark_matter_regen_period' => (int)$settingsService->get('dark_matter_regen_period', 604800),
            'planet_relocation_cost' => (int)$settingsService->get('planet_relocation_cost', 240000),
            'planet_relocation_duration' => (int)$settingsService->get('planet_relocation_duration', 86400),
            'bonus_expedition_slots' => $settingsService->bonusExpeditionSlots(),
            'expedition_reward_multiplier_resources' => $settingsService->expeditionRewardMultiplierResources(),
            'expedition_reward_multiplier_ships' => $settingsService->expeditionRewardMultiplierShips(),
            'expedition_reward_multiplier_dark_matter' => $settingsService->expeditionRewardMultiplierDarkMatter(),
            'expedition_reward_multiplier_items' => $settingsService->expeditionRewardMultiplierItems(),
            'expedition_weight_ships' => $settingsService->expeditionWeightShips(),
            'expedition_weight_resources' => $settingsService->expeditionWeightResources(),
            'expedition_weight_delay' => $settingsService->expeditionWeightDelay(),
            'expedition_weight_speedup' => $settingsService->expeditionWeightSpeedup(),
            'expedition_weight_nothing' => $settingsService->expeditionWeightNothing(),
            'expedition_weight_black_hole' => $settingsService->expeditionWeightBlackHole(),
            'expedition_weight_pirates' => $settingsService->expeditionWeightPirates(),
            'expedition_weight_aliens' => $settingsService->expeditionWeightAliens(),
            'expedition_weight_dark_matter' => $settingsService->expeditionWeightDarkMatter(),
            'expedition_weight_merchant' => $settingsService->expeditionWeightMerchant(),
            'expedition_weight_items' => $settingsService->expeditionWeightItems(),
            'hamill_probability' => $settingsService->hamillManoeuvreChance(),
            'general_fuel_consumption_reduction' => $settingsService->generalFuelConsumptionReduction(),
            'highscore_admin_visible' => $settingsService->highscoreAdminVisible(),
            'admins_play_as_normal_players' => $settingsService->adminsPlayAsNormalPlayers(),
            'miner_bonus_resource_production' => $settingsService->minerBonusResourceProduction(),
            'miner_bonus_energy' => $settingsService->minerBonusEnergy(),
            'miner_bonus_faster_trading_ships' => $settingsService->minerBonusFasterTradingShips(),
            'miner_bonus_increased_cargo_capacity_for_trading_ships' => $settingsService->minerBonusIncreasedCargoCapacityForTradingShips(),
            'warrior_bonus_faster_combat_ships' => $settingsService->warriorBonusFasterCombatShips(),
            'warrior_bonus_faster_recyclers' => $settingsService->warriorBonusFasterRecyclers(),
            'warrior_bonus_recycler_cargo_capacity' => $settingsService->warriorBonusRecyclerCargoCapacity(),
            'explorer_bonus_increased_research_speed' => $settingsService->explorerBonusIncreasedResearchSpeed(),
            'explorer_bonus_increased_expedition_outcome' => $settingsService->explorerBonusIncreasedExpeditionOutcome(),
            'combat_debris_field_limit' => $settingsService->combatDebrisFieldLimit(),
            // The lifeform settings section is shown while the Lifeform module is enabled.
            'lifeforms_enabled' => app(Lifeforms::class)->enabled(),
            'lifeform_population_required' => $settingsService->lifeformPopulationRequired(),
            'lifeform_reset_dark_matter' => $settingsService->lifeformResetDarkMatter(),
        ]);
    }

    /**
     * Updates the server settings; with a bad value in any field nothing is saved.
     *
     * @param SettingsService $settingsService
     * @return RedirectResponse
     */
    public function update(SettingsService $settingsService): RedirectResponse
    {
        $this->validateFields();

        if (request()->has('universe_name')) {
            $universeName = mb_substr(trim((string)request('universe_name')), 0, 20);
            if ($universeName !== '') {
                $settingsService->set('universe_name', $universeName);
            }
        }

        $settingsService->set('fleet_speed_war', request('fleet_speed_war'));
        $settingsService->set('fleet_speed_holding', request('fleet_speed_holding'));
        $settingsService->set('fleet_speed_peaceful', request('fleet_speed_peaceful'));
        $settingsService->set('economy_speed', request('economy_speed'));
        $settingsService->set('research_speed', request('research_speed'));

        $settingsService->set('basic_income_metal', request('basic_income_metal'));
        $settingsService->set('basic_income_crystal', request('basic_income_crystal'));
        $settingsService->set('basic_income_deuterium', request('basic_income_deuterium'));
        $settingsService->set('basic_income_energy', request('basic_income_energy'));

        $settingsService->set('registration_planet_amount', request('registration_planet_amount'));

        $settingsService->set('planet_fields_bonus', request('planet_fields_bonus'));
        $settingsService->set('dark_matter_bonus', request('dark_matter_bonus'));
        $settingsService->set('alliance_combat_system_on', request('alliance_combat_system_on', 0));
        $settingsService->set('directives_enabled', request('directives_enabled', 0) ? 1 : 0);
        $settingsService->set('directives_scale_economy', request('directives_scale_economy', 0) ? 1 : 0);
        $settingsService->set('alliance_cooldown_days', request('alliance_cooldown_days', 3));
        // Orion settings (Orion module): only on the form while the module is enabled, so a save with the module
        // off keeps them.
        if (app(Orion::class)->enabled()) {
            $settingsService->set('orion_lithium_per_dark_matter', max(1, (int)request('orion_lithium_per_dark_matter', 546)));
            $settingsService->set('orion_chaos_mission_factor', (int)request('orion_chaos_mission_factor', 25) === 32 ? 32 : 25);
            $settingsService->set('orion_ias_extra_fields', request('orion_ias_extra_fields', 0) ? 1 : 0);
            $settingsService->set('orion_show_msu_per_lithium', request('orion_show_msu_per_lithium', 0) ? 1 : 0);
        }
        foreach (OfficerHireService::PRICES as $officer => $durations) {
            foreach (array_keys($durations) as $duration) {
                $price = request('officer_prices.' . $officer . '.' . $duration);
                if (is_numeric($price)) {
                    $settingsService->set(OfficerHireService::settingKey($officer, $duration), max(0, (int)$price));
                }
            }
        }
        if (request()->has('auction_items_present')) {
            $allowed = array_values(array_intersect(array_keys(ItemService::items()), array_filter((array)request('auction_items', []), 'is_string')));
            $settingsService->set('auction_items', (string)json_encode([...$allowed, ...$this->auctionItemsNotOnTheForm($settingsService)]));
        }
        $settingsService->set('debris_field_from_ships', request('debris_field_from_ships'));
        $settingsService->set('debris_field_from_defense', request('debris_field_from_defense'));
        $settingsService->set('debris_field_deuterium_on', request('debris_field_deuterium_on', 0));
        $settingsService->set('wreck_field_min_resources_loss', request('wreck_field_min_resources_loss', 150000));
        $settingsService->set('wreck_field_min_fleet_percentage', request('wreck_field_min_fleet_percentage', 5));
        $settingsService->set('wreck_field_lifetime_hours', request('wreck_field_lifetime_hours', 72));
        $settingsService->set('wreck_field_repair_max_hours', request('wreck_field_repair_max_hours', 12));
        $settingsService->set('wreck_field_repair_min_minutes', request('wreck_field_repair_min_minutes', 30));
        $settingsService->set('maximum_moon_chance', request('maximum_moon_chance'));

        $settingsService->set('ignore_empty_systems_on', request('ignore_empty_systems_on', 0));
        $settingsService->set('ignore_inactive_systems_on', request('ignore_inactive_systems_on', 0));
        $settingsService->set('number_of_galaxies', request('number_of_galaxies'));
        $settingsService->set('number_of_systems', max(1, (int)request('number_of_systems', 499)));
        $settingsService->set('donut_galaxy', request('donut_galaxy', 0));
        $settingsService->set('donut_system', request('donut_system', 0));

        $settingsService->set('battle_engine', request('battle_engine'));

        $settingsService->set('dark_matter_regen_enabled', request('dark_matter_regen_enabled', 0));
        $settingsService->set('dark_matter_regen_amount', request('dark_matter_regen_amount', 150000));
        $settingsService->set('dark_matter_regen_period', request('dark_matter_regen_period', 604800));
        $settingsService->set('planet_relocation_cost', request('planet_relocation_cost', 240000));
        $settingsService->set('planet_relocation_duration', request('planet_relocation_duration', 86400));

        $settingsService->set('bonus_expedition_slots', request('bonus_expedition_slots', 0));
        $settingsService->set('expedition_reward_multiplier_resources', request('expedition_reward_multiplier_resources', 1.0));
        $settingsService->set('expedition_reward_multiplier_ships', request('expedition_reward_multiplier_ships', 1.0));
        $settingsService->set('expedition_reward_multiplier_dark_matter', request('expedition_reward_multiplier_dark_matter', 1.0));
        $settingsService->set('expedition_reward_multiplier_items', request('expedition_reward_multiplier_items', 1.0));
        $settingsService->set('expedition_weight_ships', request('expedition_weight_ships', 17));
        $settingsService->set('expedition_weight_resources', request('expedition_weight_resources', 35));
        $settingsService->set('expedition_weight_delay', request('expedition_weight_delay', 7.5));
        $settingsService->set('expedition_weight_speedup', request('expedition_weight_speedup', 2.75));
        $settingsService->set('expedition_weight_nothing', request('expedition_weight_nothing', 25));
        $settingsService->set('expedition_weight_black_hole', request('expedition_weight_black_hole', 0.2));
        $settingsService->set('expedition_weight_pirates', request('expedition_weight_pirates', 3));
        $settingsService->set('expedition_weight_aliens', request('expedition_weight_aliens', 1.5));
        $settingsService->set('expedition_weight_dark_matter', request('expedition_weight_dark_matter', 7.5));
        $settingsService->set('expedition_weight_merchant', request('expedition_weight_merchant', 0.4));
        $settingsService->set('expedition_weight_items', request('expedition_weight_items', 0));

        $settingsService->set('combat_debris_field_limit', (string)min(1, max(0, (float)request('combat_debris_field_limit', '0.25'))));

        $settingsService->set('hamill_manoeuvre_chance', max(1, (int)request('hamill_probability', 1000)));
        $settingsService->set('general_fuel_consumption_reduction', (string)max(0.0, min(0.9, (float)request('general_fuel_consumption_reduction', 0.5))));

        $settingsService->set('highscore_admin_visible', request('highscore_admin_visible', 0));
        $settingsService->set('admins_play_as_normal_players', request('admins_play_as_normal_players', 0));

        // Class bonus values (fractions, e.g. 0.25 = +25%).
        $classBonusDefaults = [
            'miner_bonus_resource_production' => '0.25',
            'miner_bonus_energy' => '0.1',
            'miner_bonus_faster_trading_ships' => '1',
            'miner_bonus_increased_cargo_capacity_for_trading_ships' => '0.25',
            'warrior_bonus_faster_combat_ships' => '1',
            'warrior_bonus_faster_recyclers' => '1',
            'warrior_bonus_recycler_cargo_capacity' => '0.2',
            'explorer_bonus_increased_research_speed' => '0.25',
            'explorer_bonus_increased_expedition_outcome' => '0.5',
        ];
        foreach ($classBonusDefaults as $key => $default) {
            $settingsService->set($key, (string)max(0, (float)request($key, $default)));
        }
        // Lifeform settings (Lifeform module): only on the form while the module is enabled, so a save with the
        // module off keeps them.
        if (app(Lifeforms::class)->enabled()) {
            $settingsService->set('lifeform_population_required', request('lifeform_population_required', 0));
            $settingsService->set('lifeform_reset_dark_matter', (string)max(0, (int)request('lifeform_reset_dark_matter', 0)));
        }

        // Clear highscore cache when admin visibility setting changes
        $this->clearHighscoreCache();

        return redirect()->route('admin.serversettings.index')->with('success', __('Changes saved!'));
    }

    /**
     * Checks every number of the form; a bad one sends the admin back with a message that names the field.
     */
    private function validateFields(): void
    {
        $rules = ['battle_engine' => ['required', 'in:rust,php'], 'officer_prices.*.*' => ['nullable', 'integer', 'min:0']];
        $labels = ['battle_engine' => 'battle_engine', 'officer_prices.*.*' => 'section_officers'];
        foreach (self::REQUIRED_NUMBERS as $field => [$label, $min]) {
            $rules[$field] = ['required', 'integer', 'min:' . $min];
            $labels[$field] = $label;
        }
        foreach (self::OPTIONAL_NUMBERS as $field => [$label, $min]) {
            $rules[$field] = ['nullable', 'integer', 'min:' . $min];
            $labels[$field] = $label;
        }
        foreach (self::FRACTIONS as $field => $label) {
            $rules[$field] = ['nullable', 'numeric', 'min:0'];
            $labels[$field] = $label;
        }

        request()->validate($rules, [], array_map(static fn (string $label): string => rtrim((string)__('t_ingame.admin.' . $label), ':.'), $labels));
    }

    /**
     * Items in the auction pool that do not exist now, such as those of a disabled module: the form cannot show them,
     * so a save keeps them.
     *
     * @return array<int, string>
     */
    private function auctionItemsNotOnTheForm(SettingsService $settingsService): array
    {
        $stored = json_decode($settingsService->get('auction_items', ''), true);

        return is_array($stored) ? array_values(array_diff(array_filter($stored, 'is_string'), array_keys(ItemService::items()))) : [];
    }

    /**
     * Clear all highscore-related cache entries.
     */
    private function clearHighscoreCache(): void
    {
        // Clear player count cache for both admin visible states
        Cache::forget('highscore-player-count-0');
        Cache::forget('highscore-player-count-1');

        // Clear highscore list cache for all types and pages (up to 100 pages should cover most cases)
        foreach (HighscoreTypeEnum::cases() as $type) {
            for ($page = 1; $page <= 100; $page++) {
                Cache::forget(sprintf('highscores-%s-%d-0', $type->name, $page));
                Cache::forget(sprintf('highscores-%s-%d-1', $type->name, $page));
            }
        }
    }

    /**
     * Rows of the Auctioneer item list: one per item type, with each of its items and whether it can be auctioned.
     *
     * @return array<int, array{title: string, items: array<int, array{ref: string, duration: string, rarity: string, allowed: bool}>}>
     */
    private function auctionItemRows(SettingsService $settingsService): array
    {
        $allowed = array_flip($settingsService->auctionItemPool());
        $rows = [];
        foreach (ItemService::items() as $ref => $item) {
            $rows[$item['type']]['title'] = __('t_items.' . $item['type'] . '.title');
            $rows[$item['type']]['items'][] = [
                'ref' => $ref,
                'duration' => $item['duration'] === null ? __('t_ingame.admin.auction_item_permanent') : ($item['duration'] === 0 ? __('t_ingame.admin.auction_item_instant') : AppUtil::formatTimeDuration($item['duration'])),
                'rarity' => $item['rarity'],
                'allowed' => isset($allowed[$ref]),
            ];
        }
        foreach ($rows as &$row) {
            usort($row['items'], fn (array $a, array $b): int => ItemService::items()[$a['ref']]['duration'] <=> ItemService::items()[$b['ref']]['duration']);
        }

        return array_values($rows);
    }
}
