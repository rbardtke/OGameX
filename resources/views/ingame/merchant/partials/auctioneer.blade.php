{{-- The Auctioneer below the merchant header: the full page (auctioneer.blade.php) and the in-place switch (?ajax=1) both render this. --}}
<style>
    #div_traderAuctioneer .image_140px .item_picture { position: absolute; top: 0; left: 0; width: 140px; height: 140px; z-index: 1; background-repeat: no-repeat; background-position: center; background-size: 140px 140px; display: flex; align-items: center; justify-content: center; text-align: center; font-weight: bold; color: #fff; padding: 10px; box-sizing: border-box; }
    #div_traderAuctioneer .image_140px .detail_button .ecke { display: block; }
    #div_traderAuctioneer .auction_history .history_content ul { margin: 0; padding: 0; list-style: none; }
    #div_traderAuctioneer .auction_history li { padding: 3px 5px; }
    #div_traderAuctioneer .auction_history .detail { display: inline-block; }
    #div_traderAuctioneer .auction_history .item_name { width: 220px; display: inline-block; }
    #div_traderAuctioneer .source.disabled, #div_traderImportExport .source.disabled { opacity: .4; cursor: default; }
    #div_traderAuctioneer .selectWrapper .dropdown { width: 235px !important; text-align: left; vertical-align: top; margin-top: 2px; }
</style>

<div id="div_traderAuctioneer" class="div_trader">
    <div class="header"><h2>{{ __('t_merchant.auctioneer') }}</h2></div>
    <div class="content">
        <p class="stimulus">
            <a href="javascript:void(0);" class="tooltipHTML help rules" data-tooltip-title="{{ __('t_merchant.auction.rules') }}"></a>
            {{ __('t_merchant.auction.stimulus') }}<br/>
            {{ __('t_merchant.auction.stimulus_outbid') }}
            <span style="font-weight: bold;"><span style="color: #99CC00">{{ __('t_merchant.auction.stimulus_refund') }}</span></span>
        </p>

        <div class="left_box">
            <div class="left_header"><h2 class="js_auctionTitle">{{ $state['running'] ? __('t_merchant.auction.auction_running') : __('t_merchant.auction.auction_completed') }}</h2></div>
            <div class="left_content">
                <div class="overlay"></div>
                <div class="image_140px">
                    @php $auctionPictures = $state['item']['pictures'] ?? []; @endphp
                    <div class="item_picture js_itemPicture" style="{{ $auctionPictures === [] ? '' : 'background-image: ' . implode(', ', array_map(static fn (string $p): string => "url('" . $p . "')", $auctionPictures)) . ';' }}">@if ($auctionPictures === []){{ $state['item']['title'] ?? '' }}@endif</div>
                    <a href="javascript:void(0);" class="detail_button tooltipHTML js_hideTipOnMobile js_itemBox r_{{ $state['item']['rarity'] ?? 'common' }}_140px" data-tooltip-title="{{ $state['item']['tooltip'] ?? '' }}">
                        <span class="ecke"><span class="amount js_itemAmount">{{ isset($state['item']) ? number_format($state['item']['amount'] ?? 0, 0, ',', ',') : '' }}</span></span>
                    </a>
                </div>
                <p class="auction_info js_auctionInfo">{!! $state['info'] !!}</p>
                <label class="auction_detail odd info_label">{{ __('t_merchant.auction.current_bid') }} </label>
                <div class="detail_value odd currentSum">{{ number_format($state['sum'], 0, ',', ',') }}</div>
                <label class="auction_detail even info_label">{{ __('t_merchant.auction.number_of_bids') }} </label>
                <div class="detail_value even numberOfBids">{{ number_format($state['bids'], 0, ',', ',') }}</div>
                <label class="auction_detail odd info_label">{{ __('t_merchant.auction.highest_bidder') }} </label>
                <span class="detail_value odd currentPlayer">{{ $state['player']['name'] ?? '' }}</span>
            </div>
            <div class="left_footer"></div>
        </div>

        <div class="right_box">
            <div class="noAuctionOverlay" style="{{ $state['running'] ? 'display: none;' : '' }}"></div>
            <div class="right_header"><h2>{{ __('t_merchant.auction.submit_bid') }}</h2></div>
            <div class="right_content">
                @include('ingame.merchant.partials.trader-payment', ['bodies' => $bodies, 'values' => $values, 'honourSelected' => true])
                <table class="table_ressources_sum" cellspacing="0" cellpadding="0">
                    <tr class="even">
                        <td class="auctionInfo tooltip" data-tooltip-title="{{ __('t_merchant.auction.bid_increased_by_tooltip') }}">{{ __('t_merchant.auction.bid_increased_by') }}</td>
                        <td class="auctionInfo sum js_auctioneerSum green_text"></td>
                    </tr>
                    <tr class="odd">
                        <td class="auctionInfo tooltip" data-tooltip-title="{{ __('t_merchant.auction.your_bid_tooltip') }}">{{ __('t_merchant.auction.your_bid') }}</td>
                        <td class="auctionInfo sum js_alreadyBidden">0</td>
                    </tr>
                    <tr class="even">
                        <td class="auctionInfo tooltip" data-tooltip-title="{{ __('t_merchant.auction.minimum_bid_tooltip') }}">{{ __('t_merchant.auction.minimum_bid') }}</td>
                        <td class="auctionInfo sum js_price">0</td>
                    </tr>
                    <tr class="odd">
                        <td class="auctionInfo tooltip" data-tooltip-title="{{ __('t_merchant.auction.shortfall_tooltip') }}">{{ __('t_merchant.auction.shortfall') }}</td>
                        <td class="auctionInfo sum js_deficit">0</td>
                    </tr>
                </table>
                <p class="overbid_text js_outbid" style="display: none;">{{ __('t_merchant.auction.outbid') }}</p>
                <a href="javascript:void(0);" class="pay disabled js_pay">{{ __('t_merchant.auction.submit_bid') }}</a>
            </div>
            <div class="right_footer"></div>
        </div>
        <br class="clearfloat">

        <div class="auction_history">
            <div class="history_header"><h2>{{ __('t_merchant.auction.previous_auctions') }}</h2></div>
            <div class="history_content">
                <ul>
                    @foreach ($history as $i => $row)
                        <li class="{{ $i % 2 === 0 ? 'even' : 'odd' }} {{ $i >= 3 ? 'more_auctions_li' : '' }}">
                            <span class="item_name tooltipHTML tooltipLeft r_{{ $row['item']['rarity'] }}" data-tooltip-title="{{ $row['item']['tooltip'] }}">{{ $row['item']['title'] }}</span>
                            <span class="detail sum">{{ number_format($row['sum'], 0, ',', ',') }}</span>
                            <span class="detail player">{{ $row['player'] ?? __('t_merchant.auction.not_sold') }}</span>
                            <span class="detail date_time">{{ $row['time'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            @if (count($history) > 3)
                <div class="history_footer"><a href="javascript:void(0);" class="more js_more_history">[{{ __('t_merchant.auction.show_more') }}]</a></div>
            @endif
        </div>
    </div>
    <div class="footer"></div>
</div>

<script type="text/javascript">
    (function () {
        var state = @json($state);
        var playerId = {{ $playerId }};
        var payment;
        var countdownEnd = 0;

        function deficit() {
            return state.running ? Math.max(0, state.price - state.playerBid) : 0;
        }

        function refresh() {
            var sum = payment ? payment.value() : 0;
            var short = Math.max(0, deficit() - sum);
            $('.js_auctioneerSum').text(sum > 0 ? '+ ' + traderFormat(sum) : '');
            $('.js_alreadyBidden').text(traderFormat(state.playerBid + sum));
            $('.js_price').text(traderFormat(state.price));
            $('.js_deficit').text(traderFormat(short));
            $('.js_pay').toggleClass('disabled', !(state.running && sum > 0 && short <= 0));
            $('.js_outbid').toggle(state.running && state.playerBid > 0 && state.player !== null && state.player.id !== playerId);
        }

        function applyState(s) {
            state = s;
            $('.js_auctionTitle').text(s.running ? @json(__('t_merchant.auction.auction_running')) : @json(__('t_merchant.auction.auction_completed')));
            $('.currentSum').text(traderFormat(s.sum));
            $('.numberOfBids').text(traderFormat(s.bids));
            $('.currentPlayer').text(s.player ? s.player.name : '');
            $('.noAuctionOverlay').toggle(!s.running);
            if (s.item) {
                $('.js_itemBox').attr('class', 'detail_button tooltipHTML js_hideTipOnMobile js_itemBox r_' + s.item.rarity + '_140px').attr('data-tooltip-title', s.item.tooltip);
                var pictures = s.item.pictures || [];
                $('.js_itemPicture').text(pictures.length ? '' : s.item.title)
                    .css('background-image', pictures.length ? $.map(pictures, function (p) { return "url('" + p + "')"; }).join(', ') : 'none');
                $('.js_itemAmount').text(traderFormat(s.item.amount || 0));
            }
            $('.js_auctionInfo').html(s.info);
            countdownEnd = s.running ? 0 : Date.now() + s.nextAuction * 1000;
            refresh();
        }

        function tick() {
            if (countdownEnd > 0) {
                var left = Math.max(0, Math.round((countdownEnd - Date.now()) / 1000));
                var h = Math.floor(left / 3600), m = Math.floor(left % 3600 / 60), sec = left % 60;
                $('#nextAuction').text((h > 0 ? h + 'h ' : '') + (h > 0 || m > 0 ? m + 'm ' : '') + sec + 's');
            }
        }

        $(function () {
            payment = new TraderPayment($('.js_traderPayment'), @json($bodies), {{ $honour }}, @json($values), deficit, refresh);
            applyState(state);
            var active = true;
            var timers = [setInterval(tick, 1000), setInterval(function () {
                $.getJSON('{{ route('merchant.auctioneer.state') }}', function (r) {
                    if (!active) { return; }
                    var wasId = state.auctionId, wasRunning = state.running;
                    applyState(r.state);
                    if (wasId !== r.state.auctionId || (wasRunning && !r.state.running)) { location.reload(); }
                });
            }, 10000)];
            // Stop the countdown and the polling when the merchant page switches away in place.
            $(document).one('merchantleave', function () {
                active = false;
                $.each(timers, function (i, timer) { clearInterval(timer); });
            });
            $('.js_pay').on('click', function () {
                if ($(this).hasClass('disabled')) { return; }
                $(this).addClass('disabled');
                $.post('{{ route('merchant.auctioneer.bid') }}', $.extend({_token: '{{ csrf_token() }}'}, payment.payload()), function (r) {
                    fadeBox(r.message, r.error);
                    payment.setBodies(r.bodies, r.honour);
                    applyState(r.state);
                    if (typeof getAjaxResourcebox === 'function') { getAjaxResourcebox(); }
                }, 'json');
            });
            $('.js_more_history').on('click', function () {
                var shown = $(this).data('shown');
                $('.more_auctions_li').toggle(!shown);
                $(this).data('shown', !shown).text('[' + (shown ? @json(__('t_merchant.auction.show_more')) : @json(__('t_merchant.auction.show_less'))) + ']');
            });
        });
    })();
</script>
