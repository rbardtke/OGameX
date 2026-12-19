@extends('adminpanel::layouts.panel')
@section('title', __('t_items.artefact_shop.title'))

@section('content')
    <style>
        .tier-row { display: flex; align-items: center; gap: 8px; margin: 4px 0; }
        .tier-row > label { width: 170px; }
        .tier-row select { max-width: 260px; }
        .tier-row input.amount { width: 60px; text-align: center; }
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

        <div class="grid two mt">
            @for ($t = 0; $t < $tierCount; $t++)
                @php $tier = $config['tiers'][$t] ?? ['price' => 0, 'items' => [], 'bonus' => null]; @endphp
                <div class="card">
                    <h2>{{ __('t_items.artefact_shop.tier', ['tier' => $t + 1]) }}</h2>
                    <div class="body">
                        <div class="tier-row">
                            <label>{{ __('t_items.artefact_shop.admin_price') }}</label>
                            <input type="text" name="tiers[{{ $t }}][price]" value="{{ $tier['price'] }}">
                        </div>
                        @for ($i = 0; $i < $itemsPerTier; $i++)
                            @php $reward = $tier['items'][$i] ?? null; @endphp
                            <div class="tier-row">
                                <label>{{ __('t_items.artefact_shop.admin_item', ['n' => $i + 1]) }}</label>
                                <select name="tiers[{{ $t }}][items][{{ $i }}][ref]" data-value="{{ $reward['ref'] ?? '' }}">
                                    <option value="">{{ __('t_items.artefact_shop.admin_none') }}</option>
                                    @foreach ($options as $ref => $label)
                                        <option value="{{ $ref }}" @selected(($reward['ref'] ?? '') === $ref)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                {{ __('t_items.artefact_shop.admin_amount') }} <input type="text" class="amount" name="tiers[{{ $t }}][items][{{ $i }}][amount]" value="{{ $reward['amount'] ?? 1 }}">
                            </div>
                        @endfor
                        <div class="tier-row">
                            <label>{{ __('t_items.artefact_shop.admin_bonus') }}</label>
                            <select name="tiers[{{ $t }}][bonus][ref]" data-value="{{ $tier['bonus']['ref'] ?? '' }}">
                                <option value="">{{ __('t_items.artefact_shop.admin_none') }}</option>
                                @foreach ($options as $ref => $label)
                                    <option value="{{ $ref }}" @selected(($tier['bonus']['ref'] ?? '') === $ref)>{{ $label }}</option>
                                @endforeach
                            </select>
                            {{ __('t_items.artefact_shop.admin_amount') }} <input type="text" class="amount" name="tiers[{{ $t }}][bonus][amount]" value="{{ $tier['bonus']['amount'] ?? 1 }}">
                        </div>
                    </div>
                </div>
            @endfor
        </div>

        <div class="actions-bar" style="align-items: center;">
            <label><input type="checkbox" name="reset" value="1"> {{ __('t_items.artefact_shop.admin_reset') }}</label>
            <button type="submit">{{ __('t_items.artefact_shop.admin_save') }}</button>
        </div>
    </form>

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
