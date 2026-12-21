@extends('ingame.layouts.main')

@section('content')

    @foreach (['success' => '#99cc00', 'error' => '#d43635'] as $key => $colour)
        @if (session($key))
            <div class="alert" style="color: {{ $colour }}; padding: 5px; text-align: center;">{{ session($key) }}</div>
        @endif
    @endforeach

    <style>
        #artefactShopAdmin select { max-width: 260px; }
        #artefactShopAdmin .tier { border-bottom: 1px solid #1e2328; padding: 6px 0; }
        #artefactShopAdmin .tier .row { display: flex; align-items: center; gap: 6px; margin: 2px 0; }
        #artefactShopAdmin .tier .row label { width: 170px; }
        #artefactShopAdmin input.amount { width: 40px; }
    </style>

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_items.artefact_shop.title') }}</h2>
        </div>

        <div id="buttonz">
            <div class="header"><h2>{{ __('t_items.artefact_shop.title') }}</h2></div>
            <div class="content" id="artefactShopAdmin">
                <div class="buddylistContent">
                    <p class="smallFont" style="padding: 8px;">{{ __('t_items.artefact_shop.admin_intro') }}</p>
                    <form action="{{ route('admin.artefactshop.update') }}" method="post">
                        {{ csrf_field() }}
                        <div class="group bborder" style="display: block;">
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">{{ __('t_items.artefact_shop.admin_start') }}</label>
                                <div class="thefield"><input type="datetime-local" name="start" value="{{ $start }}"></div>
                            </div>
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">{{ __('t_items.artefact_shop.admin_end') }}</label>
                                <div class="thefield"><input type="datetime-local" name="end" value="{{ $end }}"></div>
                            </div>
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">{{ __('t_items.artefact_shop.admin_cap') }}</label>
                                <div class="thefield"><input type="text" class="textInput w100 textCenter" name="cap" value="{{ $config['cap'] }}"></div>
                            </div>
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">{{ __('t_items.artefact_shop.admin_bonus_per_day') }}</label>
                                <div class="thefield"><input type="text" class="textInput w100 textCenter" name="bonus_per_day" value="{{ $config['bonus_per_day'] }}"></div>
                            </div>
                            <div class="fieldwrapper">
                                <label class="styled textBeefy">{{ __('t_items.artefact_shop.admin_bonus_chance') }}</label>
                                <div class="thefield"><input type="text" class="textInput w100 textCenter" name="bonus_artefact_chance" value="{{ $config['bonus_artefact_chance'] }}"></div>
                                <div class="smallFont">{{ __('t_items.artefact_shop.admin_bonus_chance_desc') }}</div>
                            </div>
                        </div>

                        @for ($t = 0; $t < $tierCount; $t++)
                            @php $tier = $config['tiers'][$t] ?? ['price' => 0, 'items' => [], 'bonus' => []]; @endphp
                            <div class="tier">
                                <p class="textBeefy">{{ __('t_items.artefact_shop.tier', ['tier' => $t + 1]) }}</p>
                                <div class="row">
                                    <label>{{ __('t_items.artefact_shop.admin_price') }}</label>
                                    <input type="text" class="textInput w100" name="tiers[{{ $t }}][price]" value="{{ $tier['price'] }}">
                                </div>
                                @for ($i = 0; $i < $itemsPerTier; $i++)
                                    @php $reward = $tier['items'][$i] ?? null; @endphp
                                    <div class="row">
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
                                {{-- The bonus items, plus one empty row to add another. --}}
                                @for ($b = 0; $b <= count($tier['bonus'] ?? []) && $b < \Modules\Lifeform\GameConstants\ArtefactShopConstants::MAX_BONUS_ITEMS; $b++)
                                    @php $bonus = $tier['bonus'][$b] ?? null; @endphp
                                    <div class="row">
                                        <label>{{ __('t_items.artefact_shop.admin_bonus') }}</label>
                                        <select name="tiers[{{ $t }}][bonus][{{ $b }}][ref]">
                                            <option value="">{{ __('t_items.artefact_shop.admin_none') }}</option>
                                            @foreach ($options as $ref => $label)
                                                <option value="{{ $ref }}" @selected(($bonus['ref'] ?? '') === $ref)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        {{ __('t_items.artefact_shop.admin_amount') }} <input type="text" class="amount" name="tiers[{{ $t }}][bonus][{{ $b }}][amount]" value="{{ $bonus['amount'] ?? 1 }}">
                                    </div>
                                @endfor
                            </div>
                        @endfor

                        <div class="textCenter" style="padding: 10px;">
                            <label><input type="checkbox" name="reset" value="1"> {{ __('t_items.artefact_shop.admin_reset') }}</label><br><br>
                            <input type="submit" class="btn_blue" value="{{ __('t_items.artefact_shop.admin_save') }}">
                        </div>
                    </form>

                    <p class="box_highlight textCenter no_buddies">{{ __('t_items.artefact_shop.admin_grant') }}</p>
                    <form action="{{ route('admin.artefactshop.grant') }}" method="post" class="textCenter" style="padding: 10px;">
                        {{ csrf_field() }}
                        {{ __('t_items.artefact_shop.admin_username') }} <input type="text" class="textInput w100" name="username">
                        {{ __('t_items.artefact_shop.admin_amount') }} <input type="text" class="textInput w100" name="amount" value="1000">
                        <input type="submit" class="btn_blue" value="{{ __('t_items.artefact_shop.admin_grant') }}">
                    </form>
                </div>
            </div>
        </div>
    </div>

@endsection
