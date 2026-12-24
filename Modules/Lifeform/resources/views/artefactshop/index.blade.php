@extends('ingame.layouts.main')

@section('content')

<style>
    #artifactshop .as_info { display: flex; border: 1px solid #2c3640; margin: 10px; background: #0d1014; }
    #artifactshop .as_info > div { flex: 1; text-align: center; padding: 10px; border-right: 1px solid #2c3640; color: #6f9fc8; }
    #artifactshop .as_info > div:last-child { border-right: none; }
    #artifactshop .as_tier { border: 1px solid #2c3640; margin: 8px 10px; background: #0d1014; }
    #artifactshop .as_tier.current { border-color: #6f9fc8; }
    #artifactshop .as_tier h3 { margin: 0; padding: 5px; text-align: center; font-size: 13px; color: #fff; background: #141a20; }
    #artifactshop .as_items { display: flex; }
    #artifactshop .as_item { flex: 1; text-align: center; padding: 6px 4px; border-right: 1px solid #1e2328; font-size: 11px; }
    #artifactshop .as_item.bonus { background: #1a1610; border-right: none; flex: 0 0 140px; }
    #artifactshop .as_box { width: 70px; height: 70px; margin: 4px auto; border: 2px solid #8b7355; display: flex; align-items: center; justify-content: center; font-weight: bold; position: relative; }
    #artifactshop .as_box.r_uncommon { border-color: #c0c0c0; }
    #artifactshop .as_box.r_rare { border-color: #d4af37; }
    #artifactshop .as_box.r_epic { border-color: #a335ee; }
    #artifactshop .as_box .as_amount { position: absolute; right: 3px; bottom: 2px; }
    #artifactshop .as_claimed { color: #99cc00; font-size: 16px; }
    #artifactshop .as_btn { display: inline-block; padding: 2px 10px; border: 1px solid #3f6b2a; background: #2f5a1a; color: #fff; border-radius: 3px; }
    #artifactshop .as_headers { display: flex; font-size: 11px; color: #99cc00; text-align: center; }
    #artifactshop .as_headers div { flex: 1; padding: 3px; }
    #artifactshop .as_headers div.bonus { flex: 0 0 140px; color: #d29d00; }
    #artifactshop .as_note { margin: 10px; font-size: 11px; color: #848484; }
</style>

<div id="artifactshopcomponent" class="maincontent">
    <div id="artifactshop">
        <div id="planet" style="height: 50px;">
            <div id="header_text"><h2>{{ __('t_items.artefact_shop.title') }}</h2></div>
        </div>
        <div class="as_info">
            <div>
                <span class="tooltipHTML js_hideTipOnMobile" data-tooltip-title="{{ __('t_items.artefact_shop.bonus_tooltip', ['amount' => $bonusPerDay]) }}">🛈</span>
                {{ __('t_items.artefact_shop.discoveries', ['used' => number_format($state['discoveries']['used'], 0, ',', ','), 'total' => number_format($state['discoveries']['total'], 0, ',', ',')]) }}<br>
                <span style="color: #d43635;">{{ __('t_items.artefact_shop.discoveries_bonus', ['amount' => number_format($state['bonus_left'], 0, ',', ',')]) }}</span>
            </div>
            <div>{{ __('t_items.artefact_shop.artefacts', ['amount' => number_format($state['artefacts'], 0, ',', ','), 'cap' => number_format($state['cap'], 0, ',', ',')]) }}</div>
            <div>{{ __('t_items.artefact_shop.event_duration') }}<br><span class="js_eventTime" data-seconds="{{ $state['remaining'] }}"></span></div>
        </div>
        @if (!$state['active'])
            <p class="as_note" style="text-align: center; font-size: 13px;">{{ __('t_items.artefact_shop.no_event') }}</p>
        @endif
        @foreach ($state['tiers'] as $tier)
            <div class="as_tier {{ $tier['tier'] === $state['current_tier'] ? 'current' : '' }}">
                <h3>{{ __('t_items.artefact_shop.tier_rewards', ['tier' => $tier['tier']]) }}</h3>
                <div class="as_headers">
                    <div>{{ __('t_items.artefact_shop.buy_with_artefacts') }} ({{ number_format($tier['price'], 0, ',', ',') }})</div>
                    @if ($tier['bonus'])<div class="bonus">{{ __('t_items.artefact_shop.bonus_header') }}</div>@endif
                </div>
                <div class="as_items">
                    @foreach ($tier['items'] as $item)
                        <div class="as_item">
                            <div>{{ $item['title'] }}</div>
                            <div class="as_box r_{{ $item['rarity'] }} tooltipHTML js_hideTipOnMobile" data-tooltip-title="{{ $item['tooltip'] }}"><span class="as_amount">{{ $item['amount'] }}</span></div>
                            @if ($item['claimed'])
                                <span class="as_claimed">✓</span>
                            @elseif ($tier['buyable'] && $item['refusal'] !== null)
                                <span class="as_btn tooltip" style="opacity: .4; cursor: default;" data-tooltip-title="{{ $item['refusal'] }}">{{ __('t_items.artefact_shop.buy') }}</span>
                            @elseif ($tier['buyable'])
                                <a href="javascript:void(0);" class="as_btn js_claim" data-tier="{{ $tier['tier'] }}" data-slot="standard" data-index="{{ $item['index'] }}">{{ __('t_items.artefact_shop.buy') }}</a>
                            @elseif (!$tier['unlocked'])
                                <span>{{ __('t_items.artefact_shop.locked', ['day' => $tier['tier']]) }}</span>
                            @else
                                <span>−</span>
                            @endif
                        </div>
                    @endforeach
                    @if ($tier['bonus'])
                        <div class="as_item bonus">
                            @foreach ($tier['bonus']['items'] as $bonusItem)
                                <div>{{ $bonusItem['title'] }}</div>
                                <div class="as_box r_{{ $bonusItem['rarity'] }} tooltipHTML js_hideTipOnMobile" data-tooltip-title="{{ $bonusItem['tooltip'] }}"><span class="as_amount">{{ $bonusItem['amount'] }}</span></div>
                            @endforeach
                            @if ($tier['bonus']['claimed'])
                                <span class="as_claimed">✓</span>
                            @elseif ($tier['bonus']['available'])
                                <a href="javascript:void(0);" class="as_btn js_claim" data-tier="{{ $tier['tier'] }}" data-slot="bonus">{{ __('t_items.artefact_shop.take') }}</a>
                            @else
                                <span>−</span>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
        <p class="as_note">{{ __('t_items.artefact_shop.info') }} {{ __('t_items.artefact_shop.info_staff') }}</p>
    </div>
</div>

<script type="text/javascript">
    $(function () {
        var $time = $('.js_eventTime'), end = Date.now() + parseInt($time.data('seconds'), 10) * 1000;
        function tick() {
            var left = Math.max(0, Math.round((end - Date.now()) / 1000));
            var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
            $time.text((d > 0 ? d + 'd ' : '') + h + 'h ' + m + 'm ' + s + 's');
        }
        tick();
        setInterval(tick, 1000);
        $('.js_claim').on('click', function () {
            var $b = $(this);
            $.post('{{ route('artefactshop.claim') }}', {_token: '{{ csrf_token() }}', tier: $b.data('tier'), slot: $b.data('slot'), index: $b.data('index')}, function (r) {
                fadeBox(r.message, r.error);
                if (!r.error) { setTimeout(function () { location.reload(); }, 800); }
            }, 'json');
        });
    });
</script>

@endsection
