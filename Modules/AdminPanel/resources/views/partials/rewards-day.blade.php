{{-- One day of Universe Rewards tasks: $d (day number), $tasks, $taskRows, $taskTypes, $targetLabels, $open. The page's
     template renders it with a placeholder for days added in the browser. --}}
<details class="rewards js-day" @if ($open) open @endif>
    <summary>{{ __('t_rewards.admin.day', ['day' => $d]) }} ({{ count($tasks) }})</summary>
    <table class="rewards-table">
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
                    @include('adminpanel::partials.item-picker', ['list' => 'targets', 'name' => 'days[' . $d . '][' . $i . '][target]', 'value' => $target, 'label' => $target === '' ? '' : ($targetLabels[$target] ?? $target)])
                </td>
                <td><input type="text" class="num" name="days[{{ $d }}][{{ $i }}][amount]" value="{{ $task['amount'] ?? 1 }}"></td>
                <td><input type="text" class="num" name="days[{{ $d }}][{{ $i }}][tritium]" value="{{ $task['tritium'] ?? 100 }}"></td>
            </tr>
        @endfor
    </table>
</details>
