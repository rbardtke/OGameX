{{-- The Import / Export below the merchant header: the full page (import-export.blade.php) and the in-place switch (?ajax=1) both render this. --}}
<style>
    #div_traderImportExport p.stimulus { text-align: center; }
    #div_traderImportExport .image_140px .item_picture { position: absolute; top: 0; left: 0; width: 140px; height: 140px; z-index: 1; background-repeat: no-repeat; background-position: center; background-size: 140px 140px; display: flex; align-items: center; justify-content: center; text-align: center; font-weight: bold; color: #fff; padding: 10px; box-sizing: border-box; }
    #div_traderImportExport .image_140px .detail_button .ecke { display: block; }
    #div_traderImportExport table.import_price { display: table !important; float: none !important; width: 190px !important; margin: 0 auto 10px; }
    #div_traderImportExport .import_price td { height: 17px; line-height: 17px; padding: 3px; }
    #div_traderImportExport .import_price .import_label { color: #fff; font-weight: bold; text-align: left; }
    #div_traderImportExport .import_price .import_value { color: #848484; text-align: right; }
    #div_traderImportExport .import_price .import_value.green_text { color: #4EA31B; }
    #div_traderImportExport .hidden { display: none; }
    #div_traderImportExport .source.disabled { opacity: .4; cursor: default; }
    #div_traderImportExport .selectWrapper .dropdown { width: 235px !important; text-align: left; vertical-align: top; margin-top: 2px; }
</style>

<div id="div_traderImportExport" class="div_trader">
    <div class="header"><h2>{{ __('t_merchant.import_export') }}</h2></div>
    <div class="content">
        <p class="stimulus">{{ __('t_merchant.import_export_desc') }}</p>

        <div class="left_box">
            <div class="left_header"><h2>{{ __('t_merchant.import.offer_of_the_day') }}</h2></div>
            <div class="left_content">
                <div class="image_140px">
                    <div class="item_picture js_itemPicture"></div>
                    <a href="javascript:void(0);" class="detail_button tooltipHTML js_hideTipOnMobile js_itemBox r_{{ $offer['rarity'] }}_140px">
                        <span class="ecke"><span class="amount js_itemAmount"></span></span>
                    </a>
                </div>
                <table class="import_price" cellspacing="0" cellpadding="0">
                    <tr class="odd"><td class="import_label">{{ __('t_merchant.import.price') }}</td><td class="import_value js_import_price">0</td></tr>
                    <tr class="even"><td class="import_label">{{ __('t_merchant.import.total') }}</td><td class="import_value js_sum_price">0</td></tr>
                </table>
            </div>
            <div class="left_footer"></div>
        </div>

        <div class="right_box">
            <div class="right_header"><h2>{{ __('t_merchant.import.trade') }}</h2></div>
            <div class="right_content">
                <div class="bargain_overlay js_bargain" style="display: none;">
                    <p class="got_item_text js_itemText"></p>
                    <p class="bargain_text js_bargainText"></p>
                    <a href="javascript:void(0);" class="bargain import_bargain change js_change">{{ __('t_merchant.import.exchange') }}</a>
                    <a href="javascript:void(0);" class="bargain import_bargain take js_take">{{ __('t_merchant.import.take_item') }}</a>
                    <br class="clearfloat">
                    <p class="bargain_cost js_bargainCost"></p>
                </div>
                <div class="payment js_payArea">
                    @include('ingame.merchant.partials.trader-payment', ['bodies' => $bodies, 'values' => $values])
                    <a href="javascript:void(0);" class="pay disabled js_pay">{{ __('t_merchant.import.pay') }}</a>
                </div>
            </div>
            <div class="right_footer"></div>
        </div>
        <br class="clearfloat">
    </div>
    <div class="footer"></div>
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
        // Pictures of unopened containers; a container without one shows its name.
        var containerPictures = {
            common: @json(asset('img/merchant/container-common.jpg'))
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
            $('.js_sum_price').text(traderFormat(offer.bought ? 0 : sum));
            $('.js_pay').toggleClass('disabled', offer.bought || sum < offer.price);
        }

        function show() {
            var box = $('.js_itemBox').attr('class', 'detail_button tooltipHTML js_hideTipOnMobile js_itemBox r_' + offer.rarity + '_140px');
            if (offer.item) {
                box.attr('data-tooltip-title', offer.item.tooltip);
                $('.js_itemPicture').text('').css('background-image', $.map(offer.item.pictures, function (p) { return "url('" + p + "')"; }).join(', '));
                $('.js_itemAmount').text(traderFormat(offer.item.amount));
                $('.js_itemText').text(texts.itemText.replace('__ITEM__', offer.item.title));
            } else {
                box.attr('data-tooltip-title', containerTitles[offer.rarity]);
                var picture = containerPictures[offer.rarity];
                $('.js_itemPicture').css('background-image', picture ? "url('" + picture + "')" : 'none').text(picture ? '' : containerTitles[offer.rarity]);
                $('.js_itemAmount').text('?');
                $('.js_itemText').text('');
            }
            if (typeof initTooltips === 'function') { initTooltips(box); }
            var canChange = offer.bought && !offer.taken && offer.exchangesLeft > 0;
            $('.js_bargain').toggle(offer.bought);
            $('.js_bargainText').text(offer.taken ? texts.noOffer : texts.bargain.replace('__COST__', traderFormat(offer.exchangeCost)));
            $('.js_change').toggleClass('hidden', !canChange);
            $('.js_bargainCost').toggleClass('hidden', !canChange).text(texts.costs.replace('__COST__', traderFormat(offer.exchangeCost)));
            $('.js_take').toggleClass('hidden', !offer.bought || offer.taken);
            $('.js_payArea').toggle(!offer.bought);
            refresh();
        }

        // One request at a time. After a success the buttons stay off a moment longer: the second click of a double click
        // must not exchange the new item again.
        var requestRunning = false;
        function send(action, extra) {
            if (requestRunning) { return; }
            requestRunning = true;
            $.post('{{ route('merchant.import-export.action') }}', $.extend({_token: '{{ csrf_token() }}', action: action}, extra || {}), function (r) {
                if (r.message) { fadeBox(r.message, r.error); }
                if (r.error) {
                    requestRunning = false;
                    return;
                }
                setTimeout(function () { requestRunning = false; }, 800);
                offer = r.offer;
                payment.setBodies(r.bodies, r.honour);
                show();
                if (typeof getAjaxResourcebox === 'function') { getAjaxResourcebox(); }
            }, 'json').fail(function () { requestRunning = false; });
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
