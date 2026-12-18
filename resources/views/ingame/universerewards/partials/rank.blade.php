{{-- A rank tab: the Tritium needed, the rewards to pick one of, and the additional Commanding Staff rewards. --}}
@php
    $chosen = $claim['reward'] ?? null;
    $selectable = $reached && $claim === null;
@endphp
<div id="select_one" class="{{ $claim !== null ? 'undermark' : '' }}">
    @if ($claim !== null && isset($rewards[$chosen]))
        {{ __('t_rewards.reward_selected', ['reward' => $rewards[$chosen]['name']]) }}
    @elseif ($reached)
        {{ __('t_rewards.select_one') }}
    @else
        {!! __('t_rewards.rank_progress', ['amount' => '<span class="overmark">' . \OGame\Facades\AppUtil::formatNumber($tritium) . '</span>', 'threshold' => \OGame\Facades\AppUtil::formatNumber($threshold)]) !!}
    @endif
</div>
@if ($rewards === [] && $staff === [])
    <p style="text-align: center; padding: 20px;">{{ __('t_rewards.no_rewards') }}</p>
@endif
<div class="normalRewards">
    @foreach ($rewards as $index => $reward)
        @php($on = $claim === null ? $reached : $chosen === $index)
        <div class="singleReward" data-id="{{ $index }}" @if (!$selectable) disabled="disabled" @endif>
            <div class="rewardName">{{ $reward['name'] }}</div>
            @include('ingame.universerewards.partials.reward-box', ['reward' => $reward, 'boxId' => $index, 'status' => $on ? 'on' : 'off'])
        </div>
    @endforeach
</div>
@if ($staff !== [])
    <div id="select_one">{!! __('t_rewards.additional', ['staff' => '<a href="' . route('premium.index', ['openDetail' => 12]) . '" style="color: #d29d00;">' . e(__('t_rewards.commanding_staff')) . '</a>']) !!}</div>
    <div class="additionalRewards">
        @foreach ($staff as $index => $reward)
            @php($on = $claim === null ? $reached && $hasStaff : (bool)$claim['staff'])
            <div class="singleReward" data-id="staff{{ $index }}" disabled="disabled">
                <div class="rewardName">{{ $reward['name'] }}</div>
                @include('ingame.universerewards.partials.reward-box', ['reward' => $reward, 'boxId' => 'staff' . $index, 'status' => $on ? 'on' : 'off'])
            </div>
        @endforeach
    </div>
@endif
