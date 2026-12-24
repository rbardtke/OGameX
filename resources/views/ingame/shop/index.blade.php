@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif

<div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>


    <div id="inhalt">
        <div id="planet">
            <div id="header_text">
                <h2>
                    {{ __('t_ingame.shop.page_title') }}            </h2>
            </div>

            <div id="detail" class="detail_screen small">
                <div id="techDetailLoading"></div>
            </div>

        </div>
        <div class="c-left"></div>
        <div class="c-right"></div>

        <div id="buttonz">
            <div class="header">
                <h2>{{ __('t_ingame.shop.page_title') }}</h2>
            </div>
            <div class="content">
                <button class="to_shop active tooltip js_hideTipOnMobile" title="{{ __('t_ingame.shop.tooltip_shop') }}">
                    <span class="to_shop_icon">{{ __('t_ingame.shop.btn_shop') }}</span>
                </button>
                <button class="to_inventory tooltip js_hideTipOnMobile" title="{{ __('t_ingame.shop.tooltip_inventory') }}">
        <span class="to_inventory_icon">
            {{ __('t_ingame.shop.btn_inventory') }}            </span>
                </button>

                <div id="itemBox" class="border5px">
                    <div class="aside">
                        <ul class="listfilter border5px categoryFilter">
                            @foreach ($shopGroups as $key => $group)
                                <li class="border5px inShop {{ $key === 'all' ? 'active' : '' }}">
                                    <a href="javascript:void(0);" class="js_shopGroup {{ $key === 'all' ? 'active' : '' }}" data-group="{{ $key }}">
                                        <span>{{ $group['label'] }} (<span class="amount">{{ count($group['items']) }}</span>)</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <ul class="listfilter border5px inventoryFilter" style="display: none;">
                            @foreach ($inventoryGroups as $key => $group)
                                <li class="border5px {{ $key === 'all' ? 'active' : '' }}">
                                    <a href="javascript:void(0);" class="js_inventoryGroup {{ $key === 'all' ? 'active' : '' }}" data-group="{{ $key }}">
                                        <span>{{ $group['label'] }} ({{ $group['amount'] }})</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <div class="btn_wrap">
                            <a href="#" tabindex="1" class="btn btn_confirm buyResourcesLink">
                                {{ __('t_ingame.shop.btn_get_more_resources') }}                    </a>
                        </div>
                        <div class="btn_wrap">
                            <a role="button" tabindex="2" class="btn btn_confirm detail_button slideIn" ref="ffffffffffffffffffffffffffffffffffffffff">
                                {{ __('t_ingame.shop.btn_purchase_dark_matter') }}                    </a>
                        </div>
                    </div>


                    <div id="js_shopSliderBox" class="shop_slider">
                        @foreach ($shopGroups as $key => $group)
                            <div class="itemGroupSlider js_shopGroupList" data-group="{{ $key }}" style="width: 405px; height: 360px; {{ $key === 'all' ? '' : 'display: none;' }}">
                                @if (count($group['items']) > 0)
                                    <ul id="js_shopSlider_{{ $key }}" class="itemSlider">
                                        @foreach (array_chunk($group['items'], 9) as $page)
                                            <li>
                                                @foreach ($page as $item)
                                                    <div class="item_img r_{{ $item['rarity'] }}" style="background-image: {{ implode(', ', $item['tile_images']) }};">
                                                        <div class="item_img_box">
                                                            <div class="activation {{ $item['affordable'] ? 'enabled' : 'disabled' }}"></div>
                                                            <a href="javascript:void(0);" tabindex="1" class="detail_button tooltipHTML js_hideTipOnMobile js_itemTile" data-kind="shop" ref="{{ $item['ref'] }}" data-tooltip-title="{{ $item['tooltip'] }}">
                                                                <span class="ecke"><span class="level price">{{ \OGame\Facades\AppUtil::formatNumberShort($item['price']) }} {{ __('t_ingame.shop.dm_abbreviation') }}</span></span>
                                                            </a>
                                                        </div>
                                                    </div>
                                                @endforeach
                                                @for ($i = count($page); $i < 9; $i++)
                                                    <div class="item_img"><div class="empty border5px"></div></div>
                                                @endfor
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    {{-- Details of each item the shop sells, shown in the header when its tile is clicked. --}}
                    <div style="display: none;">
                        @foreach ($shopGroups['all']['items'] as $item)
                            @include('ingame.shop.partials.item-details', ['item' => $item, 'kind' => 'shop'])
                        @endforeach
                    </div>

                    <style>
                        #itemBox .itemGroupSlider { position: relative; }
                        #shop .aside .listfilter { max-height: 262px; min-height: 0; padding-bottom: 0; overflow-y: auto; }
                        #itemBox ul.itemSlider .item_img { float: left; margin: 0 6px 6px 0; }
                        #js_inventorySliderBox .inventoryEmpty { padding: 10px; }
                        #detail #itemDetails #pic { background-size: 200px 200px; background-repeat: no-repeat; margin: 2px 0 0 2px; }
                        #detail #itemDetails #content { position: relative; width: 446px; padding-top: 4px; }
                        #detail #itemDetails #content h2 { margin-left: 22px; }
                        #detail #itemDetails #content .level { margin-right: 32px; }
                        #detail #itemDetails .close_details { position: absolute; right: 6px; top: 4px; }
                        #detail #itemDetails #wrapper { margin-top: 26px; padding-right: 170px; }
                        #detail #itemDetails #features { position: absolute; right: 8px; top: 30px; width: 150px; margin: 0; }
                        #detail #itemDetails #features .build-it_wrap { position: static; float: none; display: block; height: auto; margin: 0 0 8px; }
                        #detail #itemDetails #features a.build-it, #detail #itemDetails #features a.build-it_disabled { float: none; margin: 0 auto; }
                        #detail #itemDetails #features a.activateItem { margin-top: 0; }
                        #detail #itemDetails #features a.build-it span, #detail #itemDetails #features a.build-it_disabled span { font-size: 12px; line-height: 15px; }
                        #detail #itemDetails .itemDuration { color: #6f9fc8; font-weight: bold; margin: 0; }
                        #detail #itemDetails p.itemText { margin: 0 0 6px; color: #848484; }
                        #detail #itemDetails .itemWarning { margin: 0 0 6px; color: #848484; display: flex; gap: 6px; }
                        #detail #itemDetails .itemWarningIcon { flex: 0 0 16px; height: 16px; line-height: 16px; text-align: center; background: #d29d00; color: #000; font-weight: bold; clip-path: polygon(50% 0, 100% 100%, 0 100%); }
                        #detail #itemDetails .itemHelp { clear: both; position: absolute; left: 4px; top: 206px; width: 640px; color: #6f9fc8; font-size: 9px; font-weight: bold; line-height: 12px; }
                        #detail #itemDetails .itemHelpIcon { display: inline-block; width: 16px; height: 16px; margin-right: 6px; background: #1f3050; border: 1px solid #000; color: #fff; text-align: center; font-size: 11px; line-height: 16px; vertical-align: middle; }
                    </style>
                    <div id="js_inventorySliderBox" class="inventory_slider" style="display:none;">
                        @if (count($inventory) === 0)
                            <p class="inventoryEmpty">{{ __('t_items.activation.inventory_empty') }}</p>
                        @endif
                        @foreach ($inventoryGroups as $key => $group)
                            @php($groupItems = array_values(array_filter($inventory, fn ($row) => $key === 'all' || $row['inventory_group'] === $key)))
                            <div class="itemGroupSlider inventoryGroupSlider" data-group="{{ $key }}" style="width: 405px; height: 360px; {{ $key === 'all' ? '' : 'display: none;' }}">
                                @if (count($groupItems) > 0)
                                    <ul id="js_inventorySlider_{{ $key }}" class="itemSlider">
                                        @foreach (array_chunk($groupItems, 9) as $page)
                                            <li>
                                                @foreach ($page as $item)
                                                    <div class="item_img r_{{ $item['rarity'] }}" style="background-image: {{ implode(', ', $item['tile_images']) }};">
                                                        <div class="item_img_box">
                                                            <div class="activation {{ $item['refusal'] ? 'disabled' : 'enabled' }}"></div>
                                                            <a href="javascript:void(0);" tabindex="1" class="detail_button tooltipHTML js_hideTipOnMobile js_itemTile" data-kind="inventory" data-key="{{ $item['ref'] . ($item['expires_in'] !== null ? '-tl' : '') }}" ref="{{ $item['ref'] }}" data-tooltip-title="{{ $item['tooltip'] }}">
                                                                <span class="ecke"><span class="level amount">@if ($item['expires_in'] !== null)⏳ @endif{{ \OGame\Facades\AppUtil::formatNumberShort($item['amount']) }}</span></span>
                                                            </a>
                                                        </div>
                                                    </div>
                                                @endforeach
                                                @for ($i = count($page); $i < 9; $i++)
                                                    <div class="item_img"><div class="empty border5px"></div></div>
                                                @endfor
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    {{-- Details of each held item, shown in the header when its tile is clicked. --}}
                    <div style="display: none;">
                        @foreach ($inventory as $item)
                            @include('ingame.shop.partials.item-details', ['item' => $item, 'kind' => 'inventory'])
                        @endforeach
                    </div>
                    @if (count($activeItems) > 0)
                        @push('shopActiveItems')
                            <div class="inv_active" style="padding: 6px 10px; font-size: 11px;">
                                <p class="textBeefy">{{ __('t_items.activation.active_items') }}</p>
                                @foreach ($activeItems as $active)
                                    <div>{{ $active['title'] }}@if ($active['where']) ({{ __('t_items.activation.on_body', ['name' => $active['where']]) }})@endif: {{ __('t_items.activation.time_left', ['time' => $active['time_left']]) }}</div>
                                @endforeach
                            </div>
                        @endpush
                    @endif
                    <script type="text/javascript">
                        $(function () {
                            var inventoryOpenedSent = false;
                            $('#buttonz .to_inventory').on('click', function () {
                                if (!inventoryOpenedSent) {
                                    inventoryOpenedSent = true;
                                    $.post('{{ route('shop.inventoryopened') }}', {_token: '{{ csrf_token() }}'});
                                }
                                $(this).addClass('active'); $('#buttonz .to_shop').removeClass('active');
                                $('#js_shopSliderBox, .categoryFilter').hide(); $('#js_inventorySliderBox, .inventoryFilter').show();
                                initItemSlider('js_inventorySlider_' + $('.js_inventoryGroup.active').data('group'));
                            });
                            $('#buttonz .to_shop').on('click', function () {
                                $(this).addClass('active'); $('#buttonz .to_inventory').removeClass('active');
                                $('#js_inventorySliderBox, .inventoryFilter').hide(); $('#js_shopSliderBox, .categoryFilter').show();
                                initItemSlider('js_shopSlider_' + $('.js_shopGroup.active').data('group'));
                            });
                            function initItemSlider(id) {
                                var $ul = $('#' + id);
                                if ($ul.length && !$ul.data('AnythingSlider')) {
                                    $ul.anythingSlider({startStopped: true, buildStartStop: false, expand: true, theme: 'default', infiniteSlides: false, autoPlay: false, resizeContents: true, stopAtEnd: true, hashTags: false, buildNavigation: $ul.children('li').length > 1});
                                }
                            }
                            $('.js_inventoryGroup').on('click', function () {
                                $('.js_inventoryGroup').removeClass('active').parent().removeClass('active');
                                $(this).addClass('active').parent().addClass('active');
                                $('.inventoryGroupSlider').hide().filter('[data-group="' + $(this).data('group') + '"]').show();
                                initItemSlider('js_inventorySlider_' + $(this).data('group'));
                            });
                            $(document).on('click', '.js_itemTile', function () {
                                var html = $('.js_itemDetailTemplate[data-kind="' + $(this).data('kind') + '"][data-ref="' + ($(this).data('key') || $(this).attr('ref')) + '"]').html();
                                $('#header_text').hide();
                                $('#detail').html(html).show();
                                $('.js_itemTile').removeClass('active');
                                $(this).addClass('active');
                            });
                            $(document).on('click', '.js_closeItemDetails', function () {
                                $('#detail').hide().empty();
                                $('#header_text').show();
                                $('.js_itemTile').removeClass('active');
                            });
                            if (location.hash === '#inventory' || location.hash === '#page=inventory') { $('#buttonz .to_inventory').trigger('click'); } else { initItemSlider('js_shopSlider_all'); }
                            $('.js_shopGroup').on('click', function () {
                                $('.js_shopGroup').removeClass('active').parent().removeClass('active');
                                $(this).addClass('active').parent().addClass('active');
                                $('.js_shopGroupList').hide().filter('[data-group="' + $(this).data('group') + '"]').show();
                                initItemSlider('js_shopSlider_' + $(this).data('group'));
                            });
                            // One request at a time: a double click must not buy or use a second item. After a success the
                            // buttons stay off until the page has reloaded.
                            var requestRunning = false;
                            function sendItemRequest(url, data, hash) {
                                if (requestRunning) { return; }
                                requestRunning = true;
                                $.post(url, $.extend({_token: '{{ csrf_token() }}'}, data), function (r) {
                                    fadeBox(r.message, r.error);
                                    if (r.error) { requestRunning = false; return; }
                                    setTimeout(function () { location.hash = hash; location.reload(); }, 800);
                                }, 'json').fail(function () { requestRunning = false; });
                            }
                            $(document).on('click', '.js_buyItem', function () {
                                if ($(this).hasClass('disabled') || $(this).hasClass('build-it_disabled')) { return; }
                                var activate = $(this).data('activate');
                                sendItemRequest('{{ route('shop.buy') }}', {ref: $(this).data('ref'), activate: activate}, activate == 1 ? 'inventory' : '');
                            });
                            $(document).on('click', '.js_activateItem', function () {
                                if ($(this).hasClass('disabled') || $(this).hasClass('build-it_disabled')) { return; }
                                sendItemRequest('{{ route('shop.activate') }}', {ref: $(this).data('ref')}, 'inventory');
                            });
                        });
                    </script>
                </div>
                @stack('shopActiveItems')
        <div class="footer"></div>
            </div>
        </div>
    </div>

@endsection
