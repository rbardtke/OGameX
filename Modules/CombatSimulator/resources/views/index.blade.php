@extends('ingame.layouts.main')

@section('content')
@php
    $t = fn (string $key, array $params = []) => __('combatsimulator::t_combatsimulator.' . $key, $params);
    $classes = ['' => $t('no_class')];
    foreach (\OGame\Enums\CharacterClass::cases() as $characterClass) {
        $classes[(string)$characterClass->value] = __('t_items.' . strtolower($characterClass->getName()) . '.title');
    }
    $speedStep = $simulatorData['own']['detailed_speed'] ? 0.5 : 1.0;
@endphp
<style>
    #combatsimulator { padding: 0 10px 12px; color: #848484; font-size: 11px; }
    #combatsimulator h2 { margin: 0; padding: 10px 0 6px; color: #6f9fc8; font: bold 15px/18px Verdana, Arial, sans-serif; }
    #combatsimulator h3 { margin: 8px 0 4px; color: #fff; font-size: 12px; }
    #combatsimulator .sim-intro { margin: 0 0 8px; line-height: 14px; }
    #combatsimulator .sim-box { background: #0d1014; border: 1px solid #1d2632; border-radius: 3px; padding: 6px 8px; margin-bottom: 8px; }
    #combatsimulator input[type="text"], #combatsimulator select { background: #b3c3cb; border: 1px solid #1a2331; color: #000; font-size: 11px; padding: 1px 3px; height: 16px; box-sizing: content-box; }
    #combatsimulator select { height: 18px; max-width: 100%; visibility: visible !important; }
    #combatsimulator .sim-side select { width: 110px; }
    #combatsimulator .sim-key { width: 280px; }
    #combatsimulator .sim-reports { width: 100%; margin-top: 4px; }
    #combatsimulator .sim-sides { display: flex; gap: 8px; }
    #combatsimulator .sim-side { flex: 1 1 50%; min-width: 0; }
    #combatsimulator .sim-side table { width: 100%; border-collapse: collapse; }
    #combatsimulator .sim-side td { padding: 1px 2px; white-space: nowrap; }
    #combatsimulator .sim-side td.sim-label { overflow: hidden; text-overflow: ellipsis; max-width: 150px; }
    #combatsimulator .sim-side input.sim-amount { width: 82px; text-align: right; }
    #combatsimulator .sim-side input.sim-level { width: 34px; text-align: right; }
    #combatsimulator .sim-side input.sim-coord { width: 30px; text-align: right; }
    #combatsimulator .sim-section { color: #6f9fc8; font-weight: bold; padding-top: 5px !important; }
    #combatsimulator .sim-buttons { margin: 4px 0; }
    #combatsimulator .sim-options { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
    #combatsimulator .sim-options input.sim-level { width: 44px; text-align: right; }
    #combatsimulator .sim-status { min-height: 14px; margin-top: 4px; color: #99cc00; }
    #combatsimulator .sim-error { color: #d43635; }
    #combatsimulator .sim-muted { color: #848484; font-weight: normal; }
    #combatsimulator .sim-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    #combatsimulator .sim-table th { color: #6f9fc8; text-align: right; padding: 2px 4px; border-bottom: 1px solid #1d2632; }
    #combatsimulator .sim-table th:first-child { text-align: left; }
    #combatsimulator .sim-table td { padding: 2px 4px; border-bottom: 1px solid #151b23; }
    #combatsimulator .sim-table tr.sim-sub th { color: #848484; font-weight: normal; }
    #combatsimulator .sim-num { text-align: right; color: #fff; }
    #combatsimulator .sim-outcome td { text-align: center; width: 25%; }
    #combatsimulator .sim-win b { color: #99cc00; }
    #combatsimulator .sim-draw b { color: #d29d00; }
    #combatsimulator .sim-loss b { color: #d43635; }
    #combatsimulator .sim-extras td:first-child { width: 60%; }
    #combatsimulator .sim-note { margin-top: 6px; line-height: 13px; }
</style>

<div id="combatsimulator">
    <h2>{{ $t('title') }}</h2>
    <p class="sim-intro">{{ $t('intro') }}</p>

    <div class="sim-box">
        <label>{{ $t('api_key') }}:
            <input type="text" name="api_key" class="sim-key" placeholder="sr-..." autocomplete="off" spellcheck="false">
        </label>
        <button type="button" id="sim-load" class="btn_blue">{{ $t('load') }}</button>
        @if (count($simulatorData['reports']) > 0)
            <select name="report" class="sim-reports">
                <option value="">{{ $t('choose_report') }}</option>
                @foreach ($simulatorData['reports'] as $report)
                    <option value="{{ $report['key'] }}">{{ $report['label'] }}</option>
                @endforeach
            </select>
        @endif
        <div id="sim-import-status" class="sim-status"></div>
    </div>

    <div class="sim-sides">
        @foreach (['attacker', 'defender'] as $side)
            <div class="sim-side sim-box" data-side-box="{{ $side }}">
                <h3>{{ $t($side) }}</h3>
                <table>
                    @if ($side === 'attacker')
                        <tr>
                            <td class="sim-label">{{ $simulatorData['own']['planet']['name'] }}</td>
                            <td>[{{ $simulatorData['own']['planet']['galaxy'] }}:{{ $simulatorData['own']['planet']['system'] }}:{{ $simulatorData['own']['planet']['position'] }}]</td>
                        </tr>
                    @else
                        <tr>
                            <td class="sim-label">{{ $t('target') }}</td>
                            <td>
                                <input type="text" name="target_galaxy" class="sim-coord" inputmode="numeric">:<input type="text" name="target_system" class="sim-coord" inputmode="numeric">:<input type="text" name="target_position" class="sim-coord" inputmode="numeric">
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2">
                                <label><input type="checkbox" name="target_moon"> {{ $t('target_moon') }}</label>
                                <label><input type="checkbox" name="moon_exists"> {{ $t('moon_exists') }}</label>
                                <label><input type="checkbox" name="defender_engineer"> {{ $t('engineer') }}</label>
                            </td>
                        </tr>
                    @endif
                    <tr><td class="sim-label">{{ $t('weapons') }}</td><td><input type="text" name="{{ $side }}_weapon" class="sim-level" inputmode="numeric"></td></tr>
                    <tr><td class="sim-label">{{ $t('shielding') }}</td><td><input type="text" name="{{ $side }}_shield" class="sim-level" inputmode="numeric"></td></tr>
                    <tr><td class="sim-label">{{ $t('armour') }}</td><td><input type="text" name="{{ $side }}_armour" class="sim-level" inputmode="numeric"></td></tr>
                    <tr>
                        <td class="sim-label">{{ $t('class') }}</td>
                        <td>
                            <select name="{{ $side }}_class">
                                @foreach ($classes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                    <tr title="{{ $t('bonus_levels_hint') }}"><td class="sim-label">{{ $t('bonus_levels') }}</td><td><input type="text" name="{{ $side }}_bonus" class="sim-level" inputmode="numeric"></td></tr>
                </table>
                <div class="sim-buttons">
                    @if ($side === 'attacker')
                        <button type="button" id="sim-own" class="btn_blue">{{ $t('own_fleet') }}</button>
                    @endif
                    <button type="button" class="btn_blue" data-clear="{{ $side }}">{{ $t('clear') }}</button>
                </div>
                <table>
                    <tr><td colspan="2" class="sim-section">{{ $t('ships') }}</td></tr>
                    @foreach ($simulatorData['units'] as $unit)
                        @if ($unit['type'] === 'ship')
                            <tr>
                                <td class="sim-label" title="{{ $unit['title'] }}">{{ $unit['title'] }}</td>
                                <td><input type="text" class="sim-amount" data-side="{{ $side }}" data-unit="{{ $unit['machine_name'] }}" inputmode="numeric"></td>
                            </tr>
                        @endif
                    @endforeach
                    @if ($side === 'defender')
                        <tr><td colspan="2" class="sim-section">{{ $t('defence') }}</td></tr>
                        @foreach ($simulatorData['units'] as $unit)
                            @if ($unit['type'] === 'defense')
                                <tr>
                                    <td class="sim-label" title="{{ $unit['title'] }}">{{ $unit['title'] }}</td>
                                    <td><input type="text" class="sim-amount" data-side="{{ $side }}" data-unit="{{ $unit['machine_name'] }}" inputmode="numeric"></td>
                                </tr>
                            @endif
                        @endforeach
                        <tr><td colspan="2" class="sim-section">{{ $t('resources') }}</td></tr>
                        @foreach (['metal', 'crystal', 'deuterium'] as $resource)
                            <tr>
                                <td class="sim-label">{{ $t($resource) }}</td>
                                <td><input type="text" name="defender_{{ $resource }}" class="sim-amount" inputmode="numeric"></td>
                            </tr>
                        @endforeach
                    @endif
                </table>
            </div>
        @endforeach
    </div>

    <div class="sim-box">
        <div class="sim-options">
            <label>{{ $t('speed') }}:
                <select name="speed">
                    @for ($speed = 10.0; $speed >= $speedStep; $speed -= $speedStep)
                        <option value="{{ $speed }}">{{ (int)round($speed * 10) }}%</option>
                    @endfor
                </select>
            </label>
            <label>{{ $t('plunder_percent') }}: <input type="text" name="plunder" class="sim-level" value="50" inputmode="numeric"></label>
            <label>{{ $t('simulations') }}: <input type="text" name="simulations" class="sim-level" value="{{ $simulatorData['settings']['default_simulations'] }}" inputmode="numeric"></label>
            <button type="button" id="sim-run" class="btn_blue">{{ $t('simulate') }}</button>
        </div>
        <div id="sim-run-status" class="sim-status"></div>
    </div>

    <div id="sim-result" class="sim-box" hidden></div>

    <p class="sim-note">{{ $t('not_simulated') }}</p>
</div>

<script type="application/json" id="combatsimulator-data">@json($simulatorData)</script>
<script type="application/json" id="combatsimulator-i18n">@json(__('combatsimulator::t_combatsimulator'))</script>
<script src="{{ $scriptUrl }}"></script>
@endsection
