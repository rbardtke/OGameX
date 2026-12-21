{{-- One Commanding Staff bonus item of an Artefact Shop tier: $t (tier index), $b (row index), $bonus (or null),
     $itemLabels. The page's template renders it with placeholders for rows added in the browser. --}}
@php $bonusRef = (string)($bonus['ref'] ?? ''); @endphp
<div class="tier-row bonus-row">
    <label>{{ __('t_items.artefact_shop.admin_bonus') }}</label>
    @include('adminpanel::partials.item-picker', ['list' => 'items', 'name' => 'tiers[' . $t . '][bonus][' . $b . '][ref]', 'value' => $bonusRef, 'label' => $bonusRef === '' ? '' : ($itemLabels[$bonusRef] ?? $bonusRef)])
    <span class="amount">{{ __('t_items.artefact_shop.admin_amount') }} <input type="text" name="tiers[{{ $t }}][bonus][{{ $b }}][amount]" value="{{ $bonus['amount'] ?? 1 }}"> <button type="button" class="secondary small js-remove-bonus" title="{{ __('t_rewards.admin.remove_row') }}">&minus;</button></span>
</div>
