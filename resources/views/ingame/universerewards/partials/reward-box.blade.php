{{-- The picture box of one reward with its quantity; time-limited items show an hourglass. --}}
<div class="og-itembox" id="itemBox{{ $boxId }}">
    <div class="thumbnail tooltip" data-status="{{ $status }}" @if ($reward['kind'] === 'item' && $reward['days'] !== null) title="{{ __('t_rewards.time_limited', ['days' => $reward['days']]) }}" @endif>
        @if ($reward['image'] !== null)
            <img src="{{ $reward['image'] }}">
        @elseif ($reward['kind'] === 'officer')
            <div class="sprite officers200 {{ $reward['ref'] }}"></div>
        @else
            <div class="sprite officers200 darkMatter"></div>
        @endif
    </div>
    <div class="box"><div class="quantity">@if ($reward['kind'] === 'item' && $reward['days'] !== null)⏳ @endif{{ $reward['quantity'] }}</div></div>
</div>
