@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">
            {{ session('error') }}
        </div>
    @endif

    <div id="resourcesettingscomponent" class="orioncomponent">
    <div id="inhalt">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_orion.page_title') }}</h2>
        </div>
        <div class="contentRS">
            <div class="headerRS"></div>
            <div class="mainRS">

                {{-- Tabs --}}
                <div class="orionTabs" style="margin: 5px 0 10px 0; text-align: center;">
                    @foreach (['overview' => __('t_orion.tab_overview'), 'scanner' => __('t_orion.tab_scanner'), 'missions' => __('t_orion.tab_missions')] as $tab_key => $tab_label)
                        <a href="{{ route('orion.index', ['tab' => $tab_key]) }}" class="btn_blue" id="orion_tab_{{ $tab_key }}" style="{{ $tab === $tab_key ? 'font-weight: bold;' : '' }}">{{ $tab_label }}</a>
                    @endforeach
                </div>

                @if ($tab === 'scanner')
                    @include('ingame.orion.scanner')
                @elseif ($tab === 'missions')
                    @include('ingame.orion.missions')
                @else

                {{-- Lithium stock and storage --}}
                <table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet" style="margin-top:0px;">
                    <tbody>
                    <tr>
                        <td colspan="2" id="factor">
                            <div class="secondcol">
                                <span class="factorkey" id="orion_lithium">{{ __('t_orion.lithium') }}: {{ \OGame\Facades\AppUtil::formatNumber($lithium) }} / {{ \OGame\Facades\AppUtil::formatNumber($lithium_storage) }}</span>
                                <br class="clearfloat">
                            </div>
                        </td>
                    </tr>
                    <tr class="alt">
                        <td class="label">{{ __('t_orion.storage') }}</td>
                        <td class="textRight">{{ \OGame\Facades\AppUtil::formatNumber($lithium_storage) }}</td>
                    </tr>
                    <tr>
                        <td class="label">{{ __('t_orion.lithium_per_hour_full') }}</td>
                        <td class="textRight">{{ \OGame\Facades\AppUtil::formatNumber($lithium_per_hour_full) }}</td>
                    </tr>
                    </tbody>
                </table>

                {{-- Conversion per planet --}}
                <form method="POST" action="{{ route('orion.conversion') }}">
                    {{ csrf_field() }}
                    <table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet">
                        <tbody>
                        <tr>
                            <th colspan="7">{{ __('t_orion.conversion') }}</th>
                        </tr>
                        @if (count($conversion_rows) === 0)
                            <tr>
                                <td colspan="7" class="textCenter">{{ __('t_orion.conversion_none') }}</td>
                            </tr>
                        @else
                            <tr>
                                <th>{{ __('t_orion.planet') }}</th>
                                <th>{{ __('t_orion.level') }}</th>
                                <th>{{ __('t_orion.resource') }}</th>
                                <th>{{ __('t_orion.workload') }}</th>
                                <th>{{ __('t_orion.active') }}</th>
                                <th>{{ __('t_orion.lithium_per_hour') }}</th>
                                <th>{{ __('t_orion.consumption_per_hour') }}</th>
                            </tr>
                            @foreach ($conversion_rows as $row)
                                <tr class="{{ $loop->odd ? 'alt' : '' }}" data-planet-id="{{ $row['planet_id'] }}">
                                    <td class="label">{{ $row['name'] }} [{{ $row['coordinates'] }}]</td>
                                    <td class="textRight">{{ $row['level'] }}</td>
                                    <td>
                                        <select name="conversion[{{ $row['planet_id'] }}][resource]" size="1">
                                            @foreach ($resource_types as $resource_type)
                                                <option value="{{ $resource_type->value }}" {{ $row['resource'] === $resource_type ? 'selected' : '' }}>{{ __('t_ingame.resource_settings.' . $resource_type->value) }}</option>
                                            @endforeach
                                            @if (app(\OGame\Services\SettingsService::class)->lifeformsEnabled())
                                                <option value="{{ \OGame\GameConstants\OrionConstants::CONVERSION_FOOD }}" {{ $row['resource'] === \OGame\GameConstants\OrionConstants::CONVERSION_FOOD ? 'selected' : '' }}>{{ __('t_ingame.resource_settings.food') }}</option>
                                            @endif
                                        </select>
                                    </td>
                                    <td>
                                        <select name="conversion[{{ $row['planet_id'] }}][percent]" size="1">
                                            @for ($step = $max_percent_step; $step >= 0; $step--)
                                                <option value="{{ $step }}" {{ $row['percent'] === $step ? 'selected' : '' }}>{{ $step * 10 }}%</option>
                                            @endfor
                                        </select>
                                    </td>
                                    <td class="textCenter">
                                        <input type="checkbox" name="conversion[{{ $row['planet_id'] }}][active]" value="1" {{ $row['active'] ? 'checked' : '' }}>
                                    </td>
                                    <td class="textRight undermark">{{ \OGame\Facades\AppUtil::formatNumber(floor($row['lithium_per_hour'])) }} / {{ \OGame\Facades\AppUtil::formatNumber($row['lithium_per_hour_full']) }}</td>
                                    <td class="textRight overmark">{{ \OGame\Facades\AppUtil::formatNumber(ceil($row['drain_per_hour'])) }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td colspan="6" class="smallFont">{{ __('t_orion.storage_full_note') }}</td>
                                <td class="textRight"><input class="btn_blue" type="submit" value="{{ __('t_orion.save') }}"></td>
                            </tr>
                        @endif
                        </tbody>
                    </table>
                </form>

                {{-- Buy Lithium with Dark Matter --}}
                <form method="POST" action="{{ route('orion.buylithium') }}">
                    {{ csrf_field() }}
                    <table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet">
                        <tbody>
                        <tr>
                            <th colspan="3">{{ __('t_orion.buy_lithium') }}</th>
                        </tr>
                        <tr class="alt">
                            <td class="label">{{ __('t_orion.buy_lithium_rate', ['amount' => \OGame\Facades\AppUtil::formatNumber($lithium_per_dark_matter)]) }}</td>
                            <td class="textRight">
                                {{ __('t_orion.dark_matter') }}:
                                <input type="text" pattern="^[0-9]+$" class="textInput w100 textCenter" size="8" name="dark_matter" placeholder="0">
                                ({{ \OGame\Facades\AppUtil::formatNumber($dark_matter) }})
                            </td>
                            <td class="textRight"><input class="btn_blue" type="submit" value="{{ __('t_orion.buy') }}"></td>
                        </tr>
                        </tbody>
                    </table>
                </form>

                {{-- Control Centre of the current planet --}}
                <table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet">
                    <tbody>
                    <tr>
                        <th colspan="5">{{ __('t_orion.control_centre') }}</th>
                    </tr>
                    @if (!$current_planet_is_planet)
                        <tr>
                            <td colspan="5" class="textCenter">{{ __('t_orion.control_centre_moon') }}</td>
                        </tr>
                    @endif
                    <tr>
                        <th></th>
                        <th>{{ __('t_orion.control_centre_planet', ['planet' => $current_planet_name]) }}</th>
                        <th>{{ __('t_orion.control_centre_total') }}</th>
                        <th>{{ __('t_orion.control_centre_cost') }}</th>
                        <th></th>
                    </tr>
                    @foreach ($control_centre_rows as $row)
                        <tr class="{{ $loop->odd ? 'alt' : '' }}" data-technology="{{ $row['id'] }}">
                            <td class="label">
                                <span class="tooltipCustom" title="{{ $row['description'] }}">{{ $row['title'] }}</span>
                            </td>
                            <td class="textRight">{{ $row['level'] }}</td>
                            <td class="textRight">{{ $row['summed_level'] }}</td>
                            <td class="textRight">
                                {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->metal->get()) }} /
                                {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->crystal->get()) }} /
                                {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->deuterium->get()) }}
                            </td>
                            <td class="textRight">
                                @if (!$row['unlocked'])
                                    <span class="overmark smallFont">{{ __('t_orion.control_centre_unlock', ['level' => $row['unlock_level']]) }}</span>
                                @elseif ($row['can_build'])
                                    <form method="POST" action="{{ route('orion.controlcentre.build') }}">
                                        {{ csrf_field() }}
                                        <input type="hidden" name="technologyId" value="{{ $row['id'] }}">
                                        <input class="btn_blue" type="submit" value="{{ __('t_orion.upgrade') }}">
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>

                @endif

            </div>
            <div class="footerRS"></div>
        </div>
    </div>
    </div>

@endsection
