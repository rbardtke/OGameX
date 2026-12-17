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
                            <li class="border5px inShop active">
                                <a href="javascript:void(0);" rel="c18170d3125b9941ef3a86bd28dded7bf2066a6a" class="active">
                            <span>
                                {{ __('t_ingame.shop.category_special_offers') }} (<span class="amount">9</span>)
                            </span>
                                </a>
                            </li>
                            <li class="border5px inShop inInventory">
                                <a href="javascript:void(0);" rel="d8d49c315fa620d9c7f1f19963970dea59a0e3be">
                            <span>
                                {{ __('t_ingame.shop.category_all') }} (<span class="amount">30</span>)
                            </span>
                                </a>
                            </li>
                            <li class="border5px inShop inInventory">
                                <a href="javascript:void(0);" rel="e71139e15ee5b6f472e2c68a97aa4bae9c80e9da">
                            <span>
                                {{ __('t_ingame.shop.category_resources') }} (<span class="amount">12</span>)
                            </span>
                                </a>
                            </li>
                            <li class="border5px inShop inInventory">
                                <a href="javascript:void(0);" rel="cccaafe693a53e8d1e791f06327974539da5978f">
                            <span>
                                {{ __('t_ingame.shop.category_buddy_items') }} (<span class="amount">3</span>)
                            </span>
                                </a>
                            </li>
                            <li class="border5px inShop inInventory">
                                <a href="javascript:void(0);" rel="dc9ec90e5a2163cc063b8bb3e9fe392782f565c8">
                            <span>
                                {{ __('t_ingame.shop.category_construction') }} (<span class="amount">18</span>)
                            </span>
                                </a>
                            </li>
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


                    <div id="js_shopSliderBox" class="shop_slider"><div class="anythingSlider anythingSlider-default activeSlider" style="width: 335px; height: 332px;"><div class="anythingWindow" style="width: 335px; height: 332px;"><ul id="js_shopSlider" class="anythingBase horizontal" style="width: 335px; left: 0px;">
<li class="slide_0 panel activePage" style="width: 335px; height: 332px;">
    @foreach($shopItems as $item)
        @php
            // Costruiamo il titolo: es. "KRAKEN" + " " + "Gold"
            $itemName = __('t_resources.' . $item['name_key'] . '.title') . ' ' . __('t_ingame.shop.tier_' . $item['tier_key']);

            // Corretto il parametro da 'time' a 'duration' per matchare la traduzione
            $itemDesc = __('t_resources.' . $item['name_key'] . '.description', ['duration' => '<b>' . $item['duration'] . '</b>']);

            // Assembliamo il tooltip completo compatibile col JS di OGame
            $tooltip = $itemName . '|' . $itemDesc . '<br /><br />' .
                       __('t_ingame.shop.item_duration') . ': ' . __('t_ingame.shop.now') . '<br /><br />' .
                       __('t_ingame.shop.item_price') . ': ' . number_format($item['price'], 0, '', '.') . ' ' . __('t_ingame.shop.dark_matter') . '<br />' .
                       __('t_ingame.shop.item_in_inventory') . ': 0';
        @endphp
        <div class="item_img r_{{ $item['rarity'] }}" style="background-image: url(/img/icons/{{ $item['image_hash'] }}-100x.png);">
            <div class="item_img_box">
                <div class="activation disabled"></div>
                <a href="javascript:void(0);" tabindex="1" title="{{ $tooltip }}" class="detail_button tooltipHTML js_hideTipOnMobile slideIn" ref="{{ $item['ref'] }}">
                    <div class="sale_badge disabled"></div>
                    <span class="ecke"><span class="level price">{{ $item['price_label'] }} DM</span></span>
                </a>
            </div>
        </div>
    @endforeach
</li>
</ul></div><div class="anythingControls" style="display: none;"><ul class="thumbNav" style="display: none;"></ul></div><span class="arrow back disabled" style="display: none;"><a href="#"><span>«</span></a></span><span class="arrow forward disabled" style="display: none;"><a href="#"><span>»</span></a></span></div></div>

                    <style>
                        #js_inventorySliderBox { padding: 6px; max-height: 340px; overflow-y: auto; }
                        #js_inventorySliderBox .inv_row { display: flex; align-items: center; padding: 4px; border-bottom: 1px solid #1e2328; }
                        #js_inventorySliderBox .inv_img { width: 40px; height: 40px; flex: 0 0 40px; background-size: cover; border: 2px solid #8b7355; margin-right: 8px; }
                        #js_inventorySliderBox .inv_img.r_uncommon { border-color: #c0c0c0; }
                        #js_inventorySliderBox .inv_img.r_rare { border-color: #d4af37; }
                        #js_inventorySliderBox .inv_img.r_epic { border-color: #a335ee; }
                        #js_inventorySliderBox .inv_text { flex: 1 1 auto; font-size: 11px; line-height: 14px; }
                        #js_inventorySliderBox .inv_title { font-weight: bold; color: #fff; }
                        #js_inventorySliderBox .inv_activate { flex: 0 0 auto; padding: 3px 8px; border: 1px solid #3f6b2a; background: #2f5a1a; color: #fff; border-radius: 3px; font-size: 11px; }
                        #js_inventorySliderBox .inv_activate.disabled { background: #2a2f35; border-color: #3a4048; color: #7c8288; cursor: default; }
                        #js_inventorySliderBox .inv_active { margin-top: 8px; font-size: 11px; }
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
                            if (location.hash === '#inventory') { $('#buttonz .to_inventory').trigger('click'); }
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
