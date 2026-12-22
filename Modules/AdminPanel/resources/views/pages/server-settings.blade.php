@extends('adminpanel::layouts.panel')
@section('title', __('t_ingame.admin.title'))

@section('content')
    <form method="post" action="{{ route('admin.serversettings.update') }}" name="form" id="server-settings-form">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <div data-tabs>
            <nav class="tabs">
                <a data-tab="basic">{{ rtrim(__('t_ingame.admin.section_basic'), '.') }}</a>
                <a data-tab="battle">{{ rtrim(__('t_ingame.admin.section_battle'), '.') }}</a>
                <a data-tab="expedition">{{ rtrim(__('t_ingame.admin.section_expedition'), '.') }}</a>
                <a data-tab="directives">{{ rtrim(__('t_ingame.admin.section_directives'), '.') }}</a>
                <a data-tab="classes">{{ rtrim(__('t_ingame.admin.section_classes'), '.') }}</a>
                @if ($lifeforms_enabled)
                <a data-tab="lifeforms">{{ rtrim(__('t_ingame.admin.section_lifeforms'), '.') }}</a>
                @endif
                @if ($orion_enabled)
                <a data-tab="orion">{{ rtrim(__('t_ingame.admin.section_orion'), '.') }}</a>
                @endif
                <a data-tab="officers">{{ rtrim(__('t_ingame.admin.section_officers'), '.') }}</a>
                <a data-tab="auctioneer">{{ rtrim(__('t_ingame.admin.section_auctioneer'), '.') }}</a>
                <a data-tab="galaxy">{{ rtrim(__('t_ingame.admin.section_galaxy'), '.') }}</a>
            </nav>

            {{-- Basic --}}
            <section data-tab-panel="basic">
                <div class="grid">
                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_basic') }}</h2>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.universe_name') }}</label>
                            <div><input type="text" maxlength="20" value="{{ $universe_name }}" size="30" name="universe_name"></div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_changes_note') }}</h2>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.economy_speed') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $economy_speed }}" size="2" maxlength="9" name="economy_speed"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.research_speed') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $research_speed }}" size="2" maxlength="9" name="research_speed"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.fleet_speed_war') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $fleet_speed_war }}" size="2" maxlength="9" name="fleet_speed_war"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.fleet_speed_holding') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $fleet_speed_holding }}" size="2" maxlength="9" name="fleet_speed_holding"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.fleet_speed_peaceful') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $fleet_speed_peaceful }}" size="2" maxlength="9" name="fleet_speed_peaceful"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.planet_fields_bonus') }}</label>
                            <div>
                                <select name="planet_fields_bonus" data-value="{{ $planet_fields_bonus }}">
                                    <option value="0"{{ $planet_fields_bonus == 0 ? ' selected' : '' }}>+0</option>
                                    <option value="10"{{ $planet_fields_bonus == 10 ? ' selected' : '' }}>+10</option>
                                    <option value="25"{{ $planet_fields_bonus == 25 ? ' selected' : '' }}>+25</option>
                                    <option value="30"{{ $planet_fields_bonus == 30 ? ' selected' : '' }}>+30</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_income_note') }}</h2>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.income_metal') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $basic_income_metal }}" size="6" name="basic_income_metal"> <span class="muted">(= {{ \OGame\Facades\AppUtil::formatNumber($basic_income_metal * $economy_speed) }})</span></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.income_crystal') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $basic_income_crystal }}" size="6" name="basic_income_crystal"> <span class="muted">(= {{ \OGame\Facades\AppUtil::formatNumber($basic_income_crystal * $economy_speed) }})</span></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.income_deuterium') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $basic_income_deuterium }}" size="6" name="basic_income_deuterium"> <span class="muted">(= {{ \OGame\Facades\AppUtil::formatNumber($basic_income_deuterium * $economy_speed) }})</span></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.income_energy') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $basic_income_energy }}" size="6" name="basic_income_energy"> <span class="muted">(= {{ \OGame\Facades\AppUtil::formatNumber($basic_income_energy * $economy_speed) }})</span></div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_new_player') }}</h2>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.registration_planet_amount') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $registration_planet_amount }}" size="6" name="registration_planet_amount"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.dm_bonus') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $dark_matter_bonus }}" size="6" name="dark_matter_bonus"></div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_dm_regen') }}</h2>
                        <div class="body muted">{{ __('t_ingame.admin.dm_regen_description') }}</div>
                        <div class="field">
                            <label for="dark_matter_regen_enabled">{{ __('t_ingame.admin.dm_regen_enabled') }}</label>
                            <div><input type="checkbox" id="dark_matter_regen_enabled" name="dark_matter_regen_enabled" value="1" {{ $dark_matter_regen_enabled ? 'checked' : '' }}></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.dm_regen_amount') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $dark_matter_regen_amount }}" size="10" name="dark_matter_regen_amount"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.dm_regen_period') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $dark_matter_regen_period }}" size="10" name="dark_matter_regen_period"></div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_relocation') }}</h2>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.relocation_cost') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $planet_relocation_cost }}" size="10" name="planet_relocation_cost"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.relocation_duration') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $planet_relocation_duration }}" size="10" name="planet_relocation_duration"></div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_alliance') }}</h2>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.alliance_cooldown') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $alliance_cooldown_days }}" size="2" maxlength="3" name="alliance_cooldown_days"></div>
                            <div class="hint">{{ __('t_ingame.admin.alliance_cooldown_desc') }}</div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_admins') }}</h2>
                        <div class="field">
                            <label for="admins_play_as_normal_players">{{ __('t_ingame.admin.admins_play_as_normal_players') }}</label>
                            <div><input type="checkbox" id="admins_play_as_normal_players" name="admins_play_as_normal_players" value="1" {{ $admins_play_as_normal_players ? 'checked' : '' }}></div>
                            <div class="hint">{{ __('t_ingame.admin.admins_play_as_normal_players_desc') }}</div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_highscore') }}</h2>
                        <div class="field">
                            <label for="highscore_admin_visible">{{ __('t_ingame.admin.highscore_admin_visible') }}</label>
                            <div><input type="checkbox" id="highscore_admin_visible" name="highscore_admin_visible" value="1" {{ $highscore_admin_visible ? 'checked' : '' }}></div>
                            <div class="hint">{{ __('t_ingame.admin.highscore_admin_visible_desc') }}</div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Battle --}}
            <section data-tab-panel="battle">
                <div class="card">
                    <h2>{{ __('t_ingame.admin.section_battle') }}</h2>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.battle_engine') }}</label>
                        <div>
                            <select name="battle_engine" data-value="{{ $battle_engine }}">
                                <option value="rust"{{ $battle_engine == 'rust' ? ' selected' : '' }}>Rust</option>
                                <option value="php"{{ $battle_engine == 'php' ? ' selected' : '' }}>PHP</option>
                            </select>
                        </div>
                        <div class="hint">{{ __('t_ingame.admin.battle_engine_desc') }}</div>
                    </div>
                    <div class="field">
                        <label for="alliance_combat_system_on">{{ __('t_ingame.admin.acs') }}</label>
                        <div><input type="checkbox" id="alliance_combat_system_on" name="alliance_combat_system_on" value="1" {{ $alliance_combat_system_on ? 'checked' : '' }}></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.debris_ships') }}</label>
                        <div>
                            <select name="debris_field_from_ships" data-value="{{ $debris_field_from_ships }}">
                                <option value="0"{{ $debris_field_from_ships == 0 ? ' selected' : '' }}>0%</option>
                                <option value="30"{{ $debris_field_from_ships == 30 ? ' selected' : '' }}>30%</option>
                                <option value="40"{{ $debris_field_from_ships == 40 ? ' selected' : '' }}>40%</option>
                                <option value="50"{{ $debris_field_from_ships == 50 ? ' selected' : '' }}>50%</option>
                                <option value="60"{{ $debris_field_from_ships == 60 ? ' selected' : '' }}>60%</option>
                                <option value="70"{{ $debris_field_from_ships == 70 ? ' selected' : '' }}>70%</option>
                                <option value="80"{{ $debris_field_from_ships == 80 ? ' selected' : '' }}>80%</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.debris_defense') }}</label>
                        <div>
                            <select name="debris_field_from_defense" data-value="{{ $debris_field_from_defense }}">
                                <option value="0"{{ $debris_field_from_defense == 0 ? ' selected' : '' }}>0%</option>
                                <option value="30"{{ $debris_field_from_defense == 30 ? ' selected' : '' }}>30%</option>
                                <option value="40"{{ $debris_field_from_defense == 40 ? ' selected' : '' }}>40%</option>
                                <option value="50"{{ $debris_field_from_defense == 50 ? ' selected' : '' }}>50%</option>
                                <option value="60"{{ $debris_field_from_defense == 60 ? ' selected' : '' }}>60%</option>
                                <option value="70"{{ $debris_field_from_defense == 70 ? ' selected' : '' }}>70%</option>
                                <option value="80"{{ $debris_field_from_defense == 80 ? ' selected' : '' }}>80%</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label for="debris_field_deuterium_on">{{ __('t_ingame.admin.debris_deuterium') }}</label>
                        <div><input type="checkbox" id="debris_field_deuterium_on" name="debris_field_deuterium_on" value="1" {{ $debris_field_deuterium_on ? 'checked' : '' }}></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.wreck_min_resources') }}</label>
                        <div><input type="text" pattern="[0-9]*" value="{{ $wreck_field_min_resources_loss }}" size="10" name="wreck_field_min_resources_loss"></div>
                        <div class="hint">{{ __('t_ingame.admin.wreck_min_resources_desc') }}</div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.wreck_min_fleet_pct') }}</label>
                        <div><input type="text" pattern="[0-9]*" value="{{ $wreck_field_min_fleet_percentage }}" size="3" maxlength="3" name="wreck_field_min_fleet_percentage"></div>
                        <div class="hint">{{ __('t_ingame.admin.wreck_min_fleet_pct_desc') }}</div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.wreck_lifetime') }}</label>
                        <div><input type="text" pattern="[0-9]*" value="{{ $wreck_field_lifetime_hours }}" size="3" maxlength="3" name="wreck_field_lifetime_hours"></div>
                        <div class="hint">{{ __('t_ingame.admin.wreck_lifetime_desc') }}</div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.wreck_repair_max') }}</label>
                        <div><input type="text" pattern="[0-9]*" value="{{ $wreck_field_repair_max_hours }}" size="3" maxlength="3" name="wreck_field_repair_max_hours"></div>
                        <div class="hint">{{ __('t_ingame.admin.wreck_repair_max_desc') }}</div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.wreck_repair_min') }}</label>
                        <div><input type="text" pattern="[0-9]*" value="{{ $wreck_field_repair_min_minutes }}" size="3" maxlength="3" name="wreck_field_repair_min_minutes"></div>
                        <div class="hint">{{ __('t_ingame.admin.wreck_repair_min_desc') }}</div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.moon_chance') }}</label>
                        <div>
                            <select name="maximum_moon_chance" data-value="{{ $maximum_moon_chance }}">
                                <option value="0"{{ $maximum_moon_chance == 0 ? ' selected' : '' }}>0%</option>
                                <option value="10"{{ $maximum_moon_chance == 10 ? ' selected' : '' }}>10%</option>
                                <option value="20"{{ $maximum_moon_chance == 20 ? ' selected' : '' }}>20%</option>
                                <option value="30"{{ $maximum_moon_chance == 30 ? ' selected' : '' }}>30%</option>
                                <option value="40"{{ $maximum_moon_chance == 40 ? ' selected' : '' }}>40%</option>
                                <option value="50"{{ $maximum_moon_chance == 50 ? ' selected' : '' }}>50%</option>
                                <option value="60"{{ $maximum_moon_chance == 60 ? ' selected' : '' }}>60%</option>
                                <option value="70"{{ $maximum_moon_chance == 70 ? ' selected' : '' }}>70%</option>
                                <option value="80"{{ $maximum_moon_chance == 80 ? ' selected' : '' }}>80%</option>
                                <option value="90"{{ $maximum_moon_chance == 90 ? ' selected' : '' }}>90%</option>
                                <option value="100"{{ $maximum_moon_chance == 100 ? ' selected' : '' }}>100%</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.reaper_debris_limit') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $combat_debris_field_limit }}" size="6" name="combat_debris_field_limit"></div>
                        <div class="hint">{{ __('t_ingame.admin.reaper_debris_limit_desc') }}</div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.hamill_probability') }}</label>
                        <div><input type="text" pattern="^[0-9]+$" placeholder="1000" size="6" name="hamill_probability" value="{{ $hamill_probability }}"></div>
                        <div class="hint">(Default: 1000 = 0.1% chance | Testing: 10 = 10% chance)</div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.general_fuel_consumption_reduction') }}</label>
                        <div><input type="text" pattern="^0(\.[0-9]+)?$" placeholder="0.5" size="6" name="general_fuel_consumption_reduction" value="{{ $general_fuel_consumption_reduction }}"></div>
                    </div>
                </div>
            </section>

            {{-- Directives --}}
            <section data-tab-panel="directives">
                <div class="card">
                    <h2>{{ __('t_ingame.admin.section_directives') }}</h2>
                    <div class="field">
                        <label for="directives_enabled">{{ __('t_ingame.admin.directives') }}</label>
                        <div><input type="checkbox" id="directives_enabled" name="directives_enabled" value="1" {{ $directives_enabled ? 'checked' : '' }}></div>
                    </div>
                    <div class="field">
                        <label for="directives_scale_economy">{{ __('t_ingame.admin.directives_scale_economy') }}</label>
                        <div><input type="checkbox" id="directives_scale_economy" name="directives_scale_economy" value="1" {{ $directives_scale_economy ? 'checked' : '' }}></div>
                    </div>
                </div>
            </section>

            {{-- Expedition --}}
            <section data-tab-panel="expedition">
                <div class="grid">
                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_expedition_slots') }}</h2>
                        <div class="body muted">{{ __('t_ingame.admin.expedition_slots_desc') }}</div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.expedition_bonus_slots') }}</label>
                            <div><input type="text" pattern="[0-9]*" value="{{ $bonus_expedition_slots }}" size="2" maxlength="9" name="bonus_expedition_slots"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.expedition_multiplier_res') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_reward_multiplier_resources }}" size="6" name="expedition_reward_multiplier_resources"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.expedition_multiplier_ships') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_reward_multiplier_ships }}" size="6" name="expedition_reward_multiplier_ships"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.expedition_multiplier_dm') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_reward_multiplier_dark_matter }}" size="6" name="expedition_reward_multiplier_dark_matter"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.expedition_multiplier_items') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_reward_multiplier_items }}" size="6" name="expedition_reward_multiplier_items"></div>
                        </div>
                    </div>

                    <div class="card">
                        <h2>{{ __('t_ingame.admin.section_expedition_weights') }}</h2>
                        <div class="body">
                            <p class="muted" style="margin-top: 0;">{{ __('t_ingame.admin.expedition_weights_desc') }}</p>
                            <p style="margin-bottom: 0;"><strong>{{ __('t_ingame.admin.expedition_weights_defaults') }}</strong><br>{{ __('t_ingame.admin.expedition_weights_values') }}</p>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_ships') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_ships }}" size="6" name="expedition_weight_ships"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_resources') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_resources }}" size="6" name="expedition_weight_resources"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_delay') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_delay }}" size="6" name="expedition_weight_delay"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_speedup') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_speedup }}" size="6" name="expedition_weight_speedup"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_nothing') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_nothing }}" size="6" name="expedition_weight_nothing"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_black_hole') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_black_hole }}" size="6" name="expedition_weight_black_hole"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_pirates') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_pirates }}" size="6" name="expedition_weight_pirates"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_aliens') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_aliens }}" size="6" name="expedition_weight_aliens"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_dm') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_dark_matter }}" size="6" name="expedition_weight_dark_matter"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_merchant') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_merchant }}" size="6" name="expedition_weight_merchant"></div>
                        </div>
                        <div class="field">
                            <label>{{ __('t_ingame.admin.weight_items') }}</label>
                            <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $expedition_weight_items }}" size="6" name="expedition_weight_items"></div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Classes --}}
            <section data-tab-panel="classes">
                <div class="card">
                    <h2>{{ __('t_ingame.admin.section_classes') }}</h2>
                    <div class="body muted">{{ __('t_ingame.admin.classes_desc') }}</div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_miner_production') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $miner_bonus_resource_production }}" size="6" name="miner_bonus_resource_production"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_miner_energy') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $miner_bonus_energy }}" size="6" name="miner_bonus_energy"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_miner_trading_speed') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $miner_bonus_faster_trading_ships }}" size="6" name="miner_bonus_faster_trading_ships"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_miner_trading_cargo') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $miner_bonus_increased_cargo_capacity_for_trading_ships }}" size="6" name="miner_bonus_increased_cargo_capacity_for_trading_ships"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_warrior_combat_speed') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $warrior_bonus_faster_combat_ships }}" size="6" name="warrior_bonus_faster_combat_ships"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_warrior_recycler_speed') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $warrior_bonus_faster_recyclers }}" size="6" name="warrior_bonus_faster_recyclers"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_warrior_recycler_cargo') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $warrior_bonus_recycler_cargo_capacity }}" size="6" name="warrior_bonus_recycler_cargo_capacity"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_explorer_research') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $explorer_bonus_increased_research_speed }}" size="6" name="explorer_bonus_increased_research_speed"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.class_explorer_expedition') }}</label>
                        <div><input type="text" pattern="[0-9]*\.?[0-9]*" value="{{ $explorer_bonus_increased_expedition_outcome }}" size="6" name="explorer_bonus_increased_expedition_outcome"></div>
                    </div>
                </div>
            </section>

            {{-- Lifeforms (Lifeform module, shown while it is enabled) --}}
            @if ($lifeforms_enabled)
            <section data-tab-panel="lifeforms">
                <div class="card">
                    <h2>{{ __('t_ingame.admin.section_lifeforms') }}</h2>
                    <div class="field">
                        <label for="lifeform_population_required">{{ __('t_ingame.admin.lifeform_population_required') }}</label>
                        <div><input type="checkbox" id="lifeform_population_required" name="lifeform_population_required" value="1" {{ $lifeform_population_required ? 'checked' : '' }}></div>
                        <div class="hint">{{ __('t_ingame.admin.lifeform_population_required_desc') }}</div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.lifeform_reset_dark_matter') }}</label>
                        <div><input type="text" pattern="[0-9]*" value="{{ $lifeform_reset_dark_matter }}" size="8" maxlength="12" name="lifeform_reset_dark_matter"></div>
                        <div class="hint">{{ __('t_ingame.admin.lifeform_reset_dark_matter_desc') }}</div>
                    </div>
                </div>
            </section>
            @endif

            {{-- Orion (Orion module, shown while it is enabled) --}}
            @if ($orion_enabled)
            <section data-tab-panel="orion">
                <div class="card">
                    <h2>{{ __('t_ingame.admin.section_orion') }}</h2>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.orion_lithium_per_dm') }}</label>
                        <div><input type="text" pattern="^[0-9]+$" size="8" name="orion_lithium_per_dark_matter" value="{{ $orion_lithium_per_dark_matter }}"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.orion_chaos_mission_factor') }}</label>
                        <div>
                            <select name="orion_chaos_mission_factor" data-value="{{ $orion_chaos_mission_factor }}">
                                <option value="25"{{ $orion_chaos_mission_factor == 25 ? ' selected' : '' }}>25</option>
                                <option value="32"{{ $orion_chaos_mission_factor == 32 ? ' selected' : '' }}>32</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label for="orion_ias_extra_fields">{{ __('t_ingame.admin.orion_ias_extra_fields') }}</label>
                        <div><input type="checkbox" id="orion_ias_extra_fields" name="orion_ias_extra_fields" value="1" {{ $orion_ias_extra_fields ? 'checked' : '' }}></div>
                    </div>
                    <div class="field">
                        <label for="orion_show_msu_per_lithium">{{ __('t_ingame.admin.orion_show_msu_per_lithium') }}</label>
                        <div><input type="checkbox" id="orion_show_msu_per_lithium" name="orion_show_msu_per_lithium" value="1" {{ $orion_show_msu_per_lithium ? 'checked' : '' }}></div>
                    </div>
                </div>
            </section>
            @endif

            {{-- Officers --}}
            <section data-tab-panel="officers">
                <div class="card">
                    <h2>{{ __('t_ingame.admin.section_officers') }}</h2>
                    <div class="body muted">{{ __('t_ingame.admin.officer_prices_desc') }}</div>
                    <div class="field">
                        <label>&nbsp;</label>
                        <div style="display: flex; gap: 8px;">
                            <span class="muted" style="width: 220px;">{{ __('t_ingame.admin.officer_price_week') }}</span>
                            <span class="muted" style="width: 220px;">{{ __('t_ingame.admin.officer_price_three_months') }}</span>
                        </div>
                    </div>
                    @foreach ($officer_prices as $officerKey => $officerPrices)
                        <div class="field">
                            <label>{{ __($officerKey === \OGame\Services\OfficerHireService::COMMANDING_STAFF ? 't_rewards.commanding_staff' : 't_rewards.officer_' . $officerKey) }}</label>
                            <div style="display: flex; gap: 8px;">
                                @foreach ($officerPrices as $duration => $price)
                                    <input type="text" pattern="^[0-9]+$" size="8" name="officer_prices[{{ $officerKey }}][{{ $duration }}]" value="{{ $price }}">
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Auctioneer --}}
            <section data-tab-panel="auctioneer">
                <div class="card">
                    <h2>{{ __('t_ingame.admin.section_auctioneer') }}</h2>
                    <input type="hidden" name="auction_items_present" value="1">
                    <div class="body muted">{{ __('t_ingame.admin.auction_items_desc') }}</div>
                    <div class="body" style="padding-top: 0;">
                        <input type="text" id="auctionItemsFilter" placeholder="{{ __('adminpanel::t_adminpanel.items_filter') }}" style="width: 320px;" autocomplete="off">
                    </div>
                    <table class="auction_item_list">
                        <tbody>
                            @foreach ($auction_item_rows as $row)
                                <tr class="js_auctionRow">
                                    <td style="width: 45%;">{{ $row['title'] }}</td>
                                    <td>
                                        @foreach ($row['items'] as $item)
                                            <label style="display: inline-block; margin-right: 12px; white-space: nowrap;" title="{{ $item['ref'] }}">
                                                <input type="checkbox" name="auction_items[]" value="{{ $item['ref'] }}" {{ $item['allowed'] ? 'checked' : '' }}>
                                                {{ $item['duration'] }} <span class="rarity_{{ $item['rarity'] }}">({{ __('t_ingame.admin.auction_rarity_' . $item['rarity']) }})</span>
                                            </label>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Galaxy --}}
            <section data-tab-panel="galaxy">
                <div class="card">
                    <h2>{{ __('t_ingame.admin.section_galaxy') }}</h2>
                    <div class="field">
                        <label for="ignore_empty_systems_on">{{ __('t_ingame.admin.galaxy_ignore_empty') }}</label>
                        <div><input type="checkbox" id="ignore_empty_systems_on" name="ignore_empty_systems_on" value="1" {{ $ignore_empty_systems_on ? 'checked' : '' }}></div>
                    </div>
                    <div class="field">
                        <label for="ignore_inactive_systems_on">{{ __('t_ingame.admin.galaxy_ignore_inactive') }}</label>
                        <div><input type="checkbox" id="ignore_inactive_systems_on" name="ignore_inactive_systems_on" value="1" {{ $ignore_inactive_systems_on ? 'checked' : '' }}></div>
                    </div>
                    <div class="field">
                        <label for="donut_galaxy">{{ __('t_ingame.admin.galaxy_wrap_around') }}</label>
                        <div><input type="checkbox" id="donut_galaxy" name="donut_galaxy" value="1" {{ $donut_galaxy ? 'checked' : '' }}></div>
                    </div>
                    <div class="field">
                        <label for="donut_system">{{ __('t_ingame.admin.system_wrap_around') }}</label>
                        <div><input type="checkbox" id="donut_system" name="donut_system" value="1" {{ $donut_system ? 'checked' : '' }}></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.system_count') }}</label>
                        <div><input type="text" pattern="[0-9]*" value="{{ $number_of_systems }}" size="4" maxlength="4" name="number_of_systems"></div>
                    </div>
                    <div class="field">
                        <label>{{ __('t_ingame.admin.galaxy_count') }}</label>
                        <div>
                            <select name="number_of_galaxies" data-value="{{ $number_of_galaxies }}">
                                <option value="5"{{ $number_of_galaxies == 5 ? ' selected' : '' }}>5</option>
                                <option value="6"{{ $number_of_galaxies == 6 ? ' selected' : '' }}>6</option>
                                <option value="7"{{ $number_of_galaxies == 7 ? ' selected' : '' }}>7</option>
                                <option value="8"{{ $number_of_galaxies == 8 ? ' selected' : '' }}>8</option>
                                <option value="9"{{ $number_of_galaxies == 9 ? ' selected' : '' }}>9</option>
                            </select>
                        </div>
                    </div>
                </div>
            </section>
        </div>
        <div class="actions-bar"><button type="submit">{{ __('t_ingame.admin.save') }}</button></div>
    </form>
@endsection

@push('scripts')
    <script>
        // All tabs share one form. A field that fails its pattern check in a hidden tab would block
        // the submit without anything visible, so open the tab that holds it first.
        (function () {
            var form = document.getElementById('server-settings-form');
            if (!form) { return; }
            var handled = false;
            form.addEventListener('invalid', function (e) {
                // Only the first invalid field of a submit attempt counts: the browser reports that one.
                if (handled) { return; }
                handled = true;
                setTimeout(function () { handled = false; }, 0);
                var panel = e.target.closest('[data-tab-panel]');
                if (panel && !panel.classList.contains('active')) {
                    var link = form.querySelector('nav.tabs a[data-tab="' + panel.dataset.tabPanel + '"]');
                    if (link) { link.click(); }
                }
            }, true);
        })();
        // Auctioneer items: show the rows whose name, durations or rarities contain every typed word. Enter must not
        // submit the settings form from the filter box.
        (function () {
            var filter = document.getElementById('auctionItemsFilter');
            if (!filter) { return; }
            filter.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
            filter.addEventListener('input', function () {
                var words = filter.value.toLowerCase().split(/\s+/).filter(Boolean);
                document.querySelectorAll('.js_auctionRow').forEach(function (row) {
                    var text = row.textContent.toLowerCase();
                    row.style.display = words.every(function (w) { return text.indexOf(w) !== -1; }) ? '' : 'none';
                });
            });
        })();
    </script>
@endpush
