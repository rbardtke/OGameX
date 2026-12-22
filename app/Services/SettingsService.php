<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use OGame\Contracts\Lifeforms;
use OGame\Contracts\Orion;
use OGame\Factories\GameMissionFactory;
use OGame\GameConstants\AuctionConstants;
use OGame\GameConstants\UniverseConstants;
use OGame\Models\Setting;

/**
 * Class SettingsService.
 *
 * SettingsService object.
 *
 * @package OGame\Services
 */
class SettingsService
{
    /**
     * Array of setting objects.
     *
     * @var array<string, Setting>
     */
    private array $settings = [];

    /**
     * SettingsService constructor.
     */
    public function __construct()
    {
    }

    /**
     * Load all settings from database and cache locally.
     *
     * @return void
     */
    private function loadFromDatabase(): void
    {
        $settings = Setting::all();
        foreach ($settings as $setting) {
            $this->settings[$setting->key] = $setting;
        }
    }

    /**
     * Get a setting value by key.
     *
     * @param string $key
     * @param string|int $default
     * @return string
     */
    public function get(string $key, string|int $default = ''): string
    {
        // When a setting is accessed, load everything from database.
        // We do it here instead of in constructor so call to database
        // is only made when something on the page actually accesses
        // a settings value.
        if (empty($this->settings)) {
            $this->loadFromDatabase();
        }

        // If it doesn't exist, return default.
        if (empty($this->settings[$key])) {
            return (string)$default;
        }

        return $this->settings[$key]->value;
    }

    /**
     * Set a setting value by key.
     *
     * @param string $key
     * @param string|int $value
     * @return void
     */
    public function set(string $key, string|int $value): void
    {
        // When a setting is accessed, load everything from database.
        // We do it here instead of in constructor so call to database
        // is only made when something on the page actually accesses
        // a settings value.
        if (empty($this->settings)) {
            $this->loadFromDatabase();
        }

        // Check if to be saved value is actually different from current one.
        $currentValue = $this->get($key, '');
        if (!empty($currentValue) && $currentValue === $value) {
            // To be saved value is same as current value, skip update to prevent unnecessary db call.
            return;
        }

        $updated_setting = Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        $this->settings[$key] = $updated_setting;
    }

    /**
     * Returns the fleet speed setting.
     *
     * @return int
     */
    public function fleetSpeed(): int
    {
        return (int)$this->get('fleet_speed', 1);
    }

    /**
     * Returns the war fleet speed setting.
     *
     * @return int
     */
    public function fleetSpeedWar(): int
    {
        return (int)$this->get('fleet_speed_war', 1);
    }

    /**
     * Returns the holding fleet speed setting.
     *
     * @return int
     */
    public function fleetSpeedHolding(): int
    {
        return (int)$this->get('fleet_speed_holding', 1);
    }

    /**
     * Returns the peaceful fleet speed setting.
     *
     * @return int
     */
    public function fleetSpeedPeaceful(): int
    {
        return (int)$this->get('fleet_speed_peaceful', 1);
    }

    /**
     * Returns the fleet speed setting.
     *
     * @return int
     */
    public function economySpeed(): int
    {
        return (int)$this->get('economy_speed', 1);
    }

    /**
     * Returns the fleet speed setting.
     *
     * @return int
     */
    public function researchSpeed(): int
    {
        return (int)$this->get('research_speed', 1);
    }

    /**
     * Returns the basic income metal setting.
     *
     * @return int
     */
    public function basicIncomeMetal(): int
    {
        return (int)$this->get('basic_income_metal', 30);
    }

    /**
     * Returns the basic income crystal setting.
     *
     * @return int
     */
    public function basicIncomeCrystal(): int
    {
        return (int)$this->get('basic_income_crystal', 15);
    }

    /**
     * Returns the basic income deuterium setting.
     *
     * @return int
     */
    public function basicIncomeDeuterium(): int
    {
        return (int)$this->get('basic_income_deuterium', 0);
    }

    /**
     * Returns the basic income energy setting.
     *
     * @return int
     */
    public function basicIncomeEnergy(): int
    {
        return (int)$this->get('basic_income_energy', 0);
    }

    /**
     * Returns the amount of planets that should be created for a new player
     * upon registration. Defaults to 1.
     *
     * @return int
     */
    public function registrationPlanetAmount(): int
    {
        return (int)$this->get('registration_planet_amount', 1);
    }

    /**
     * Returns the amount of planet fields bonus given upon planet creation.
     *
     * @return int
     */
    public function planetFieldsBonus(): int
    {
        return (int)$this->get('planet_fields_bonus', 0);
    }

    /**
     * Returns the amount of dark matter given for a new player.
     *
     * @return int
     */
    public function darkMatterBonus(): int
    {
        return (int)$this->get('dark_matter_bonus', 8000);
    }

    /**
     * Returns the status of the Alliance Combat System.
     *
     * @return int
     */
    public function allianceCombatSystemOn(): int
    {
        return (int)$this->get('alliance_combat_system_on', 1);
    }

    /**
     * Whether Directives (the guided tasks with rewards) are on. Off by default.
     */
    public function directivesEnabled(): bool
    {
        return (bool)$this->get('directives_enabled', 0);
    }

    /**
     * Whether Directives' resource rewards are multiplied by the economy speed. Off by default.
     */
    public function directivesScaleWithEconomy(): bool
    {
        return (bool)$this->get('directives_scale_economy', 0);
    }

    /**
     * Returns whether Orion (the Interstellar Anomaly Scanner, Lithium and the Control Centre) is enabled in this
     * universe: whether the Orion module is enabled (off by default; live OGame has Orion only on universes opened
     * from 6 Nov 2026). The module binds the Orion contract while it is enabled; without it core uses NullOrion.
     * There is no separate setting.
     *
     * @return bool
     */
    public function orionEnabled(): bool
    {
        return app(Orion::class)->enabled();
    }

    /**
     * Returns how much Lithium one Dark Matter buys (Orion). About 546 after the beta18 rework
     * (players), so it is a setting.
     *
     * @return int
     */
    public function orionLithiumPerDarkMatter(): int
    {
        return (int)$this->get('orion_lithium_per_dark_matter', 546);
    }

    /**
     * Type factor of the Chaos Mission anomaly in the reward formula: 25 (live: logged Chaos Mission offers fit 25
     * exactly once the Control Centre bonus is taken out; a community guide's table agrees) or 32 (players' figures,
     * kept to compare).
     *
     * @return int
     */
    public function orionChaosMissionFactor(): int
    {
        return (int)$this->get('orion_chaos_mission_factor', 25) === 32 ? 32 : 25;
    }

    /**
     * Whether planets get the extra fields live gives for the Interstellar Anomaly Scanner (Orion). On by default.
     */
    public function orionIasExtraFields(): bool
    {
        return (bool)$this->get('orion_ias_extra_fields', 1);
    }

    /**
     * Whether Orion offers and missions show their value per Lithium in MSU (3:2:1). Not in the live game; off by
     * default.
     */
    public function orionShowMsuPerLithium(): bool
    {
        return (bool)$this->get('orion_show_msu_per_lithium', 0);
    }

    /**
     * Item references the Auctioneer can offer (admin setting). Unset: AuctionConstants::DEFAULT_POOL. Unknown references
     * are dropped.
     *
     * @return array<int, string>
     */
    public function auctionItemPool(): array
    {
        $raw = $this->get('auction_items', '');
        $refs = $raw === '' ? null : json_decode($raw, true);
        $refs = is_array($refs) ? array_filter($refs, 'is_string') : AuctionConstants::DEFAULT_POOL;

        return array_values(array_intersect(array_keys(ItemService::items()), $refs));
    }

    /**
     * Returns the alliance cooldown period in days.
     * This is the number of days a player must wait after leaving an alliance
     * before they can create or join another alliance.
     *
     * @return int
     */
    public function allianceCooldownDays(): int
    {
        return (int)$this->get('alliance_cooldown_days', 3);
    }

    /**
     * Returns the percentage of debris field generated from destroyed ships.
     *
     * @return int
     */
    public function debrisFieldFromShips(): int
    {
        return (int)$this->get('debris_field_from_ships', 30);
    }

    /**
     * Returns the percentage of debris field generated from destroyed defensive structures.
     *
     * @return int
     */
    public function debrisFieldFromDefense(): int
    {
        return (int)$this->get('debris_field_from_defense', 0);
    }

    /**
     * Returns the minimum resource loss required for wreck field formation.
     *
     * @return int
     */
    public function wreckFieldMinResourcesLoss(): int
    {
        return (int)$this->get('wreck_field_min_resources_loss', 150000);
    }

    /**
     * Returns the minimum fleet percentage that must be destroyed for wreck field formation.
     *
     * @return int
     */
    public function wreckFieldMinFleetPercentage(): int
    {
        return (int)$this->get('wreck_field_min_fleet_percentage', 5);
    }

    /**
     * Returns the lifetime of wreck fields in hours.
     *
     * @return int
     */
    public function wreckFieldLifetimeHours(): int
    {
        return (int)$this->get('wreck_field_lifetime_hours', 72);
    }

    /**
     * Returns the maximum repair time in hours for wreck fields.
     *
     * @return int
     */
    public function wreckFieldRepairMaxHours(): int
    {
        return (int)$this->get('wreck_field_repair_max_hours', 12);
    }

    /**
     * Returns the minimum repair time in minutes for wreck fields.
     *
     * @return int
     */
    public function wreckFieldRepairMinMinutes(): int
    {
        return (int)$this->get('wreck_field_repair_min_minutes', 30);
    }

    /**
     * Returns the status of Deuterium in debris fields.
     *
     * @return int
     */
    public function debrisFieldDeuteriumOn(): int
    {
        return (int)$this->get('debris_field_deuterium_on', 0);
    }

    /**
     * Returns the maximum percentage chance of a moon forming after battle.
     *
     * @return int
     */
    public function maximumMoonChance(): int
    {
        return (int)$this->get('maximum_moon_chance', 20);
    }

    /**
     * Returns the status of ignoring empty systems.
     *
     * @return int
     */
    public function ignoreEmptySystemsOn(): int
    {
        return (int)$this->get('ignore_empty_systems_on', 0);
    }

    /**
     * Returns the status of ignoring inactive systems.
     *
     * @return int
     */
    public function ignoreInactiveSystemsOn(): int
    {
        return (int)$this->get('ignore_inactive_systems_on', 0);
    }

    /**
     * Returns the number of galaxies in the universe.
     *
     * @return int
     */
    public function numberOfGalaxies(): int
    {
        return (int)$this->get('number_of_galaxies', 9);
    }

    /**
     * Returns the number of systems per galaxy (serverData systems, default 499).
     *
     * @return int
     */
    public function numberOfSystems(): int
    {
        return max(1, (int)$this->get('number_of_systems', UniverseConstants::MAX_SYSTEM_COUNT));
    }

    /**
     * Returns whether galaxies wrap around: the last galaxy is next to the first one
     * (serverData donutGalaxy, default on).
     *
     * @return bool
     */
    public function galaxyWrapAround(): bool
    {
        return (bool)$this->get('donut_galaxy', 1);
    }

    /**
     * Returns whether systems wrap around: the last system is next to the first one
     * (serverData donutSystem, default on).
     *
     * @return bool
     */
    public function systemWrapAround(): bool
    {
        return (bool)$this->get('donut_system', 1);
    }

    /**
     * Returns the name of the universe.
     *
     * @return string
     */
    public function universeName(): string
    {
        return $this->get('universe_name', "Universe");
    }

    /**
     * Returns the battle engine setting.
     *
     * @return string
     */
    public function battleEngine(): string
    {
        return $this->get('battle_engine', 'rust');
    }

    /**
     * Returns the configured attack block end timestamp.
     *
     * @return int
     */
    public function attackBlockUntil(): int
    {
        return (int)$this->get('attack_block_until', 0);
    }

    /**
     * Returns whether the server-wide attack block is currently active.
     *
     * @return bool
     */
    public function attackBlockActive(): bool
    {
        $until = $this->attackBlockUntil();

        return $until > Date::now()->timestamp;
    }

    /**
     * Returns whether the given mission type is blocked by attack block.
     *
     * @param int $missionType
     * @return bool
     */
    public function missionBlockedByAttackBlock(int $missionType): bool
    {
        return $this->attackBlockActive() && GameMissionFactory::getMissionById($missionType, [])->isBlockedByServerAttackBlock();
    }

    /**
     * Returns if expedition failed outcome is enabled.
     *
     * @return bool
     */
    public function expeditionFailedEnabled(): bool
    {
        return (bool)$this->get('expedition_failed', 1);
    }

    /**
     * Returns if expedition failed and delay outcome is enabled.
     *
     * @return bool
     */
    public function expeditionFailedAndDelayEnabled(): bool
    {
        return (bool)$this->get('expedition_failed_and_delay', 1);
    }

    /**
     * Returns if expedition failed and speedup outcome is enabled.
     *
     * @return bool
     */
    public function expeditionFailedAndSpeedupEnabled(): bool
    {
        return (bool)$this->get('expedition_failed_and_speedup', 1);
    }

    /**
     * Returns if expedition gain ships outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainShipsEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_ships', 1);
    }

    /**
     * Returns if expedition gain dark matter outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainDarkMatterEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_dark_matter', 1);
    }

    /**
     * Returns if expedition gain resources outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainResourcesEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_resources', 1);
    }

    /**
     * Returns if expedition gain merchant trade outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainMerchantTradeEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_merchant_trade', 1);
    }

    /**
     * Returns if expedition gain item outcome is enabled.
     *
     * @return bool
     */
    public function expeditionGainItemEnabled(): bool
    {
        return (bool)$this->get('expedition_gain_item', 1);
    }

    /**
     * Returns if expedition loss of fleet outcome is enabled.
     *
     * @return bool
     */
    public function expeditionLossOfFleetEnabled(): bool
    {
        return (bool)$this->get('expedition_loss_of_fleet', 1);
    }

    /**
     * Returns if expedition battle outcome is enabled.
     *
     * @return bool
     */
    public function expeditionBattleEnabled(): bool
    {
        return (bool)$this->get('expedition_battle', 1);
    }

    /**
     * Returns the defense repair rate percentage (0-100).
     * After a battle, destroyed defenses have this percentage chance of being repaired.
     * Default is 70% as per official game rules.
     *
     * @return int
     */
    public function defenseRepairRate(): int
    {
        return (int)$this->get('defense_repair_rate', 70);
    }

    /**
     * Returns the bonus expedition slots setting.
     *
     * @return int
     */
    public function bonusExpeditionSlots(): int
    {
        return (int)$this->get('bonus_expedition_slots', 0);
    }

    /**
     * Returns the expedition rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardsMultiplier(): float
    {
        return (float)$this->get('expedition_rewards_multiplier', '1.0');
    }

    /**
     * Returns the Collector's mine production bonus as a fraction (default 0.25: +25%).
     * Key named after serverData's minerBonus* fields; the exact serverData field name is unverified.
     *
     * @return float
     */
    public function minerBonusResourceProduction(): float
    {
        return (float)$this->get('miner_bonus_resource_production', '0.25');
    }

    /**
     * Returns the Collector's energy production bonus as a fraction (default 0.1: +10%).
     * Key named after serverData's minerBonus* fields; the exact serverData field name is unverified.
     *
     * @return float
     */
    public function minerBonusEnergy(): float
    {
        return (float)$this->get('miner_bonus_energy', '0.1');
    }

    /**
     * Returns the Collector's Small/Large Cargo speed bonus as a fraction (serverData
     * minerBonusFasterTradingShips, default 1: +100%).
     *
     * @return float
     */
    public function minerBonusFasterTradingShips(): float
    {
        return (float)$this->get('miner_bonus_faster_trading_ships', '1');
    }

    /**
     * Returns the Collector's Small/Large Cargo cargo bonus as a fraction (serverData
     * minerBonusIncreasedCargoCapacityForTradingShips, default 0.25: +25%).
     *
     * @return float
     */
    public function minerBonusIncreasedCargoCapacityForTradingShips(): float
    {
        return (float)$this->get('miner_bonus_increased_cargo_capacity_for_trading_ships', '0.25');
    }

    /**
     * Returns the General's combat ship speed bonus as a fraction (serverData
     * warriorBonusFasterCombatShips, default 1: +100%).
     *
     * @return float
     */
    public function warriorBonusFasterCombatShips(): float
    {
        return (float)$this->get('warrior_bonus_faster_combat_ships', '1');
    }

    /**
     * Returns the General's Recycler speed bonus as a fraction (serverData
     * warriorBonusFasterRecyclers, default 1: +100%).
     *
     * @return float
     */
    public function warriorBonusFasterRecyclers(): float
    {
        return (float)$this->get('warrior_bonus_faster_recyclers', '1');
    }

    /**
     * Returns the General's Recycler and Pathfinder cargo bonus as a fraction (serverData
     * warriorBonusRecyclerCargoCapacity, default 0.2: +20%).
     *
     * @return float
     */
    public function warriorBonusRecyclerCargoCapacity(): float
    {
        return (float)$this->get('warrior_bonus_recycler_cargo_capacity', '0.2');
    }

    /**
     * Returns the Discoverer's research time reduction as a fraction (serverData
     * explorerBonusIncreasedResearchSpeed, default 0.25: -25% research time).
     *
     * @return float
     */
    public function explorerBonusIncreasedResearchSpeed(): float
    {
        return (float)$this->get('explorer_bonus_increased_research_speed', '0.25');
    }

    /**
     * Returns the share of the whole debris field each side's Reapers harvest after a battle
     * (serverData combatDebrisFieldLimit, default 0.25). Confidence: serverData (value);
     * the before-plunder order and per-side cap follow the combat simulator (sim).
     *
     * @return float
     */
    public function combatDebrisFieldLimit(): float
    {
        return (float)$this->get('combat_debris_field_limit', '0.25');
    }

    /**
     * Returns the Discoverer's bonus on expedition finds as a fraction (serverData
     * explorerBonusIncreasedExpeditionOutcome, live default 0.5: finds × 1.5).
     *
     * @return float
     */
    public function explorerBonusIncreasedExpeditionOutcome(): float
    {
        return (float)$this->get('explorer_bonus_increased_expedition_outcome', '0.5');
    }

    /**
     * Returns the expedition resource rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardMultiplierResources(): float
    {
        return (float)$this->get('expedition_reward_multiplier_resources', '1.0');
    }

    /**
     * Returns the expedition ship rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardMultiplierShips(): float
    {
        return (float)$this->get('expedition_reward_multiplier_ships', '1.0');
    }

    /**
     * Returns the expedition dark matter rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardMultiplierDarkMatter(): float
    {
        return (float)$this->get('expedition_reward_multiplier_dark_matter', '1.0');
    }

    /**
     * Returns the expedition item rewards multiplier.
     *
     * @return float
     */
    public function expeditionRewardMultiplierItems(): float
    {
        return (float)$this->get('expedition_reward_multiplier_items', '1.0');
    }

    /**
     * Returns the expedition outcome weight for ships (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightShips(): float
    {
        return (float)$this->get('expedition_weight_ships', '17');
    }

    /**
     * Returns the expedition outcome weight for resources (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightResources(): float
    {
        return (float)$this->get('expedition_weight_resources', '35');
    }

    /**
     * Returns the expedition outcome weight for delay (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightDelay(): float
    {
        return (float)$this->get('expedition_weight_delay', '7.5');
    }

    /**
     * Returns the expedition outcome weight for speedup (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightSpeedup(): float
    {
        return (float)$this->get('expedition_weight_speedup', '2.75');
    }

    /**
     * Returns the expedition outcome weight for nothing/failed (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightNothing(): float
    {
        return (float)$this->get('expedition_weight_nothing', '25');
    }

    /**
     * Returns the expedition outcome weight for black hole/fleet loss (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightBlackHole(): float
    {
        return (float)$this->get('expedition_weight_black_hole', '0.2');
    }

    /**
     * Returns the expedition outcome weight for pirates (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightPirates(): float
    {
        return (float)$this->get('expedition_weight_pirates', '3.0');
    }

    /**
     * Returns the expedition outcome weight for aliens (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightAliens(): float
    {
        return (float)$this->get('expedition_weight_aliens', '1.5');
    }

    /**
     * Returns the expedition outcome weight for dark matter (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightDarkMatter(): float
    {
        return (float)$this->get('expedition_weight_dark_matter', '7.5');
    }

    /**
     * Returns the expedition outcome weight for merchant (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightMerchant(): float
    {
        return (float)$this->get('expedition_weight_merchant', '0.4');
    }

    /**
     * Returns the expedition outcome weight for items (0-100 scale, relative).
     *
     * @return float
     */
    public function expeditionWeightItems(): float
    {
        return (float)$this->get('expedition_weight_items', '0');
    }

    /**
     * Get the Hamill Manoeuvre probability (Light Fighter destroying Deathstar).
     * This is the probability denominator (1 in X chance).
     * Default is 1000 (0.1% chance = 1 in 1000).
     * Setting this to 10 means 10% chance (1 in 10), useful for testing.
     *
     * @return int
     */
    public function hamillManoeuvreChance(): int
    {
        return (int)$this->get('hamill_manoeuvre_chance', 1000);
    }

    /**
     * Fuel consumption cut of the General class as a fraction (serverData `warriorBonusFuelConsumption`).
     * Default 0.5 is the value live servers carry (confidence: serverData).
     *
     * @return float
     */
    public function generalFuelConsumptionReduction(): float
    {
        return (float)$this->get('general_fuel_consumption_reduction', '0.5');
    }

    /**
     * Returns whether admin users should be visible in highscores.
     * When disabled (default), admins are excluded from highscore rankings entirely.
     * When enabled, admins appear in highscores with orange-highlighted names.
     *
     * @return bool
     */
    public function highscoreAdminVisible(): bool
    {
        return (bool)$this->get('highscore_admin_visible', 0);
    }

    /**
     * Returns whether admin accounts are treated like normal players in game play. When enabled, other players see
     * admins without admin marking and can do to them everything they can do to any other player (espionage, attack,
     * missiles, phalanx, buddy requests, highscore ranking). Admin rights (admin bar, settings, admin panel, banning)
     * are not affected. Disabled by default.
     *
     * @return bool
     */
    public function adminsPlayAsNormalPlayers(): bool
    {
        return (bool)$this->get('admins_play_as_normal_players', 0);
    }

    /**
     * Returns whether lifeforms are enabled in this universe (species, lifeform buildings and research): whether the
     * Lifeform module is enabled. The module binds the Lifeforms contract while it is enabled; without it core uses
     * NullLifeforms. There is no separate setting.
     *
     * @return bool
     */
    public function lifeformsEnabled(): bool
    {
        return app(Lifeforms::class)->enabled();
    }

    /**
     * Dark Matter price of resetting a lifeform research tier during its free-reset cooldown; 0 turns it off. OGame
     * does not publish the price.
     *
     * @return int
     */
    public function lifeformResetDarkMatter(): int
    {
        return max(0, (int)$this->get('lifeform_reset_dark_matter', 0));
    }

    /**
     * Whether lifeform research needs the population of its tier (live OGame: each research slot has a population
     * threshold; below it the research is deactivated). On by default.
     *
     * @return bool
     */
    public function lifeformPopulationRequired(): bool
    {
        return (bool)$this->get('lifeform_population_required', 1);
    }

    /**
     * Returns the server rules content (BBCode).
     *
     * @return string
     */
    public function rulesContent(): string
    {
        return $this->get('rules_content', '');
    }

    /**
     * Returns the legal content (BBCode).
     *
     * @return string
     */
    public function legalContent(): string
    {
        return $this->get('legal_content', '');
    }

    /**
     * Returns the privacy policy content (BBCode).
     *
     * @return string
     */
    public function privacyPolicyContent(): string
    {
        return $this->get('privacy_policy_content', '');
    }

    /**
     * Returns the terms and conditions content (BBCode).
     *
     * @return string
     */
    public function termsContent(): string
    {
        return $this->get('terms_content', '');
    }

    /**
     * Returns the contact content (BBCode).
     *
     * @return string
     */
    public function contactContent(): string
    {
        return $this->get('contact_content', '');
    }
}
