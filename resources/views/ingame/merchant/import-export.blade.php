@extends('ingame.layouts.main')

@section('content')

<style>
    #div_traderImportExport .item_box { width: 136px; height: 136px; margin: 2px; display: flex; align-items: center; justify-content: center; text-align: center; font-weight: bold; padding: 6px; box-sizing: border-box; background: #0d1014; }
    #div_traderImportExport .item_box.r_common { border: 2px solid #8b7355; }
    #div_traderImportExport .item_box.r_uncommon { border: 2px solid #c0c0c0; }
    #div_traderImportExport .item_box.r_rare { border: 2px solid #d4af37; }
    #div_traderImportExport .item_box.r_epic { border: 2px solid #a335ee; }
    #div_traderImportExport .import_bargain { display: inline-block; margin: 6px 4px 0 0; }
    #div_traderImportExport .hidden { display: none; }
</style>

<div id="eventboxContent" style="display: none">
    <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
</div>
<div id="traderOverviewcomponent" class="maincontent">
    <div id="traderOverview">
        <div id="inhalt">
            <div id="planet" style="background-position: -546px -220px; height: 250px;" class="detail">
                <div id="header_text" style="display: block;">
                    <h2>{{ __('t_merchant.import_export') }}</h2>
                    <a class="back_to_overview js_backToOverview tooltip js_hideTipOnMobile right" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}" style="display: inline;"></a>
                </div>
            </div>
            <div class="c-left c-small"></div>
            <div class="c-right c-small"></div>

            <div id="div_traderImportExport" class="div_trader">
                <div class="header"><h2>{{ __('t_merchant.import_export') }}</h2></div>
                <div class="content">
                    <p class="stimulus">{{ __('t_merchant.import_export_desc') }}</p>

                    <div class="left_box">
                        <div class="left_header"><h2>{{ __('t_merchant.import.offer_of_the_day') }}</h2></div>
                        <div class="left_content">
                            <div class="image_140px">
                                <div class="item_box js_itemBox tooltipHTML js_hideTipOnMobile r_{{ $offer['rarity'] }}"></div>
                            </div>
                            <p class="js_itemText"></p>
                            <div class="js_bargain">
                                <p class="bargain_text js_bargainText"></p>
                                <a href="javascript:void(0);" class="import_bargain change js_change">{{ __('t_merchant.import.exchange') }}</a>
                                <a href="javascript:void(0);" class="import_bargain take js_take">{{ __('t_merchant.import.take_item') }}</a>
                                <p class="bargain_cost js_bargainCost"></p>
                            </div>
                        </div>
                        <div class="left_footer"></div>
                    </div>

                    <div class="right_box">
                        <div class="right_header"><h2>{{ __('t_merchant.import.trade') }}</h2></div>
                        <div class="right_content js_payArea">
                            @include('ingame.merchant.partials.trader-payment', ['bodies' => $bodies, 'values' => $values])
                            <table class="table_ressources_sum" cellspacing="0" cellpadding="0">
                                <tr class="even"><td>{{ __('t_merchant.import.price') }}</td><td class="sum js_import_price">0</td></tr>
                                <tr class="odd"><td>{{ __('t_merchant.import.total') }}</td><td class="sum js_sum_price">0</td></tr>
                            </table>
                            <a href="javascript:void(0);" class="pay disabled js_pay">{{ __('t_merchant.import.pay') }}</a>
                        </div>
                        <div class="right_footer"></div>
                    </div>
                    <br class="clearfloat">
                </div>
                <div class="footer"></div>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    (function () {
        var offer = @json($offer);
        var payment;
        var containerTitles = {
            common: @json(__('t_merchant.import.normal_container')),
            uncommon: @json(__('t_merchant.import.container_uncommon')),
            rare: @json(__('t_merchant.import.container_rare')),
            epic: @json(__('t_merchant.import.container_epic'))
        };
        var texts = {
            itemText: @json(__('t_merchant.import.item_text', ['item' => '__ITEM__'])),
            bargain: @json(__('t_merchant.import.bargain_text', ['cost' => '__COST__', 'times' => \OGame\GameConstants\AuctionConstants::CONTAINER_EXCHANGES])),
            costs: @json(__('t_merchant.import.costs', ['cost' => '__COST__'])),
            noOffer: @json(__('t_merchant.import.no_offer'))
        };

        function price() { return offer.bought ? 0 : offer.price; }

        function refresh() {
            var sum = Math.min(payment ? payment.value() : 0, offer.price);
            $('.js_import_price').text(traderFormat(offer.price)).toggleClass('green_text', !offer.bought && sum >= offer.price);
            $('.js_sum_price').text(traderFormat(offer.bought ? offer.price : sum));
            $('.js_pay').toggleClass('disabled', offer.bought || sum < offer.price);
        }

        function show() {
            var box = $('.js_itemBox').attr('class', 'item_box js_itemBox tooltipHTML js_hideTipOnMobile r_' + offer.rarity);
            if (offer.item) {
                box.text(offer.item.title).attr('data-tooltip-title', offer.item.tooltip);
                $('.js_itemText').text(texts.itemText.replace('__ITEM__', offer.item.title));
            } else {
                box.text(containerTitles[offer.rarity]).attr('data-tooltip-title', containerTitles[offer.rarity]);
                $('.js_itemText').text('');
            }
            var canChange = offer.bought && !offer.taken && offer.exchangesLeft > 0;
            $('.js_bargain').toggle(offer.bought);
            $('.js_bargainText').text(offer.taken ? texts.noOffer : texts.bargain.replace('__COST__', traderFormat(offer.exchangeCost)));
            $('.js_change').toggleClass('hidden', !canChange);
            $('.js_bargainCost').toggleClass('hidden', !canChange).text(texts.costs.replace('__COST__', traderFormat(offer.exchangeCost)));
            $('.js_take').toggleClass('hidden', !offer.bought || offer.taken);
            $('.js_payArea').toggle(!offer.bought);
            refresh();
        }

        function send(action, extra) {
            $.post('{{ route('merchant.import-export.action') }}', $.extend({_token: '{{ csrf_token() }}', action: action}, extra || {}), function (r) {
                if (r.message) { fadeBox(r.message, r.error); }
                if (!r.error) {
                    offer = r.offer;
                    payment.setBodies(r.bodies, r.honour);
                    show();
                    if (typeof getAjaxResourcebox === 'function') { getAjaxResourcebox(); }
                }
            }, 'json');
        }

        $(function () {
            payment = new TraderPayment($('.js_traderPayment'), @json($bodies), {{ $honour }}, @json($values), price, refresh);
            show();
            $('.js_pay').on('click', function () { if (!$(this).hasClass('disabled')) { send('trade', payment.payload()); } });
            $('.js_change').on('click', function () { send('bargain'); });
            $('.js_take').on('click', function () { send('takeItem'); });
        });
    })();
</script>

@endsection
