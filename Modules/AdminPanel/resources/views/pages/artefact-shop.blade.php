@extends('adminpanel::layouts.panel')
@section('title', __('t_items.artefact_shop.title'))

@section('content')
    @php
        $pickerItems = \Modules\AdminPanel\Support\ItemPicker::fromItems($options);
        $itemLabels = \Modules\AdminPanel\Support\ItemPicker::labels($pickerItems);
    @endphp
    @include('adminpanel::partials.item-picker-options', ['id' => 'items', 'options' => $pickerItems])
    <style>
        /* Label, item picker, amount: the picker takes what is left, narrow cards stack the label on top. */
        .tier-row { display: grid; grid-template-columns: 130px minmax(0, 1fr) auto; align-items: center; gap: 6px 10px; margin: 6px 0; }
        .tier-row .picker { width: 100%; }
        .tier-row .amount { display: flex; align-items: center; gap: 6px; white-space: nowrap; color: var(--muted); }
        .tier-row .amount input { width: 60px; text-align: center; }
        .tier-row input.price { width: 120px; }
        /* Tier cards side by side, two per row, down to narrow windows. */
        .grid.tiers { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (max-width: 760px) { .grid.tiers { grid-template-columns: minmax(0, 1fr); } }
        button.small { padding: 3px 10px; }
        @container (max-width: 460px) {
            .tier-row { grid-template-columns: minmax(0, 1fr) auto; }
            .tier-row > label { grid-column: 1 / -1; }
        }
    </style>

    <p class="muted">{{ __('t_items.artefact_shop.admin_intro') }}</p>

    <form action="{{ route('admin.artefactshop.update') }}" method="post">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">

        <div class="card">
            <h2>{{ __('t_items.artefact_shop.title') }}</h2>
            <div class="field">
                <label>{{ __('t_items.artefact_shop.admin_start') }}</label>
                <div><input type="datetime-local" name="start" value="{{ $start }}"></div>
            </div>
            <div class="field">
                <label>{{ __('t_items.artefact_shop.admin_end') }}</label>
                <div><input type="datetime-local" name="end" value="{{ $end }}"></div>
            </div>
            <div class="field">
                <label>{{ __('t_items.artefact_shop.admin_cap') }}</label>
                <div><input type="text" name="cap" value="{{ $config['cap'] }}"></div>
            </div>
            <div class="field">
                <label>{{ __('t_items.artefact_shop.admin_bonus_per_day') }}</label>
                <div><input type="text" name="bonus_per_day" value="{{ $config['bonus_per_day'] }}"></div>
            </div>
            <div class="field">
                <label>{{ __('t_items.artefact_shop.admin_bonus_chance') }}</label>
                <div><input type="text" name="bonus_artefact_chance" value="{{ $config['bonus_artefact_chance'] }}"></div>
                <div class="hint">{{ __('t_items.artefact_shop.admin_bonus_chance_desc') }}</div>
            </div>
        </div>

        <div class="grid tiers mt">
            @for ($t = 0; $t < $tierCount; $t++)
                @php $tier = $config['tiers'][$t] ?? ['price' => 0, 'items' => [], 'bonus' => []]; @endphp
                <div class="card">
                    <h2>{{ __('t_items.artefact_shop.tier', ['tier' => $t + 1]) }}</h2>
                    <div class="body">
                        <div class="tier-row">
                            <label>{{ __('t_items.artefact_shop.admin_price') }}</label>
                            <div><input type="text" class="price" name="tiers[{{ $t }}][price]" value="{{ $tier['price'] }}"></div>
                        </div>
                        @for ($i = 0; $i < $itemsPerTier; $i++)
                            @php
                                $reward = $tier['items'][$i] ?? null;
                                $ref = (string)($reward['ref'] ?? '');
                            @endphp
                            <div class="tier-row">
                                <label>{{ __('t_items.artefact_shop.admin_item', ['n' => $i + 1]) }}</label>
                                @include('adminpanel::partials.item-picker', ['list' => 'items', 'name' => 'tiers[' . $t . '][items][' . $i . '][ref]', 'value' => $ref, 'label' => $ref === '' ? '' : ($itemLabels[$ref] ?? $ref)])
                                <span class="amount">{{ __('t_items.artefact_shop.admin_amount') }} <input type="text" name="tiers[{{ $t }}][items][{{ $i }}][amount]" value="{{ $reward['amount'] ?? 1 }}"></span>
                            </div>
                        @endfor
                        <div class="js-bonus-list" data-tier="{{ $t }}" data-next="{{ count($tier['bonus']) }}">
                            @foreach ($tier['bonus'] as $b => $bonus)
                                @include('adminpanel::partials.artefact-bonus-row', ['t' => $t, 'b' => $b, 'bonus' => $bonus])
                            @endforeach
                        </div>
                        <button type="button" class="secondary small js-add-bonus">+ {{ __('t_items.artefact_shop.admin_add_bonus') }}</button>
                    </div>
                </div>
            @endfor
        </div>

        <div class="actions-bar" style="align-items: center;">
            <label><input type="checkbox" name="reset" value="1"> {{ __('t_items.artefact_shop.admin_reset') }}</label>
            <button type="submit">{{ __('t_items.artefact_shop.admin_save') }}</button>
        </div>
    </form>

    {{-- Bonus rows added in the browser: placeholders __T__ (tier) and __B__ (row). --}}
    <template id="tplBonusRow">@include('adminpanel::partials.artefact-bonus-row', ['t' => '__T__', 'b' => '__B__', 'bonus' => null])</template>

    <div class="card mt">
        <h2>{{ __('t_items.artefact_shop.admin_grant') }}</h2>
        <div class="body">
            <form action="{{ route('admin.artefactshop.grant') }}" method="post" class="inline">
                @csrf
                <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
                {{ __('t_items.artefact_shop.admin_username') }} <input type="text" name="username">
                {{ __('t_items.artefact_shop.admin_amount') }} <input type="text" name="amount" value="1000">
                <button type="submit">{{ __('t_items.artefact_shop.admin_grant') }}</button>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Commanding Staff bonus items can be added (up to {{ \Modules\Lifeform\GameConstants\ArtefactShopConstants::MAX_BONUS_ITEMS }} a tier) and removed.
        document.addEventListener('click', function (e) {
            var add = e.target.closest('.js-add-bonus');
            if (add) {
                var list = add.previousElementSibling;
                if (list.children.length >= {{ \Modules\Lifeform\GameConstants\ArtefactShopConstants::MAX_BONUS_ITEMS }}) { return; }
                var holder = document.createElement('div');
                holder.innerHTML = document.getElementById('tplBonusRow').innerHTML.split('__T__').join(list.dataset.tier).split('__B__').join(list.dataset.next).trim();
                list.dataset.next = +list.dataset.next + 1;
                list.appendChild(holder.firstElementChild);
                list.lastElementChild.querySelector('input[data-picker]').focus();
            }
            var remove = e.target.closest('.js-remove-bonus');
            if (remove) { remove.closest('.bonus-row').remove(); }
        });
    </script>
@endpush
