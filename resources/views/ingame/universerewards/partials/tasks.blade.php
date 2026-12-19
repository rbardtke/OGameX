{{-- Tasks tab: the player's Tritium, then today's tasks by Tritium value; a done task carries a check mark. --}}
<div class="tritiumstage playervalue">
    <div class="tritiumamount">{{ __('t_rewards.you_have', ['amount' => \OGame\Facades\AppUtil::formatNumber($tritium)]) }}</div>
    <div class="tritiumicon"></div>
</div>
@foreach ($groups as $value => $tasks)
    <div class="tritiumstage">
        <div class="tritiumicon"></div>
        <div class="tritiumvalue">{{ __('t_rewards.tritium_value', ['value' => \OGame\Facades\AppUtil::formatNumber($value)]) }}</div>
    </div>
    @foreach ($tasks as $task)
        <div class="rewardlist-item">
            <div class="rewardlistimage rewardheader">
                <div class="rewardlist-item-icon">
                    <img src="/img/rewards/{{ $task['type'] }}.png">
                </div>
                <div class="rewardlist-item-text">
                    <h3>{{ __('t_rewards.task.' . $task['type'] . '.title') }}</h3>
                    <div class="rewardlist-item-wrapper">
                        <p>{!! $task['type'] === 'complete_expedition' && $task['amount'] > 1
                            ? __('t_rewards.task.complete_expedition.description_many', ['amount' => $task['amount']])
                            : ($task['type'] === 'start_building' && $task['target'] === null
                            ? __('t_rewards.task.start_building.description_any')
                            : __('t_rewards.task.' . $task['type'] . '.description', ['amount' => $task['amount'], 'target' => e($task['target_name'])])) !!}</p>
                        <br>
                        @if ($task['amount'] > 1)
                            <p>{!! __('t_rewards.progress', ['done' => $task['progress'], 'total' => $task['amount']]) !!}</p>
                        @endif
                    </div>
                    <div class="rewardlist-item-bottom"></div>
                </div>
            </div>
            @if ($task['done'])
                <div class="reward-claimed-text">
                    <img class="rewardwarningicon" src="/img/rewards/task_done.png">
                </div>
            @endif
        </div>
        <br>
    @endforeach
@endforeach
<div id="commandingstaff">{!! __('t_rewards.staff_bonus', ['percent' => $staffBonus, 'staff' => '<a href="' . route('premium.index', ['openDetail' => 12]) . '" target="_self">' . e(__('t_rewards.commanding_staff')) . '</a>']) !!}</div>
