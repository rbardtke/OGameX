@extends('ingame.layouts.main')

@section('content')

    @foreach (['success' => '#99cc00', 'error' => '#d43635'] as $key => $colour)
        @if (session($key))
            <div class="alert" style="color: {{ $colour }}; padding: 5px; text-align: center;">{{ session($key) }}</div>
        @endif
    @endforeach

    <style>
        #universeRewardsAdmin .block { border-bottom: 1px solid #1e2328; padding: 6px 8px; }
        #universeRewardsAdmin table { border-collapse: collapse; width: 100%; }
        #universeRewardsAdmin th { color: #6f9fc8; font-weight: normal; text-align: left; padding: 2px 3px; font-size: 11px; }
        #universeRewardsAdmin td { padding: 1px 3px; }
        #universeRewardsAdmin select { max-width: 300px; }
        #universeRewardsAdmin input.num { width: 60px; text-align: center; }
        #universeRewardsAdmin .sub { color: #848484; font-size: 10px; margin: 4px 0 2px; }
        #universeRewardsAdmin details > summary { cursor: pointer; color: #fff; padding: 3px 0; }
    </style>

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_rewards.title') }}</h2>
        </div>

        <div id="buttonz">
            <div class="header"><h2>{{ __('t_rewards.title') }}</h2></div>
            <div class="content" id="universeRewardsAdmin">
                <form action="{{ route('admin.universerewards.update') }}" method="post" id="rewardsForm">
                    {{ csrf_field() }}
                    <p class="smallFont block">{{ __('t_rewards.admin.intro') }}</p>

                    <div class="group bborder block" style="display: block;">
                        <div class="fieldwrapper">
                            <label class="styled textBeefy">{{ __('t_rewards.admin.start') }}</label>
                            <div class="thefield"><input type="datetime-local" name="start" value="{{ $start }}"></div>
                        </div>
                        <div class="fieldwrapper">
                            <label class="styled textBeefy">{{ __('t_rewards.admin.end') }}</label>
                            <div class="thefield"><input type="datetime-local" name="end" value="{{ $end }}"> <span class="smallFont">{{ __('t_rewards.admin.end_hint') }}</span></div>
                        </div>
                        <div class="fieldwrapper">
                            <label class="styled textBeefy">{{ __('t_rewards.admin.staff_bonus') }}</label>
                            <div class="thefield"><input type="text" class="textInput num" name="staff_bonus" value="{{ $config['staff_bonus'] }}"></div>
                        </div>
                    </div>

                    <div class="block">
                        <p class="textBeefy">{{ __('t_rewards.admin.ranks') }}</p>
                        <p class="smallFont">{{ __('t_rewards.admin.days_hint') }}</p>
                        @for ($t = 0; $t < 7; $t++)
                            @php $tier = $config['tiers'][$t] ?? ['threshold' => ($t + 1) * 1000, 'rewards' => [], 'staff' => []]; @endphp
                            <details @if ($t < 2) open @endif>
                                <summary>{{ __('t_rewards.rank', ['rank' => $t + 1]) }}</summary>
                                <p>{{ __('t_rewards.admin.threshold') }}: <input type="text" class="textInput num" name="tiers[{{ $t }}][threshold]" value="{{ $tier['threshold'] }}"></p>
                                @foreach (['rewards' => [$rewardRows, 't_rewards.admin.pick_one'], 'staff' => [$staffRows, 't_rewards.admin.staff_rewards']] as $list => [$rows, $label])
                                    <p class="sub">{{ __($label) }}</p>
                                    <table>
                                        <tr><th>{{ __('t_rewards.admin.reward') }}</th><th>{{ __('t_rewards.admin.amount') }}</th><th>{{ __('t_rewards.admin.days') }}</th></tr>
                                        @for ($r = 0; $r < max($rows, count($tier[$list])); $r++)
                                            @php
                                                $reward = $tier[$list][$r] ?? null;
                                                $value = $reward === null ? '' : $reward['kind'] . ':' . $reward['ref'];
                                            @endphp
                                            <tr>
                                                <td>
                                                    <select name="tiers[{{ $t }}][{{ $list }}][{{ $r }}][reward]">
                                                        <option value="">{{ __('t_rewards.admin.none') }}</option>
                                                        @foreach ($rewardOptions as $key => $optionLabel)
                                                            <option value="{{ $key }}" @selected($key === $value)>{{ $optionLabel }}</option>
                                                        @endforeach
                                                        {{-- An item of a disabled module keeps its place. --}}
                                                        @if ($value !== '' && !isset($rewardOptions[$value]))
                                                            <option value="{{ $value }}" selected>{{ $value }}</option>
                                                        @endif
                                                    </select>
                                                </td>
                                                <td><input type="text" class="textInput num" name="tiers[{{ $t }}][{{ $list }}][{{ $r }}][amount]" value="{{ $reward['amount'] ?? 1 }}"></td>
                                                <td><input type="text" class="textInput num" name="tiers[{{ $t }}][{{ $list }}][{{ $r }}][days]" value="{{ $reward['days'] ?? '' }}"></td>
                                            </tr>
                                        @endfor
                                    </table>
                                @endforeach
                            </details>
                        @endfor
                    </div>

                    <div class="block">
                        <p class="textBeefy">{{ __('t_rewards.admin.tasks') }}</p>
                        @for ($d = 1; $d <= $config['day_count']; $d++)
                            @php $tasks = $config['days'][$d] ?? []; @endphp
                            <details @if ($d === 1) open @endif>
                                <summary>{{ __('t_rewards.admin.day', ['day' => $d]) }} ({{ count($tasks) }})</summary>
                                <table>
                                    <tr><th>{{ __('t_rewards.admin.task_type') }}</th><th>{{ __('t_rewards.admin.target') }}</th><th>{{ __('t_rewards.admin.amount') }}</th><th>{{ __('t_rewards.admin.tritium') }}</th></tr>
                                    @for ($i = 0; $i < max($taskRows, count($tasks)); $i++)
                                        @php
                                            $task = $tasks[$i] ?? null;
                                            $target = (string)($task['target'] ?? '');
                                        @endphp
                                        <tr>
                                            <td>
                                                <select name="days[{{ $d }}][{{ $i }}][type]">
                                                    <option value="">{{ __('t_rewards.admin.none') }}</option>
                                                    @foreach ($taskTypes as $type)
                                                        <option value="{{ $type }}" @selected(($task['type'] ?? '') === $type)>{{ __('t_rewards.task.' . $type . '.title') }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <select name="days[{{ $d }}][{{ $i }}][target]">
                                                    <option value="">{{ __('t_rewards.admin.none') }}</option>
                                                    @foreach ($targets as $machineName => $title)
                                                        <option value="{{ $machineName }}" @selected($target === $machineName)>{{ $title }}</option>
                                                    @endforeach
                                                    {{-- A building of a disabled module keeps its place. --}}
                                                    @if ($target !== '' && !isset($targets[$target]))
                                                        <option value="{{ $target }}" selected>{{ $target }}</option>
                                                    @endif
                                                </select>
                                            </td>
                                            <td><input type="text" class="textInput num" name="days[{{ $d }}][{{ $i }}][amount]" value="{{ $task['amount'] ?? 1 }}"></td>
                                            <td><input type="text" class="textInput num" name="days[{{ $d }}][{{ $i }}][tritium]" value="{{ $task['tritium'] ?? 100 }}"></td>
                                        </tr>
                                    @endfor
                                </table>
                            </details>
                        @endfor
                    </div>

                    <div class="block" style="text-align: center;">
                        <input type="submit" class="btn_blue" value="{{ __('t_rewards.admin.save') }}">
                        <button type="submit" class="btn_blue" form="rewardsResetForm" onclick="return confirm(@js(__('t_rewards.admin.reset_confirm')));">{{ __('t_rewards.admin.reset') }}</button>
                    </div>
                </form>
                {{-- Its own form, so that it never depends on what else is on the page. --}}
                <form action="{{ route('admin.universerewards.update') }}" method="post" id="rewardsResetForm">
                    {{ csrf_field() }}
                    <input type="hidden" name="reset" value="1">
                </form>
                @include('ingame.admin.partials.rewards-days-json')
            </div>
            <div class="footer"></div>
        </div>
    </div>
@endsection
