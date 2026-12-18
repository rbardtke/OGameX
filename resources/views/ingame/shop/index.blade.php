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
                            <div class="js_itemDetailTemplate" data-kind="shop" data-ref="{{ $item['ref'] }}">
                                <div id="itemDetails">
                                    <a href="javascript:void(0);" class="close_details js_closeItemDetails">✖</a>
                                    <div class="itemPic" style="background-image: {{ implode(', ', $item['tile_images']) }};"></div>
                                    <h2>{{ $item['title'] }}</h2>
                                    <div class="itemText">{!! explode('|', $item['tooltip'], 2)[1] ?? '' !!}</div>
                                    <div class="itemActions">
                                        <a href="javascript:void(0);" class="inv_activate js_buyItem {{ $item['affordable'] ? '' : 'disabled tooltip' }}" data-ref="{{ $item['ref'] }}" data-activate="0" @unless ($item['affordable']) data-tooltip-title="{{ __('t_items.shop.not_enough_dark_matter') }}" @endunless>{{ __('t_items.shop.buy') }}</a>
                                        <a href="javascript:void(0);" class="inv_activate js_buyItem {{ $item['affordable'] && $item['refusal'] === null ? '' : 'disabled tooltip' }}" data-ref="{{ $item['ref'] }}" data-activate="1" @if (!$item['affordable'] || $item['refusal'] !== null) data-tooltip-title="{{ $item['refusal'] ?? __('t_items.shop.not_enough_dark_matter') }}" @endif style="margin-left: 3px;">{{ __('t_items.shop.buy_activate') }}</a>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <style>
                        #itemBox .itemGroupSlider { position: relative; }
                        #itemBox ul.itemSlider .item_img { float: left; margin: 0 6px 6px 0; }
                        #js_inventorySliderBox .inventoryEmpty { padding: 10px; }
                        #itemDetails { padding: 10px 14px; color: #fff; }
                        #itemDetails .itemPic { float: left; width: 100px; height: 100px; margin: 0 12px 6px 0; background-size: 100px 100px; background-repeat: no-repeat; }
                        #itemDetails h2 { font: bold 16px/20px Verdana, Arial, Helvetica, sans-serif; margin: 0 0 6px; }
                        #itemDetails .itemText { font-size: 11px; line-height: 14px; color: #d8d8d8; }
                        #itemDetails .itemActions { clear: both; padding-top: 8px; }
                        #itemDetails .inv_activate { padding: 4px 14px; border: 1px solid #3f6b2a; background: #2f5a1a; color: #fff; border-radius: 3px; font-size: 12px; }
                        #itemDetails .inv_activate.disabled { background: #2a2f35; border-color: #3a4048; color: #7c8288; cursor: default; }
                        #itemDetails .close_details { position: absolute; right: 8px; top: 6px; color: #fff; text-decoration: none; }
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
                                                            <a href="javascript:void(0);" tabindex="1" class="detail_button tooltipHTML js_hideTipOnMobile js_itemTile" data-kind="inventory" ref="{{ $item['ref'] }}" data-tooltip-title="{{ $item['tooltip'] }}">
                                                                <span class="ecke"><span class="level amount">{{ \OGame\Facades\AppUtil::formatNumberShort($item['amount']) }}</span></span>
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
                            <div class="js_itemDetailTemplate" data-kind="inventory" data-ref="{{ $item['ref'] }}">
                                <div id="itemDetails">
                                    <a href="javascript:void(0);" class="close_details js_closeItemDetails">✖</a>
                                    <div class="itemPic" style="background-image: {{ implode(', ', $item['tile_images']) }};"></div>
                                    <h2>{{ $item['title'] }}</h2>
                                    <div class="itemText">{!! explode('|', $item['tooltip'], 2)[1] ?? '' !!}</div>
                                    <div class="itemActions">
                                        <a href="javascript:void(0);" class="inv_activate js_activateItem {{ $item['refusal'] ? 'disabled tooltip' : '' }}" data-ref="{{ $item['ref'] }}" @if ($item['refusal']) data-tooltip-title="{{ $item['refusal'] }}" @endif>{{ __('t_items.activation.activate') }}</a>
                                    </div>
                                </div>
                            </div>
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
                            $('#buttonz .to_inventory').on('click', function () {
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
                                var html = $('.js_itemDetailTemplate[data-kind="' + $(this).data('kind') + '"][data-ref="' + $(this).attr('ref') + '"]').html();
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
                            $(document).on('click', '.js_buyItem', function () {
                                if ($(this).hasClass('disabled')) { return; }
                                var activate = $(this).data('activate');
                                $.post('{{ route('shop.buy') }}', {_token: '{{ csrf_token() }}', ref: $(this).data('ref'), activate: activate}, function (r) {
                                    fadeBox(r.message, r.error);
                                    if (!r.error) { setTimeout(function () { location.hash = activate == 1 ? 'inventory' : ''; location.reload(); }, 800); }
                                }, 'json');
                            });
                            $(document).on('click', '.js_activateItem', function () {
                                if ($(this).hasClass('disabled')) { return; }
                                $.post('{{ route('shop.activate') }}', {_token: '{{ csrf_token() }}', ref: $(this).data('ref')}, function (r) {
                                    fadeBox(r.message, r.error);
                                    if (!r.error) { setTimeout(function () { location.hash = 'inventory'; location.reload(); }, 800); }
                                }, 'json');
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
