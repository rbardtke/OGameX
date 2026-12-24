{{-- "Items that can be activated" (overview, buff bar's + button), loaded into the detail screen like live: the
     items held and the shop's items, eight per page, the selected item's details with Activate / Buy & Activate. --}}
@php
    /** @var array<int, array<string, mixed>> $items */
    $pages = array_chunk($items, 8);
    $selectedIndex ??= 0;
    $selectedPage = intdiv($selectedIndex, 8);
@endphp
<div id="activeBuffDetails" style="position: relative; height: 210px;">
    <h2 class="detail_screen_h2">{{ __('t_items.shop.activatable_title') }}</h2>
    <a href="javascript:void(0);" class="close_details js_closeBuffDetails"></a>

    <div class="active_item_slider">
        @foreach ($pages as $pageIndex => $page)
            <div class="js_buffPage" data-page="{{ $pageIndex + 1 }}" @if ($pageIndex !== $selectedPage) style="display: none;" @endif>
                @foreach ($page as $index => $item)
                    <div class="item_img r_{{ $item['rarity'] }}" style="float: left; background-image: {{ implode(', ', $item['tile_images']) }};">
                        <div class="item_img_box">
                            <div class="activation {{ $item['kind'] === 'inventory' ? ($item['refusal'] ? 'disabled' : 'enabled') : ($item['affordable'] && !$item['refusal'] ? 'enabled' : 'disabled') }}"></div>
                            <a href="javascript:void(0);" tabindex="1" class="tooltipHTML js_hideTipOnMobile js_buffItem {{ $pageIndex * 8 + $index === $selectedIndex ? 'active' : '' }}"
                               data-index="{{ $pageIndex * 8 + $index }}" data-ref="{{ $item['ref'] }}" data-tooltip-title="{{ $item['tooltip'] }}">
                                <span class="ecke"><span class="level">{{ \OGame\Facades\AppUtil::formatNumber($item['amount'] ?? 0) }}</span></span>
                            </a>
                        </div>
                        {{-- Running items show their time left under the tile, time-limited ones their expiry (like live). --}}
                        @if (($item['time_left'] ?? null) !== null)
                            <div class="js_duration" style="font-size: 10px; color: #99cc00;">{{ $item['time_left'] }}</div>
                        @elseif (($item['expires_in'] ?? null) !== null)
                            <div class="js_duration" style="font-size: 10px; color: #6f9fc8;">{{ $item['expires_in'] }}</div>
                        @endif
                    </div>
                @endforeach
                @for ($i = count($page); $i < 8; $i++)
                    <div class="item_img" style="float: left;"><div class="empty border5px"></div></div>
                @endfor
            </div>
        @endforeach
        @if (count($pages) > 1)
            {{-- Five page numbers at a time, like live. --}}
            <div class="js_buffPager" style="clear: both; padding-top: 6px; white-space: nowrap;">
                <a href="javascript:void(0);" class="js_buffPagePrev">&laquo;</a>
                @foreach ($pages as $pageIndex => $page)
                    <a href="javascript:void(0);" class="js_buffPageLink {{ $pageIndex === $selectedPage ? 'active' : '' }}" data-page="{{ $pageIndex + 1 }}" style="margin: 0 3px; {{ $pageIndex >= 5 ? 'display: none;' : '' }}">{{ $pageIndex + 1 }}</a>
                @endforeach
                <a href="javascript:void(0);" class="js_buffPageNext">&raquo;</a>
            </div>
        @endif
    </div>

    <div class="active_item_details">
        @foreach ($items as $index => $item)
            <div class="js_buffItemDetails" data-index="{{ $index }}" @if ($index !== $selectedIndex) style="display: none;" @endif>
                {{-- Shorter for a running item held in the inventory: it has two buttons. --}}
                <div class="item_detail_content" style="height: {{ ($item['time_left'] ?? null) !== null && ($item['amount'] ?? 0) > 0 ? 76 : 100 }}px; overflow: hidden;">
                    <h2>{{ $item['title'] }}</h2>
                    <p>{{ $item['description'] }}</p>
                    @if (($item['package_text'] ?? null) !== null)
                        <p>{{ $item['package_text'] }}</p>
                    @endif
                    <p><strong>{{ __('t_items.duration', ['duration' => $item['duration_label']]) }}<br>
                        {{ __('t_items.in_inventory', ['amount' => \OGame\Facades\AppUtil::formatNumber($item['amount'] ?? 0)]) }}
                    </strong></p>
                </div>
                @if (($item['time_left'] ?? null) !== null)
                    {{-- A running item: Buy (into the inventory) and, only when one is held, Extend. --}}
                    @if ($item['price'] !== null)
                        <a href="javascript:void(0);" class="{{ $item['affordable'] ? 'build-it' : 'build-it_disabled tooltip' }} buyAndActivate js_buffBuyOnly" data-ref="{{ $item['ref'] }}" @unless ($item['affordable']) data-tooltip-title="{{ __('t_items.shop.not_enough_dark_matter') }}" @endunless>
                            <span>{!! __('t_items.shop.buy_for_price', ['price' => \OGame\Facades\AppUtil::formatNumber($item['price'])]) !!}</span>
                        </a>
                    @endif
                    @if (($item['amount'] ?? 0) > 0)
                        <a href="javascript:void(0);" class="{{ $item['refusal'] ? 'build-it_disabled tooltip' : 'build-it' }} activateItem js_buffActivate" data-ref="{{ $item['ref'] }}" @if ($item['refusal']) data-tooltip-title="{{ $item['refusal'] }}" @endif style="margin-top: 2px;">
                            <span>{{ __('t_items.shop.extend') }}</span>
                        </a>
                    @endif
                @elseif ($item['kind'] === 'inventory')
                    <a href="javascript:void(0);" class="{{ $item['refusal'] ? 'build-it_disabled tooltip' : 'build-it' }} activateItem js_buffActivate" data-ref="{{ $item['ref'] }}" @if ($item['refusal']) data-tooltip-title="{{ $item['refusal'] }}" @endif>
                        <span>{{ __('t_items.activation.activate') }}</span>
                    </a>
                @elseif ($item['price'] !== null)
                    <a href="javascript:void(0);" class="{{ $item['affordable'] && !$item['refusal'] ? 'build-it' : 'build-it_disabled tooltip' }} buyAndActivate js_buffBuy" data-ref="{{ $item['ref'] }}" @if (!$item['affordable'] || $item['refusal']) data-tooltip-title="{{ $item['refusal'] ?? __('t_items.shop.not_enough_dark_matter') }}" @endif>
                        <span>{!! __('t_items.shop.buy_activate_for', ['price' => \OGame\Facades\AppUtil::formatNumber($item['price'])]) !!}</span>
                    </a>
                @endif
            </div>
        @endforeach
    </div>

    <a class="shop_link" href="{{ route('shop.index') }}#inventory" style="position: absolute; right: 32px; bottom: 2px; margin: 0;">{{ __('t_items.shop.go_to_shop') }}</a>
</div>
<script type="text/javascript">
    (function ($) {
        var $panel = $('#activeBuffDetails');
        var pages = {{ count($pages) }};
        var page = {{ $selectedPage + 1 }};

        function showPage(p) {
            page = Math.max(1, Math.min(pages, p));
            $panel.find('.js_buffPage').hide().filter('[data-page="' + page + '"]').show();
            $panel.find('.js_buffPageLink').removeClass('active').filter('[data-page="' + page + '"]').addClass('active');
            var first = Math.max(1, Math.min(page - 2, pages - 4));
            $panel.find('.js_buffPageLink').each(function () {
                var p = $(this).data('page');
                $(this).toggle(p >= first && p < first + 5);
            });
        }

        $panel.find('.js_buffPageLink').on('click', function () { showPage($(this).data('page')); });
        $panel.find('.js_buffPagePrev').on('click', function () { showPage(page - 1); });
        $panel.find('.js_buffPageNext').on('click', function () { showPage(page + 1); });

        function selectItem($tile) {
            $panel.find('.js_buffItem').removeClass('active');
            $tile.addClass('active');
            $panel.find('.js_buffItemDetails').hide().filter('[data-index="' + $tile.data('index') + '"]').show();
        }

        $panel.find('.js_buffItem').on('click', function () { selectItem($(this)); });
        showPage(page);

        // While the panel is open, a running item in the buff bar selects that item here (instead of going through
        // the buff bar's page hash, which would close the panel).
        $('#buffBar .active_items a[ref]').off('click.buffPanel').on('click.buffPanel', function (e) {
            if (!gfSlider.isOpen || !$('#activeBuffDetails').length) {
                return;
            }
            e.stopPropagation();
            var $tile = $('#activeBuffDetails .js_buffItem[data-ref="' + $(this).attr('ref') + '"]').first();
            if ($tile.length) {
                showPage(Math.floor($tile.data('index') / 8) + 1);
                selectItem($tile);
            }
        });

        // Closing slides the detail screen out and clears the buff bar's selection (the buff bar's hash change also
        // clicks this button: only slide out while open).
        $panel.find('.js_closeBuffDetails').on('click', function () {
            if (gfSlider.isOpen) {
                gfSlider.slideIn(getElementByIdWithCache('detail'), gfSlider.lastTid);
            }
            if (($.deparam.fragment().item || '') !== '') {
                $.bbq.pushState({'item': ''});
            }
        });

        // One request at a time: a double click must not buy or use a second item. After a success the buttons stay off
        // until the page has reloaded.
        var requestRunning = false;
        function send(url, data) {
            if (requestRunning) { return; }
            requestRunning = true;
            $.post(url, $.extend({_token: '{{ csrf_token() }}'}, data), function (r) {
                fadeBox(r.message, r.error);
                if (r.error) {
                    requestRunning = false;
                    return;
                }
                setTimeout(function () { location.href = '{{ route('overview.index') }}'; }, 800);
            }).fail(function () { requestRunning = false; });
        }

        $panel.find('.js_buffActivate.build-it').on('click', function () {
            send('{{ route('shop.activate') }}', {ref: $(this).data('ref')});
        });
        $panel.find('.js_buffBuy.build-it').on('click', function () {
            send('{{ route('shop.buy') }}', {ref: $(this).data('ref'), activate: 1});
        });
        $panel.find('.js_buffBuyOnly.build-it').on('click', function () {
            send('{{ route('shop.buy') }}', {ref: $(this).data('ref'), activate: 0});
        });
    })(jQuery);
</script>
