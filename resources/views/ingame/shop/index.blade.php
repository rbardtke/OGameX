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
                                <li class="border5px inShop {{ $loop->first ? 'active' : '' }}">
                                    <a href="javascript:void(0);" class="js_shopGroup {{ $loop->first ? 'active' : '' }}" data-group="{{ $key }}">
                                        <span>{{ $group['label'] }} (<span class="amount">{{ count($group['items']) }}</span>)</span>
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


                    <div id="js_shopSliderBox" class="shop_slider shop_list">
                        @foreach ($shopGroups as $key => $group)
                            <div class="js_shopGroupList" data-group="{{ $key }}" style="{{ $loop->first ? '' : 'display: none;' }}">
                                @foreach ($group['items'] as $item)
                                    <div class="inv_row">
                                        <div class="inv_img r_{{ $item['rarity'] }}" @if ($item['image_url']) style="background-image: url({{ $item['image_url'] }});" @endif></div>
                                        <div class="inv_text">
                                            <span class="inv_title tooltipHTML js_hideTipOnMobile" data-tooltip-title="{{ $item['tooltip'] }}">{{ $item['title'] }}</span>
                                            <br>{{ $item['duration_label'] }} · {{ number_format($item['price'], 0, ',', ',') }} {{ __('t_ingame.shop.dm_abbreviation') }}
                                        </div>
                                        <a href="javascript:void(0);" class="inv_activate js_buyItem {{ $item['affordable'] ? '' : 'disabled tooltip' }}" data-ref="{{ $item['ref'] }}" data-activate="0" @unless ($item['affordable']) data-tooltip-title="{{ __('t_items.shop.not_enough_dark_matter') }}" @endunless>{{ __('t_items.shop.buy') }}</a>
                                        <a href="javascript:void(0);" class="inv_activate js_buyItem {{ $item['affordable'] && $item['refusal'] === null ? '' : 'disabled tooltip' }}" data-ref="{{ $item['ref'] }}" data-activate="1" @if (!$item['affordable'] || $item['refusal'] !== null) data-tooltip-title="{{ $item['refusal'] ?? __('t_items.shop.not_enough_dark_matter') }}" @endif style="margin-left: 3px;">{{ __('t_items.shop.buy_activate') }}</a>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>

                    <style>
                        #js_inventorySliderBox, #js_shopSliderBox.shop_list { padding: 6px; max-height: 340px; overflow-y: auto; }
                        #js_inventorySliderBox .inv_row, #js_shopSliderBox .inv_row { display: flex; align-items: center; padding: 4px; border-bottom: 1px solid #1e2328; }
                        #js_inventorySliderBox .inv_img, #js_shopSliderBox .inv_img { width: 40px; height: 40px; flex: 0 0 40px; background-size: cover; border: 2px solid #8b7355; margin-right: 8px; }
                        #js_inventorySliderBox .inv_img.r_uncommon, #js_shopSliderBox .inv_img.r_uncommon { border-color: #c0c0c0; }
                        #js_inventorySliderBox .inv_img.r_rare, #js_shopSliderBox .inv_img.r_rare { border-color: #d4af37; }
                        #js_inventorySliderBox .inv_img.r_epic, #js_shopSliderBox .inv_img.r_epic { border-color: #a335ee; }
                        #js_inventorySliderBox .inv_text, #js_shopSliderBox .inv_text { flex: 1 1 auto; font-size: 11px; line-height: 14px; }
                        #js_inventorySliderBox .inv_title, #js_shopSliderBox .inv_title { font-weight: bold; color: #fff; }
                        #js_inventorySliderBox .inv_activate, #js_shopSliderBox .inv_activate { flex: 0 0 auto; padding: 3px 8px; border: 1px solid #3f6b2a; background: #2f5a1a; color: #fff; border-radius: 3px; font-size: 11px; }
                        #js_inventorySliderBox .inv_activate.disabled, #js_shopSliderBox .inv_activate.disabled { background: #2a2f35; border-color: #3a4048; color: #7c8288; cursor: default; }
                        #js_inventorySliderBox .inv_active, #js_shopSliderBox .inv_active { margin-top: 8px; font-size: 11px; }
                    </style>
                    <div id="js_inventorySliderBox" class="inventory_slider" style="display:none;">
                        @if (count($inventory) === 0)
                            <p style="padding: 10px;">{{ __('t_items.activation.inventory_empty') }}</p>
                        @endif
                        @foreach ($inventory as $item)
                            <div class="inv_row">
                                <div class="inv_img r_{{ $item['rarity'] }}" @if ($item['image_url']) style="background-image: url({{ $item['image_url'] }});" @endif></div>
                                <div class="inv_text">
                                    <span class="inv_title tooltipHTML js_hideTipOnMobile" data-tooltip-title="{{ $item['tooltip'] }}">{{ $item['title'] }}</span> ×{{ $item['amount'] }}
                                </div>
                                <a href="javascript:void(0);" class="inv_activate js_activateItem {{ $item['refusal'] ? 'disabled tooltip' : '' }}" data-ref="{{ $item['ref'] }}" @if ($item['refusal']) data-tooltip-title="{{ $item['refusal'] }}" @endif>{{ __('t_items.activation.activate') }}</a>
                            </div>
                        @endforeach
                        @if (count($activeItems) > 0)
                            <div class="inv_active">
                                <p class="textBeefy">{{ __('t_items.activation.active_items') }}</p>
                                @foreach ($activeItems as $active)
                                    <div>{{ $active['title'] }}@if ($active['where']) ({{ __('t_items.activation.on_body', ['name' => $active['where']]) }})@endif: {{ __('t_items.activation.time_left', ['time' => $active['time_left']]) }}</div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <script type="text/javascript">
                        $(function () {
                            $('#buttonz .to_inventory').on('click', function () {
                                $(this).addClass('active'); $('#buttonz .to_shop').removeClass('active');
                                $('#js_shopSliderBox, .categoryFilter').hide(); $('#js_inventorySliderBox').show();
                            });
                            $('#buttonz .to_shop').on('click', function () {
                                $(this).addClass('active'); $('#buttonz .to_inventory').removeClass('active');
                                $('#js_inventorySliderBox').hide(); $('#js_shopSliderBox, .categoryFilter').show();
                            });
                            if (location.hash === '#inventory' || location.hash === '#page=inventory') { $('#buttonz .to_inventory').trigger('click'); }
                            $('.js_shopGroup').on('click', function () {
                                $('.js_shopGroup').removeClass('active').parent().removeClass('active');
                                $(this).addClass('active').parent().addClass('active');
                                $('.js_shopGroupList').hide().filter('[data-group="' + $(this).data('group') + '"]').show();
                            });
                            $('.js_buyItem').on('click', function () {
                                if ($(this).hasClass('disabled')) { return; }
                                var activate = $(this).data('activate');
                                $.post('{{ route('shop.buy') }}', {_token: '{{ csrf_token() }}', ref: $(this).data('ref'), activate: activate}, function (r) {
                                    fadeBox(r.message, r.error);
                                    if (!r.error) { setTimeout(function () { location.hash = activate == 1 ? 'inventory' : ''; location.reload(); }, 800); }
                                }, 'json');
                            });
                            $('.js_activateItem').on('click', function () {
                                if ($(this).hasClass('disabled')) { return; }
                                $.post('{{ route('shop.activate') }}', {_token: '{{ csrf_token() }}', ref: $(this).data('ref')}, function (r) {
                                    fadeBox(r.message, r.error);
                                    if (!r.error) { setTimeout(function () { location.hash = 'inventory'; location.reload(); }, 800); }
                                }, 'json');
                            });
                        });
                    </script>
                </div>        <div class="footer"></div>
            </div>
        </div>
    </div>

@endsection
