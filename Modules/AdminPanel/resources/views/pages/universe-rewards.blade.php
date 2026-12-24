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
        button.small { padding: 3px 10px; }
        .day-buttons { display: flex; gap: 12px; align-items: center; border-top: 1px solid var(--line); }
        .rewards-sub { color: var(--muted); font-size: 12px; margin: 10px 0 4px; }
        details.rewards { border-bottom: 1px solid var(--line); padding: 8px 16px; }
        details.rewards:last-child { border-bottom: 0; }
        details.rewards > summary { cursor: pointer; padding: 3px 0; }
    </style>

    <form action="{{ route('admin.universerewards.update') }}" method="post" id="rewardsForm">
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
                    <p class="rewards-sub">{{ __('t_rewards.admin.pick_one') }}</p>
                    <table class="rewards-table">
                        <tr><th>{{ __('t_rewards.admin.reward') }}</th><th>{{ __('t_rewards.admin.amount') }}</th><th>{{ __('t_rewards.admin.days') }}</th></tr>
                        @for ($r = 0; $r < max($rewardRows, count($tier['rewards'])); $r++)
                            @php
                                $reward = $tier['rewards'][$r] ?? null;
                                $value = $reward === null ? '' : $reward['kind'] . ':' . $reward['ref'];
                            @endphp
                            <tr>
                                <td>
                                    @include('adminpanel::partials.item-picker', ['list' => 'rewards', 'name' => 'tiers[' . $t . '][rewards][' . $r . '][reward]', 'value' => $value, 'label' => $value === '' ? '' : ($rewardLabels[$value] ?? $value)])
                                </td>
                                <td><input type="text" class="num" name="tiers[{{ $t }}][rewards][{{ $r }}][amount]" value="{{ $reward['amount'] ?? 1 }}"></td>
                                <td><input type="text" class="num" name="tiers[{{ $t }}][rewards][{{ $r }}][days]" value="{{ $reward['days'] ?? '' }}"></td>
                            </tr>
                        @endfor
                    </table>
                    <p class="rewards-sub">{{ __('t_rewards.admin.staff_rewards') }}</p>
                    <table class="rewards-table js-staff" data-tier="{{ $t }}" data-next="{{ count($tier['staff']) }}">
                        <tr><th>{{ __('t_rewards.admin.reward') }}</th><th>{{ __('t_rewards.admin.amount') }}</th><th>{{ __('t_rewards.admin.days') }}</th><th></th></tr>
                        @foreach ($tier['staff'] as $r => $reward)
                            @include('adminpanel::partials.rewards-staff-row', ['t' => $t, 'r' => $r, 'reward' => $reward])
                        @endforeach
                    </table>
                    <p><button type="button" class="secondary small js-add-staff">+ {{ __('t_rewards.admin.add_row') }}</button></p>
                </details>
            @endfor
        </div>

        <div class="card mt">
            <h2>{{ __('t_rewards.admin.tasks') }}</h2>
            <input type="hidden" name="day_count" value="{{ $config['day_count'] }}" id="rewardsDayCount">
            <div id="rewardsDays">
                @for ($d = 1; $d <= $config['day_count']; $d++)
                    @include('adminpanel::partials.rewards-day', ['d' => $d, 'tasks' => $config['days'][$d] ?? [], 'open' => $d === 1])
                @endfor
            </div>
            <div class="body day-buttons">
                <button type="button" class="secondary js-remove-day">&minus; {{ __('t_rewards.admin.remove_day') }}</button>
                <span class="muted"><span id="rewardsDayCountText">{{ $config['day_count'] }}</span> {{ __('t_rewards.admin.day_count') }}</span>
                <button type="button" class="secondary js-add-day">+ {{ __('t_rewards.admin.add_day') }}</button>
            </div>
        </div>

        {{-- Rows and days added in the browser: placeholders __T__ (rank), __R__ (row) and __D__ (day). --}}
        <template id="tplStaffRow">@include('adminpanel::partials.rewards-staff-row', ['t' => '__T__', 'r' => '__R__', 'reward' => null])</template>
        <template id="tplDay">@include('adminpanel::partials.rewards-day', ['d' => '__D__', 'tasks' => [], 'open' => true])</template>

        <div class="actions-bar">
            <button type="submit">{{ __('t_rewards.admin.save') }}</button>
            <button type="submit" class="danger" form="rewardsResetForm" data-confirm-click="{{ __('t_rewards.admin.reset_confirm') }}">{{ __('t_rewards.admin.reset') }}</button>
        </div>
    </form>
    {{-- Its own form, so that it never depends on what else is on the page. --}}
    <form action="{{ route('admin.universerewards.update') }}" method="post" id="rewardsResetForm">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <input type="hidden" name="reset" value="1">
    </form>
@endsection

@push('scripts')
    @include('ingame.admin.partials.rewards-days-json')
    <script>
        // Commanding Staff rows and event days can be added and removed; new ones come from the templates above.
        (function () {
            var max = {{ \OGame\Services\UniverseRewardsService::MAX_EVENT_DAYS }};
            function fromTemplate(id, replace) {
                var html = document.getElementById(id).innerHTML;
                Object.keys(replace).forEach(function (key) { html = html.split(key).join(replace[key]); });
                var holder = document.createElement(id === 'tplStaffRow' ? 'tbody' : 'div');
                holder.innerHTML = html.trim();
                return holder.firstElementChild;
            }
            document.addEventListener('click', function (e) {
                var add = e.target.closest('.js-add-staff');
                if (add) {
                    var table = add.parentElement.previousElementSibling;
                    var row = fromTemplate('tplStaffRow', { __T__: table.dataset.tier, __R__: table.dataset.next });
                    table.dataset.next = +table.dataset.next + 1;
                    (table.tBodies[0] || table).appendChild(row);
                    row.querySelector('input[data-picker]').focus();
                }
                var remove = e.target.closest('.js-remove-row');
                if (remove) { remove.closest('tr').remove(); }
                var days = document.getElementById('rewardsDays'), count = document.getElementById('rewardsDayCount');
                function setCount(n) { count.value = n; document.getElementById('rewardsDayCountText').textContent = n; }
                if (e.target.closest('.js-add-day') && days.children.length < max) {
                    days.appendChild(fromTemplate('tplDay', { __D__: days.children.length + 1 }));
                    setCount(days.children.length);
                }
                if (e.target.closest('.js-remove-day') && days.children.length > 1) {
                    days.lastElementChild.remove();
                    setCount(days.children.length);
                }
            });
        })();
        // The reset button asks before it submits (the save button does not).
        document.querySelectorAll('button[data-confirm-click]').forEach(function (button) {
            button.addEventListener('click', function (e) { if (!confirm(button.dataset.confirmClick)) { e.preventDefault(); } });
        });
    </script>
@endpush
