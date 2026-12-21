@extends('adminpanel::layouts.panel')
@section('title', __('t_rewards.title'))

@section('content')
    @php
        $pickerRewards = \Modules\AdminPanel\Support\ItemPicker::fromRewards($rewardOptions);
        $rewardLabels = \Modules\AdminPanel\Support\ItemPicker::labels($pickerRewards);
        $pickerTargets = \Modules\AdminPanel\Support\ItemPicker::fromObjects($targets);
        $targetLabels = \Modules\AdminPanel\Support\ItemPicker::labels($pickerTargets);
    @endphp
    @include('adminpanel::partials.item-picker-options', ['id' => 'rewards', 'options' => $pickerRewards])
    @include('adminpanel::partials.item-picker-options', ['id' => 'targets', 'options' => $pickerTargets])
    <style>
        .rewards-table input.num { width: 70px; text-align: center; }
        .rewards-table select { max-width: 300px; }
        .rewards-table .picker { width: 100%; min-width: 200px; }
        .rewards-sub { color: var(--muted); font-size: 12px; margin: 10px 0 4px; }
        details.rewards { border-bottom: 1px solid var(--line); padding: 8px 16px; }
        details.rewards:last-child { border-bottom: 0; }
        details.rewards > summary { cursor: pointer; padding: 3px 0; }
    </style>

    <form action="{{ route('admin.universerewards.update') }}" method="post">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <p class="muted">{{ __('t_rewards.admin.intro') }}</p>

        <div class="card">
            <h2>{{ __('t_rewards.title') }}</h2>
            <div class="field">
                <label>{{ __('t_rewards.admin.start') }}</label>
                <div><input type="datetime-local" name="start" value="{{ $start }}"></div>
            </div>
            <div class="field">
                <label>{{ __('t_rewards.admin.end') }}</label>
                <div><input type="datetime-local" name="end" value="{{ $end }}"></div>
                <div class="hint">{{ __('t_rewards.admin.end_hint') }}</div>
            </div>
            <div class="field">
                <label>{{ __('t_rewards.admin.staff_bonus') }}</label>
                <div><input type="text" name="staff_bonus" value="{{ $config['staff_bonus'] }}"></div>
            </div>
        </div>

        <div class="card mt">
            <h2>{{ __('t_rewards.admin.ranks') }}</h2>
            <div class="body muted">{{ __('t_rewards.admin.days_hint') }}</div>
            @for ($t = 0; $t < 7; $t++)
                @php $tier = $config['tiers'][$t] ?? ['threshold' => ($t + 1) * 1000, 'rewards' => [], 'staff' => []]; @endphp
                <details class="rewards" @if ($t < 2) open @endif>
                    <summary>{{ __('t_rewards.rank', ['rank' => $t + 1]) }}</summary>
                    <p>{{ __('t_rewards.admin.threshold') }}: <input type="text" class="num" style="width: 100px; text-align: center;" name="tiers[{{ $t }}][threshold]" value="{{ $tier['threshold'] }}"></p>
                    @foreach (['rewards' => [$rewardRows, 't_rewards.admin.pick_one'], 'staff' => [$staffRows, 't_rewards.admin.staff_rewards']] as $list => [$rows, $label])
                        <p class="rewards-sub">{{ __($label) }}</p>
                        <table class="rewards-table">
                            <tr><th>{{ __('t_rewards.admin.reward') }}</th><th>{{ __('t_rewards.admin.amount') }}</th><th>{{ __('t_rewards.admin.days') }}</th></tr>
                            @for ($r = 0; $r < max($rows, count($tier[$list])); $r++)
                                @php
                                    $reward = $tier[$list][$r] ?? null;
                                    $value = $reward === null ? '' : $reward['kind'] . ':' . $reward['ref'];
                                @endphp
                                <tr>
                                    <td>
                                        @include('adminpanel::partials.item-picker', ['list' => 'rewards', 'name' => 'tiers[' . $t . '][' . $list . '][' . $r . '][reward]', 'value' => $value, 'label' => $value === '' ? '' : ($rewardLabels[$value] ?? $value)])
                                    </td>
                                    <td><input type="text" class="num" name="tiers[{{ $t }}][{{ $list }}][{{ $r }}][amount]" value="{{ $reward['amount'] ?? 1 }}"></td>
                                    <td><input type="text" class="num" name="tiers[{{ $t }}][{{ $list }}][{{ $r }}][days]" value="{{ $reward['days'] ?? '' }}"></td>
                                </tr>
                            @endfor
                        </table>
                    @endforeach
                </details>
            @endfor
        </div>

        <div class="card mt">
            <h2>{{ __('t_rewards.admin.tasks') }}</h2>
            @for ($d = 1; $d <= 7; $d++)
                @php $tasks = $config['days'][$d] ?? []; @endphp
                <details class="rewards" @if ($d === 1) open @endif>
                    <summary>{{ __('t_rewards.admin.day', ['day' => $d]) }} ({{ count($tasks) }})</summary>
                    <table class="rewards-table">
                        <tr><th>{{ __('t_rewards.admin.task_type') }}</th><th>{{ __('t_rewards.admin.target') }}</th><th>{{ __('t_rewards.admin.amount') }}</th><th>{{ __('t_rewards.admin.tritium') }}</th></tr>
                        @for ($i = 0; $i < max($taskRows, count($tasks)); $i++)
                            @php $task = $tasks[$i] ?? null; @endphp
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
                                    @php $target = (string)($task['target'] ?? ''); @endphp
                                    @include('adminpanel::partials.item-picker', ['list' => 'targets', 'name' => 'days[' . $d . '][' . $i . '][target]', 'value' => $target, 'label' => $target === '' ? '' : ($targetLabels[$target] ?? $target)])
                                </td>
                                <td><input type="text" class="num" name="days[{{ $d }}][{{ $i }}][amount]" value="{{ $task['amount'] ?? 1 }}"></td>
                                <td><input type="text" class="num" name="days[{{ $d }}][{{ $i }}][tritium]" value="{{ $task['tritium'] ?? 100 }}"></td>
                            </tr>
                        @endfor
                    </table>
                </details>
            @endfor
        </div>

        <div class="actions-bar">
            <button type="submit">{{ __('t_rewards.admin.save') }}</button>
            <button type="submit" class="danger" name="reset" value="1" data-confirm-click="{{ __('t_rewards.admin.reset_confirm') }}">{{ __('t_rewards.admin.reset') }}</button>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        // The reset button asks before it submits (the save button does not).
        document.querySelectorAll('button[data-confirm-click]').forEach(function (button) {
            button.addEventListener('click', function (e) { if (!confirm(button.dataset.confirmClick)) { e.preventDefault(); } });
        });
    </script>
@endpush
