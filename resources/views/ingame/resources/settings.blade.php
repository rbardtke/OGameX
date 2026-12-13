@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif

    <div id="resourcesettingscomponent">
    <div id="inhalt">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_ingame.resources_page.settings_link') }} - {{ $planet_name }}</h2>
        </div>
        <div class="contentRS">
            <div class="headerRS"><a href="{{ route('resources.index') }}" class="close_details close_ressources"></a>
            </div>
            <div class="mainRS">
                <form method="POST" action="{{ route('resources.settingsUpdate') }}">
                    {{ csrf_field() }}
                    <input type="hidden" name="saveSettings" value="1">
                    <input type="hidden" name="token" value="1e31c04875d85148ce663b4eb30d328c">
                    <table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet"
                           style="margin-top:0px;">
                        <tbody>
                        @if ($show_lifeform_tech_bonus)
                        <tr>
                            <td colspan="7" style="text-align: right; padding: 4px 8px;">
                                <a class="btn_blue" id="lifeformBonusesButton" href="{{ route('resources.lifeformbonuses') }}">{{ __('t_lifeforms.bonuses.button') }}</a>
                            </td>
                        </tr>
                        @endif
                        <tr>
                            <td colspan="7" id="factor">
                                <div class="secondcol">
                                    <div style="width:560px; margin: 0px auto;">
                                        <span class="factorkey">{{ __('t_ingame.resource_settings.production_factor') }}: {{ $production_factor }}%</span>
                                        <span class="factorbutton">
                                        <input class="btn_blue" type="submit" value="{{ __('t_ingame.resource_settings.recalculate') }}">
                                        <input class="btn_blue" type="button" value="0%" onclick="setAllResourceSettings(this.form, 0);">
                                        <input class="btn_blue" type="button" value="100%" onclick="setAllResourceSettings(this.form, 10);">
                                    </span>
                                        <br class="clearfloat">
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th colspan="2"></th>
                            <th>{{ __('t_ingame.resource_settings.metal') }}</th>
                            <th>{{ __('t_ingame.resource_settings.crystal') }}</th>
                            <th>{{ __('t_ingame.resource_settings.deuterium') }}</th>
                            <th>{{ __('t_ingame.resource_settings.energy') }}</th>
                            <th></th>
                        </tr>
                        <tr class="alt">
                            <td colspan="2" class="label">{{ __('t_ingame.resource_settings.basic_income') }}</td>
                            <td class="undermark textRight">
                                <span class="tooltipCustom"
                                      title="{{ $basic_income->metal->get() }}">{{ \OGame\Facades\AppUtil::formatNumberMillions($basic_income->metal->get()) }}</span>
                            </td>
                            <td class="undermark textRight">
                                <span class="tooltipCustom"
                                      title="{{ $basic_income->crystal->get() }}">{{ \OGame\Facades\AppUtil::formatNumberMillions($basic_income->crystal->get()) }}</span>
                            </td>
                            <td class="normalmark textRight">
                                <span class="tooltipCustom"
                                      title="{{ $basic_income->deuterium->get() }}">{{ \OGame\Facades\AppUtil::formatNumberMillions($basic_income->deuterium->get()) }}</span>
                            </td>
                            <td class="normalmark textRight">
                                <span class="tooltipCustom"
                                      title="{{ $basic_income->energy->get() }}">{{ \OGame\Facades\AppUtil::formatNumberMillions($basic_income->energy->get()) }}</span>
                            </td>
                            <td></td>
                        </tr>
                        @foreach ($building_resource_rows as $count => $row)
                            <tr class="{{ $loop->iteration % 2 == 0 ? 'alt' : '' }}">
                                <td class="label">
                                    {{ $row['title'] }} ({{ __('t_ingame.resource_settings.level') }} {{ $row['level'] }})
                                </td>
                                <td>
                                </td>
                                <td class="{{ $row['production']->metal->get() > 0 ? 'undermark' : ($row['production']->metal->get() < 0 ? 'overmark' : 'normalmark') }}">
                                <span class="tooltipCustom " title="{{ $row['production']->metal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($row['production']->metal->get()) }}
                                </span>
                                </td>
                                <td class="{{ $row['production']->crystal->get() > 0 ? 'undermark' : ($row['production']->crystal->get() < 0 ? 'overmark' : 'normalmark') }}">
                                <span class="tooltipCustom " title="{{ $row['production']->crystal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($row['production']->crystal->get()) }}
                                </span>
                                </td>
                                <td class="{{ $row['production']->deuterium->get() > 0 ? 'undermark' : ($row['production']->deuterium->get() < 0 ? 'overmark' : 'normalmark') }}">
                                <span class="tooltipCustom "
                                      title="{{ $row['production']->deuterium->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($row['production']->deuterium->get()) }}
                                </span>
                                </td>
                                <td class="{{ $row['production']->energy->get() < 0 ? 'overmark' : 'normalmark' }}">
                                <span class="tooltipCustom "
                                      title="{{ \OGame\Facades\AppUtil::formatNumber($row['actual_energy_use'] * -1) }}/{{ \OGame\Facades\AppUtil::formatNumber($row['production']->energy->get() * -1) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($row['production']->energy->get() * -1) }}
                                </span>
                                </td>
                                <td>
                                    <select name="last{{ $row['id'] }}" size="1" class="overmark">
                                        <option class="undermark"
                                                value="10" {{ $row['percentage'] == 10 ? 'selected' : '' }}>100%
                                        </option>
                                        <option class="undermark"
                                                value="9" {{ $row['percentage'] == 9 ? 'selected' : '' }}>90%
                                        </option>
                                        <option class="undermark"
                                                value="8" {{ $row['percentage'] == 8 ? 'selected' : '' }}>80%
                                        </option>
                                        <option class="undermark"
                                                value="7" {{ $row['percentage'] == 7 ? 'selected' : '' }}>70%
                                        </option>
                                        <option class="middlemark"
                                                value="6" {{ $row['percentage'] == 6 ? 'selected' : '' }}>60%
                                        </option>
                                        <option class="middlemark"
                                                value="5" {{ $row['percentage'] == 5 ? 'selected' : '' }}>50%
                                        </option>
                                        <option class="middlemark"
                                                value="4" {{ $row['percentage'] == 4 ? 'selected' : '' }}>40%
                                        </option>
                                        <option class="overmark"
                                                value="3" {{ $row['percentage'] == 3 ? 'selected' : '' }}>30%
                                        </option>
                                        <option class="overmark"
                                                value="2" {{ $row['percentage'] == 2 ? 'selected' : '' }}>20%
                                        </option>
                                        <option class="overmark"
                                                value="1" {{ $row['percentage'] == 1 ? 'selected' : '' }}>10%
                                        </option>
                                        <option class="overmark"
                                                value="0" {{ $row['percentage'] == 0 ? 'selected' : '' }}="">0%</option>
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                        @foreach (array_merge($building_energy_rows, $unit_energy_rows) as $count => $row)
                            @if ($loop->index === count($building_energy_rows))
                                @include('ingame.resources.partials.lifeform-rows')
                            @endif
                            <tr class="{{ $loop->iteration % 2 == 0 ? '' : 'alt' }}">
                                <td class="label">
                                    {{ $row['title'] }}
                                    ({{ ($row['type'] === \OGame\GameObjects\Models\Enums\GameObjectType::Ship || $row['type'] === \OGame\GameObjects\Models\Enums\GameObjectType::Defense) ? __('t_ingame.resource_settings.number') : __('t_ingame.resource_settings.level')}} {{ \OGame\Facades\AppUtil::formatNumber($row['level']) }})
                                </td>
                                <td>
                                </td>
                                <td class="{{ $row['production']->metal->get() > 0 ? 'undermark' : ($row['production']->metal->get() < 0 ? 'overmark' : 'normalmark') }}">
                                <span class="tooltipCustom " title="{{ $row['production']->metal->getFormattedFull() }}">
                                    {{ $row['production']->metal->getFormatted() }}
                                </span>
                                </td>
                                <td class="{{ $row['production']->crystal->get() > 0 ? 'undermark' : ($row['production']->crystal->get() < 0 ? 'overmark' : 'normalmark') }}">
                                <span class="tooltipCustom " title="{{ $row['production']->crystal->getFormattedFull() }}">
                                    {{ $row['production']->crystal->getFormatted() }}
                                </span>
                                </td>
                                <td class="{{ $row['production']->deuterium->get() > 0 ? 'undermark' : ($row['production']->deuterium->get() < 0 ? 'overmark' : 'normalmark') }}">
                                <span class="tooltipCustom "
                                      title="{{ $row['production']->deuterium->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($row['production']->deuterium->get()) }}
                                </span>
                                </td>
                                <td class="{{ ($row['production']->energy->get()) > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom " title=" {{ $row['production']->energy->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($row['production']->energy->get()) }}
                                </span>
                                </td>
                                <td>
                                    <select name="last{{ $row['id'] }}" size="1" class="overmark">
                                        <option class="undermark"
                                                value="10" {{ $row['percentage'] == 10 ? 'selected' : '' }}>100%
                                        </option>
                                        <option class="undermark"
                                                value="9" {{ $row['percentage'] == 9 ? 'selected' : '' }}>90%
                                        </option>
                                        <option class="undermark"
                                                value="8" {{ $row['percentage'] == 8 ? 'selected' : '' }}>80%
                                        </option>
                                        <option class="undermark"
                                                value="7" {{ $row['percentage'] == 7 ? 'selected' : '' }}>70%
                                        </option>
                                        <option class="middlemark"
                                                value="6" {{ $row['percentage'] == 6 ? 'selected' : '' }}>60%
                                        </option>
                                        <option class="middlemark"
                                                value="5" {{ $row['percentage'] == 5 ? 'selected' : '' }}>50%
                                        </option>
                                        <option class="middlemark"
                                                value="4" {{ $row['percentage'] == 4 ? 'selected' : '' }}>40%
                                        </option>
                                        <option class="overmark"
                                                value="3" {{ $row['percentage'] == 3 ? 'selected' : '' }}>30%
                                        </option>
                                        <option class="overmark"
                                                value="2" {{ $row['percentage'] == 2 ? 'selected' : '' }}>20%
                                        </option>
                                        <option class="overmark"
                                                value="1" {{ $row['percentage'] == 1 ? 'selected' : '' }}>10%
                                        </option>
                                        <option class="overmark"
                                                value="0" {{ $row['percentage'] == 0 ? 'selected' : '' }}="">0%</option>
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                        @if (count($unit_energy_rows) === 0)
                            @include('ingame.resources.partials.lifeform-rows')
                        @endif
                        <tr class="alt">
                            <td colspan="2" class="label">
                                {{ __('t_resources.crawler.title') }} ({{ __('t_ingame.resource_settings.number') }} {{ \OGame\Facades\AppUtil::formatNumber(min($crawler_count, $max_crawlers)) }}/{{ \OGame\Facades\AppUtil::formatNumber($max_crawlers) }})
                            </td>
                            <td class="{{ $production_total->crawler->metal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $crawler_count > 0 ? '' : 'disabled' }}" title="{{ $production_total->crawler->metal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->crawler->metal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->crawler->crystal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $crawler_count > 0 ? '' : 'disabled' }}" title="{{ $production_total->crawler->crystal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->crawler->crystal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->crawler->deuterium->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $crawler_count > 0 ? '' : 'disabled' }}" title="{{ $production_total->crawler->deuterium->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->crawler->deuterium->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->crawler->energy->get() < 0 ? 'overmark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $crawler_count > 0 ? '' : 'disabled' }}" title="{{ \OGame\Facades\AppUtil::formatNumber(abs($production_total->crawler->energy->get())) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions(abs($production_total->crawler->energy->get())) }}
                                </span>
                            </td>
                            <td>
                                <select name="last217" size="1" class="overmark">
                                    @if($max_crawler_overload > 100)
                                        <option class="overmark" value="15" {{ $crawler_percentage == 15 ? 'selected' : '' }}>150%</option>
                                        <option class="overmark" value="14" {{ $crawler_percentage == 14 ? 'selected' : '' }}>140%</option>
                                        <option class="overmark" value="13" {{ $crawler_percentage == 13 ? 'selected' : '' }}>130%</option>
                                        <option class="overmark" value="12" {{ $crawler_percentage == 12 ? 'selected' : '' }}>120%</option>
                                        <option class="overmark" value="11" {{ $crawler_percentage == 11 ? 'selected' : '' }}>110%</option>
                                    @endif
                                    <option class="undermark" value="10" {{ $crawler_percentage == 10 ? 'selected' : '' }}>100%</option>
                                    <option class="undermark" value="9" {{ $crawler_percentage == 9 ? 'selected' : '' }}>90%</option>
                                    <option class="undermark" value="8" {{ $crawler_percentage == 8 ? 'selected' : '' }}>80%</option>
                                    <option class="undermark" value="7" {{ $crawler_percentage == 7 ? 'selected' : '' }}>70%</option>
                                    <option class="middlemark" value="6" {{ $crawler_percentage == 6 ? 'selected' : '' }}>60%</option>
                                    <option class="middlemark" value="5" {{ $crawler_percentage == 5 ? 'selected' : '' }}>50%</option>
                                    <option class="middlemark" value="4" {{ $crawler_percentage == 4 ? 'selected' : '' }}>40%</option>
                                    <option class="overmark" value="3" {{ $crawler_percentage == 3 ? 'selected' : '' }}>30%</option>
                                    <option class="overmark" value="2" {{ $crawler_percentage == 2 ? 'selected' : '' }}>20%</option>
                                    <option class="overmark" value="1" {{ $crawler_percentage == 1 ? 'selected' : '' }}>10%</option>
                                    <option class="overmark" value="0" {{ $crawler_percentage == 0 ? 'selected' : '' }}>0%</option>
                                </select>
                            </td>
                        </tr>
                        <tr class="">
                            <td class="label">
                                {{ __('t_resources.plasma_technology.title') }} ({{ __('t_ingame.resource_settings.level') }} {{ $plasma_technology_level }})
                            </td>
                            <td>
                            </td>
                            <td class="{{ $production_total->plasma_technology->metal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom " title="{{ $production_total->plasma_technology->metal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->plasma_technology->metal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->plasma_technology->crystal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom " title="{{ $production_total->plasma_technology->crystal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->plasma_technology->crystal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->plasma_technology->deuterium->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom " title="{{ $production_total->plasma_technology->deuterium->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->plasma_technology->deuterium->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->plasma_technology->energy->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom " title="{{ $production_total->plasma_technology->energy->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->plasma_technology->energy->get()) }}
                                </span>
                            </td>
                            <td>
                            </td>
                        </tr>
                        <tr class="">
                            <td class="label">
                                {{ __('t_ingame.resource_settings.items') }}
                            </td>
                            <td>
                            </td>
                            <td class="normalmark">
                                <span class="tooltipCustom " title="0">
                                    0
                                </span>
                            </td>
                            <td class="normalmark">
                                <span class="tooltipCustom " title="0">
                                    0
                                </span>
                            </td>
                            <td class="normalmark">
                                <span class="tooltipCustom " title="0">
                                    0
                                </span>
                            </td>
                            <td class="normalmark">
                                <span class="tooltipCustom " title="0">
                                    0
                                </span>
                            </td>
                            <td>
                            </td>
                        </tr>
                        @if ($show_conversion)
                        <tr class="alt">
                            <td colspan="2" class="label">
                                {{ __('t_ingame.resource_settings.conversion') }}
                            </td>
                            @foreach (['metal', 'crystal', 'deuterium', 'energy'] as $resource)
                            <td class="{{ $conversion->{$resource}->get() < 0 ? 'overmark' : 'normalmark' }}">
                                <span class="tooltipCustom" title="{{ $conversion->{$resource}->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($conversion->{$resource}->get()) }}
                                </span>
                            </td>
                            @endforeach
                            <td>
                            </td>
                        </tr>
                        @endif
                        <tr class="">
                            <td class="label">
                                {{ __('t_ingame.resource_settings.engineer') }}
                            </td>
                            <td>
                                <div class="tooltipCustom smallOfficer engineer {{ $officers['engineer'] ? '' : 'grayscale' }}"
                                     title="+10% {{ __('t_ingame.resource_settings.energy_production') }}">
                                    <img src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" width="25" height="25">
                                </div>
                            </td>
                            <td class="{{ $production_total->engineer->metal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['engineer'] ? '' : 'disabled' }}" title="{{ $production_total->engineer->metal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->engineer->metal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->engineer->crystal ->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['engineer'] ? '' : 'disabled' }}" title="{{ $production_total->engineer->crystal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->engineer->crystal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->engineer->deuterium->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['engineer'] ? '' : 'disabled' }}" title="{{ $production_total->engineer->deuterium->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->engineer->deuterium->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->engineer->energy->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['engineer'] ? '' : 'disabled' }}" title="{{ $production_total->engineer->energy->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->engineer->energy->get()) }}
                                </span>
                            </td>
                            <td>
                            </td>
                        </tr>
                        <tr class="alt">
                            <td class="label">
                                {{ __('t_ingame.resource_settings.geologist') }}
                            </td>
                            <td>
                                <div class="tooltipCustom smallOfficer geologe {{ $officers['geologist'] ? '' : 'grayscale' }}" title="+10% {{ __('t_ingame.resource_settings.mine_production') }}">
                                    <img src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" width="25" height="25">
                                </div>
                            </td>
                            <td class="{{ $production_total->geologist->metal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['geologist'] ? '' : 'disabled' }}" title="{{ $production_total->geologist->metal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->geologist->metal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->geologist->crystal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['geologist'] ? '' : 'disabled' }}" title="{{ $production_total->geologist->crystal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->geologist->crystal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->geologist->deuterium->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['geologist'] ? '' : 'disabled' }}" title="{{ $production_total->geologist->deuterium->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->geologist->deuterium->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->geologist->energy->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['geologist'] ? '' : 'disabled' }}" title="{{ $production_total->geologist->energy->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->geologist->energy->get()) }}
                                </span>
                            </td>
                            <td>
                            </td>
                        </tr>
                        <tr class="">
                            <td class="label">
                                {{ __('t_ingame.resource_settings.commanding_staff') }}
                            </td>
                            <td>
                                <div class="tooltipCustom smallOfficer stab {{ $officers['commanding_staff'] ? '' : 'grayscale' }}"
                                     title="+2% mine production<br>+2% energy production">
                                    <img src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" width="25" height="25">
                                </div>
                            </td>
                            <td class="{{ $production_total->commanding_staff->metal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['commanding_staff'] ? '' : 'disabled' }}" title="{{ $production_total->commanding_staff->metal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->commanding_staff->metal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->commanding_staff->crystal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['commanding_staff'] ? '' : 'disabled' }}" title="{{ $production_total->commanding_staff->crystal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->commanding_staff->crystal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->commanding_staff->deuterium->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['commanding_staff'] ? '' : 'disabled' }}" title="{{ $production_total->commanding_staff->deuterium->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->commanding_staff->deuterium->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->commanding_staff->energy->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $officers['commanding_staff'] ? '' : 'disabled' }}" title="{{ $production_total->commanding_staff->energy->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->commanding_staff->energy->get()) }}
                                </span>
                            </td>
                            <td>
                            </td>
                        </tr>
                        <tr class="alt">
                            @php
                                $userClass = $currentPlayer->getUser()->getCharacterClassEnum();
                                $hasClass = $userClass !== null;
                                $classIcon = $hasClass ? $userClass->getMachineName() : 'noclass';
                                $classTooltip = $hasClass ? $userClass->getName() : 'No class selected';
                            @endphp
                            <td class="label">
                                {{ $hasClass ? $userClass->getName() : __('t_ingame.resource_settings.character_class') }}
                            </td>
                            <td>
                                <div class="tooltipCustom sprite characterclass small {{ $classIcon }} {{ $hasClass ? '' : 'grayscale' }}"
                                     title="{{ $classTooltip }}">
                                </div>
                            </td>
                            <td class="{{ $production_total->character_class->metal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $hasClass ? '' : 'disabled' }}" title="{{ $production_total->character_class->metal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->character_class->metal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->character_class->crystal->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $hasClass ? '' : 'disabled' }}" title="{{ $production_total->character_class->crystal->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->character_class->crystal->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->character_class->deuterium->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $hasClass ? '' : 'disabled' }}" title="{{ $production_total->character_class->deuterium->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->character_class->deuterium->get()) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->character_class->energy->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $hasClass ? '' : 'disabled' }}" title="{{ $production_total->character_class->energy->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->character_class->energy->get()) }}
                                </span>
                            </td>
                            <td>
                            </td>
                        </tr>
                        @php
                            $allianceClassName = $alliance_class !== null ? $alliance_class->getName() : __('t_ingame.alliance.class_label');
                        @endphp
                        <tr class="">
                            <td class="label">
                                {{ $allianceClassName }}
                            </td>
                            <td>
                                <div class="tooltipCustom sprite allianceclass small {{ $alliance_class?->getMachineName() ?? 'none' }} {{ $alliance_class !== null ? '' : 'grayscale' }}" title="{{ $allianceClassName }}"></div>
                            </td>
                            @foreach (['metal', 'crystal', 'deuterium', 'energy'] as $resource)
                            <td class="{{ $production_total->alliance_class->{$resource}->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom {{ $alliance_class !== null ? '' : 'disabled' }}" title="{{ \OGame\Facades\AppUtil::formatNumber(floor($production_total->alliance_class->{$resource}->get())) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions(floor($production_total->alliance_class->{$resource}->get())) }}
                                </span>
                            </td>
                            @endforeach
                            <td>
                            </td>
                        </tr>
                        @if ($show_lifeform_tech_bonus)
                        <tr class="alt">
                            <td colspan="2" class="label">
                                {{ __('t_ingame.resource_settings.lifeform_tech_bonus') }}
                            </td>
                            @foreach (['metal', 'crystal', 'deuterium', 'energy'] as $resource)
                            <td class="{{ $production_total->lifeform_research->{$resource}->get() > 0 ? 'undermark' : 'normalmark' }}">
                                <span class="tooltipCustom" title="{{ \OGame\Facades\AppUtil::formatNumber(floor($production_total->lifeform_research->{$resource}->get())) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions(floor($production_total->lifeform_research->{$resource}->get())) }}
                                </span>
                            </td>
                            @endforeach
                            <td>
                            </td>
                        </tr>
                        @endif
                        <tr class="alt">
                            <td colspan="2" class="label">{{ __('t_ingame.resource_settings.storage_capacity') }}</td>
                            <td class="{{ $metal >= $metal_storage ? 'overmark' : 'normalmark' }} left2">
                            <span class="tooltipCustom" title="{{ $metal_storage_formatted }}">
                                {{ \OGame\Facades\AppUtil::formatNumberMillions($metal_storage) }}
                            </span>
                            </td>
                            <td class="{{ $crystal >= $crystal_storage ? 'overmark' : 'normalmark' }} left2">
                            <span class="tooltipCustom" title="{{ $crystal_storage_formatted }}">
                                {{ \OGame\Facades\AppUtil::formatNumberMillions($crystal_storage) }}
                            </span>
                            </td>
                            <td class="{{ $deuterium >= $deuterium_storage ? 'overmark' : 'normalmark' }} left2">
                            <span class="tooltipCustom" title="{{ $deuterium_storage_formatted }}">
                                {{ \OGame\Facades\AppUtil::formatNumberMillions($deuterium_storage) }}
                            </span>
                            </td>
                            <td>-</td>
                            <td></td>
                        </tr>
                        <tr class="summary">
                            <td colspan="2" class="label"><em>{{ __('t_ingame.resource_settings.total_per_hour') }}</em></td>
                            <td class="undermark">
                            <span class="tooltipCustom" title="{{ $production_total->total->metal->getFormattedFull() }}">
                                {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->metal->get()) }}
                            </span>
                            </td>
                            <td class="undermark">
                            <span class="tooltipCustom" title="{{ $production_total->total->crystal->getFormattedFull() }}">
                                {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->crystal->get()) }}
                            </span>
                            </td>
                            <td class="undermark">
                            <span class="tooltipCustom" title="{{ $production_total->total->deuterium->getFormattedFull() }}">
                                {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->deuterium->get()) }}
                            </span>
                            </td>
                            <td class="{{ ($production_total->total->energy->get() >= 0) ? 'undermark' : 'overmark' }}">
                            <span class="tooltipCustom" title="{{ $production_total->total->energy->getFormattedFull() }}">
                                {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->energy->get()) }}/{{ \OGame\Facades\AppUtil::formatNumberMillions($energy_production_total) }}
                            </span>
                            </td>
                            <td></td>
                        </tr>
                        <tr class="alt">
                            <td colspan="2" class="label"><em>{{ __('t_ingame.resource_settings.total_per_day') }}:</em></td>
                            <td class="undermark">
                                <span class="tooltipCustom" title="{{ \OGame\Facades\AppUtil::formatNumber($production_total->total->metal->get() * 24) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->metal->get() * 24) }}
                                </span>
                            </td>
                            <td class="undermark">
                                <span class="tooltipCustom" title="{{ \OGame\Facades\AppUtil::formatNumber($production_total->total->crystal->get() * 24) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->crystal->get() * 24) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->total->deuterium->get() > 0 ? 'undermark' : 'overmark' }}">
                                <span class="tooltipCustom" title="{{ \OGame\Facades\AppUtil::formatNumber($production_total->total->deuterium->get() * 24) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->deuterium->get() * 24) }}
                                </span>
                            </td>
                            <td class="{{ ($production_total->total->energy->get() >= 0) ? 'undermark' : 'overmark' }}">
                                <span class="tooltipCustom" title="{{ $production_total->total->energy->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->energy->get()) }}/{{ \OGame\Facades\AppUtil::formatNumberMillions($energy_production_total) }}
                                </span>
                            </td>
                            <td></td>
                        </tr>
                        <tr class="">
                            <td colspan="2" class="label"><em>{{ __('t_ingame.resource_settings.total_per_week') }}</em></td>
                            <td class="undermark">
                                <span class="tooltipCustom" title="{{ \OGame\Facades\AppUtil::formatNumber($production_total->total->metal->get() * 168) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->metal->get() * 168) }}
                                </span>
                            </td>
                            <td class="undermark">
                                <span class="tooltipCustom" title="{{ \OGame\Facades\AppUtil::formatNumber($production_total->total->crystal->get() * 168) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->crystal->get() * 168) }}
                                </span>
                            </td>
                            <td class="{{ $production_total->total->deuterium->get() > 0 ? 'undermark' : 'overmark' }}">
                                <span class="tooltipCustom" title="{{ \OGame\Facades\AppUtil::formatNumber($production_total->total->deuterium->get() * 168) }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->deuterium->get() * 168) }}
                                </span>
                            </td>
                            <td class="{{ ($production_total->total->energy->get() >= 0) ? 'undermark' : 'overmark' }}">
                                <span class="tooltipCustom" title="{{ $production_total->total->energy->getFormattedFull() }}">
                                    {{ \OGame\Facades\AppUtil::formatNumberMillions($production_total->total->energy->get()) }}/{{ \OGame\Facades\AppUtil::formatNumberMillions($energy_production_total) }}
                                </span>
                            </td>
                            <td></td>
                        </tr>

                        </tbody>
                    </table>
                </form>
            </div>
            <div class="footerRS"></div>
        </div>
        <br class="clearfloat">
    </div>
    </div>

    <script type="text/javascript">
        function setAllResourceSettings(form, value) {
            $(form).find('select').each(function () {
                // Crawlers go up to 150% for a Collector; 100% means 100% for every row.
                $(this).val(String(value));
            });
            form.submit();
        }
        function initResourceSettings() {
            $('.mainRS tr:gt(0)').hover(function () {
                $(this).addClass('hover');
            }, function () {
                $(this).removeClass('hover');
            });
        }

        $(function () {
            initResourceSettings();
        });
    </script>
    <div id="eventboxContent">

        <div id="eventListWrap">
            <div id="eventHeader">
                <a class="close_details eventToggle" href="javascript:void(0);">
                    <img src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" height="16" width="16">
                </a>
                <h2>Events</h2>
            </div>
            <table id="eventContent">
                <tbody>
                </tbody>
            </table>
            <div id="eventFooter"></div>
        </div>
    </div>

@endsection
