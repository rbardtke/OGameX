{{-- Lithium Production tab: the current planet's conversion (editor row), every planet's conversion, buying Lithium. --}}
@php
    $food = \Modules\Orion\GameConstants\OrionConstants::CONVERSION_FOOD;
    $formatDuration = fn ($seconds) => $seconds === null ? __('t_orion.endless') : \OGame\Facades\AppUtil::formatTimeDuration($seconds);
@endphp
<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading>
            <span></span>
            <span>{{ __('t_orion.production_title') }}</span>
            <span></span>
        </bonus-item-heading>
        @include('orion::partials.lithium-line')
        <p class="orionText">{{ __('t_orion.production_intro') }}</p>
    </bonus-items-holder>
</div>

<div class="lfsettingsContentWrapper">
    <div class="lfsettingsContent">
        @if ($conversion_current === null)
            <p class="orionText">{{ __('t_orion.conversion_none') }}</p>
        @else
            @php $row = $conversion_current; @endphp
            <form method="POST" action="{{ route('orion.conversion') }}" id="orionConversionEditor">
                {{ csrf_field() }}
                <table class="orionTable">
                    <tr>
                        <th>{{ __('t_orion.select_resource') }}</th>
                        <th>{{ __('t_orion.workload') }}</th>
                        <th class="textRight">{{ __('t_orion.costs_hour') }}</th>
                        <th class="textRight">{{ __('t_orion.lithium_hour') }}</th>
                        <th class="textRight">{{ __('t_orion.duration') }}</th>
                        <th>{{ __('t_orion.action') }}</th>
                    </tr>
                    <tr>
                        <td>
                            <select name="conversion[{{ $row['planet_id'] }}][resource]" size="1" style="width: 100px;">
                                @foreach ($resource_types as $resource_type)
                                    <option value="{{ $resource_type->value }}" {{ !$row['is_food'] && $row['resource'] === $resource_type ? 'selected' : '' }}>{{ __('t_ingame.resource_settings.' . $resource_type->value) }}</option>
                                @endforeach
                                @if ($food_enabled)
                                    <option value="{{ $food }}" {{ $row['is_food'] ? 'selected' : '' }}>{{ __('t_ingame.resource_settings.food') }}</option>
                                @endif
                            </select>
                        </td>
                        <td>
                            <select name="conversion[{{ $row['planet_id'] }}][percent]" size="1" style="width: 70px;">
                                @for ($step = $max_percent_step; $step >= 1; $step--)
                                    <option value="{{ $step }}" {{ $row['percent'] === $step ? 'selected' : '' }}>{{ $step * 10 }}%</option>
                                @endfor
                            </select>
                        </td>
                        <td class="textRight overmark">{{ \OGame\Facades\AppUtil::formatNumber(ceil($row['drain_per_hour'])) }}</td>
                        <td class="textRight undermark">{{ \OGame\Facades\AppUtil::formatNumber(floor($row['lithium_per_hour'])) }}</td>
                        <td class="textRight">{{ $row['converting'] ? $formatDuration($row['duration']) : '-' }}</td>
                        <td>
                            @if ($row['converting'])
                                <input type="hidden" name="conversion[{{ $row['planet_id'] }}][active]" value="0">
                                <input class="btn_blue" type="submit" value="{{ __('t_orion.stop_conversion') }}">
                            @else
                                <input type="hidden" name="conversion[{{ $row['planet_id'] }}][active]" value="1">
                                <input class="btn_blue" type="submit" value="{{ __('t_orion.start_conversion') }}">
                            @endif
                        </td>
                    </tr>
                </table>
            </form>
        @endif
    </div>
</div>

@if (count($conversion_rows) > 0)
    <div class="lfsettingsContentWrapper">
        <bonus-items-holder>
            <bonus-item-heading class="active orionCollapsible" data-orion-toggle="#orionConversionOverview">
                <span></span>
                <span>{{ __('t_orion.conversion_overview') }}</span>
                <arrow-icon style="margin-right: 25px;"></arrow-icon>
            </bonus-item-heading>
            <div class="lfsettingsContent" id="orionConversionOverview">
                <table class="orionTable">
                    <tr>
                        <th>{{ __('t_orion.planet') }}</th>
                        <th>{{ __('t_orion.resource') }}</th>
                        <th class="textRight">{{ __('t_orion.lithium_hour') }}</th>
                        <th class="textRight">{{ __('t_orion.duration') }}</th>
                        <th>{{ __('t_orion.action') }}</th>
                    </tr>
                    @foreach ($conversion_rows as $row)
                        <tr data-planet-id="{{ $row['planet_id'] }}">
                            <td>{{ $row['name'] }} <span style="color: #6f9fc8;">[{{ $row['coordinates'] }}]</span></td>
                            <td>{{ $row['resource_label'] }} - <span class="undermark">{{ $row['percent'] * 10 }}%</span></td>
                            <td class="textRight">{{ \OGame\Facades\AppUtil::formatNumber(floor($row['lithium_per_hour'])) }}</td>
                            <td class="textRight {{ $row['converting'] && $row['duration'] === null ? 'undermark' : '' }}">{{ $row['converting'] ? $formatDuration($row['duration']) : '-' }}</td>
                            <td>
                                <form method="POST" action="{{ route('orion.conversion') }}">
                                    {{ csrf_field() }}
                                    <input type="hidden" name="conversion[{{ $row['planet_id'] }}][resource]" value="{{ $row['is_food'] ? $food : $row['resource']->value }}">
                                    <input type="hidden" name="conversion[{{ $row['planet_id'] }}][percent]" value="{{ max(1, $row['percent']) }}">
                                    <input type="hidden" name="conversion[{{ $row['planet_id'] }}][active]" value="{{ $row['converting'] ? 0 : 1 }}">
                                    <input class="btn_blue" type="submit" value="{{ $row['converting'] ? __('t_orion.stop_conversion') : __('t_orion.start_conversion') }}">
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    <tr class="orionTotal">
                        <td></td>
                        <td class="textRight">Σ:</td>
                        <td class="textRight" id="orionConversionTotal">{{ \OGame\Facades\AppUtil::formatNumber($conversion_total) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </table>
                <p class="smallFont orionText">{{ __('t_orion.storage_full_note') }}</p>
            </div>
        </bonus-items-holder>
    </div>
@endif

{{-- Buy Lithium with Dark Matter --}}
<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading>
            <span></span>
            <span>{{ __('t_orion.buy_lithium') }}</span>
            <span></span>
        </bonus-item-heading>
        <form method="POST" action="{{ route('orion.buylithium') }}" class="orionText">
            {{ csrf_field() }}
            {{ __('t_orion.buy_lithium_rate', ['amount' => \OGame\Facades\AppUtil::formatNumber($lithium_per_dark_matter)]) }}
            &middot; {{ __('t_orion.dark_matter') }}:
            <input type="text" pattern="^[0-9]+$" class="textInput w100 textCenter" size="8" name="dark_matter" placeholder="0">
            ({{ \OGame\Facades\AppUtil::formatNumber($dark_matter) }})
            <input class="btn_blue" type="submit" value="{{ __('t_orion.buy') }}">
        </form>
    </bonus-items-holder>
</div>
