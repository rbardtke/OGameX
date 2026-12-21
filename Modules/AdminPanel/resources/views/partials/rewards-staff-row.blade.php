{{-- One Commanding Staff reward row of a Universe Rewards rank: $t (rank index), $r (row index), $reward (or null),
     $rewardLabels. The page's template renders it with placeholders for rows added in the browser. --}}
@php $value = $reward === null ? '' : $reward['kind'] . ':' . $reward['ref']; @endphp
<tr>
    <td>
        @include('adminpanel::partials.item-picker', ['list' => 'rewards', 'name' => 'tiers[' . $t . '][staff][' . $r . '][reward]', 'value' => $value, 'label' => $value === '' ? '' : ($rewardLabels[$value] ?? $value)])
    </td>
    <td><input type="text" class="num" name="tiers[{{ $t }}][staff][{{ $r }}][amount]" value="{{ $reward['amount'] ?? 1 }}"></td>
    <td><input type="text" class="num" name="tiers[{{ $t }}][staff][{{ $r }}][days]" value="{{ $reward['days'] ?? '' }}"></td>
    <td><button type="button" class="secondary small js-remove-row" title="{{ __('t_rewards.admin.remove_row') }}">&minus;</button></td>
</tr>
