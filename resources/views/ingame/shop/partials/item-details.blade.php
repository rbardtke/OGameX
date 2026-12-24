{{-- Details of one item in the header, like live: picture, title with the amount held, duration and the buttons. --}}
<div class="js_itemDetailTemplate" data-kind="{{ $kind }}" data-ref="{{ $item['ref'] . (($item['expires_in'] ?? null) !== null ? '-tl' : '') }}">
    <div id="itemDetails">
        <div id="pic" class="r_{{ $item['rarity'] }}" style="background-image: {{ implode(', ', $item['tile_images']) }};"></div>
        <div id="content">
            <h2>{{ $item['title'] }}</h2>
            <span class="level">{{ __('t_items.in_inventory', ['amount' => \OGame\Facades\AppUtil::formatNumber($item['amount'] ?? 0)]) }}</span>
            <a href="javascript:void(0);" class="close_details js_closeItemDetails"></a>
            <div id="wrapper">
                <div id="features">
                    @if ($item['price'] !== null)
                        <div class="build-it_wrap">
                            <a href="javascript:void(0);" class="{{ $item['affordable'] && $item['buy_refusal'] === null ? 'build-it' : 'build-it_disabled tooltip' }} js_buyItem" data-ref="{{ $item['ref'] }}" data-activate="0" @if (!$item['affordable'] || $item['buy_refusal'] !== null) data-tooltip-title="{{ $item['buy_refusal'] ?? __('t_items.shop.not_enough_dark_matter') }}" @endif>
                                <span>{{ __('t_items.shop.buy_for') }}<br>{{ \OGame\Facades\AppUtil::formatNumber($item['price']) }} {{ __('t_ingame.shop.dm_abbreviation') }}</span>
                            </a>
                        </div>
                    @endif
                    @if ($kind === 'inventory')
                        <div class="build-it_wrap">
                            <a href="javascript:void(0);" class="{{ $item['refusal'] ? 'build-it_disabled tooltip' : 'build-it' }} activateItem js_activateItem" data-ref="{{ $item['ref'] }}" @if ($item['refusal']) data-tooltip-title="{{ $item['refusal'] }}" @endif>
                                <span>{{ __('t_items.activation.activate') }}</span>
                            </a>
                        </div>
                    @elseif ($item['price'] !== null)
                        <div class="build-it_wrap">
                            <a href="javascript:void(0);" class="{{ $item['affordable'] && $item['refusal'] === null ? 'build-it' : 'build-it_disabled tooltip' }} buyAndActivate js_buyItem" data-ref="{{ $item['ref'] }}" data-activate="1" @if (!$item['affordable'] || $item['refusal'] !== null) data-tooltip-title="{{ $item['refusal'] ?? __('t_items.shop.not_enough_dark_matter') }}" @endif>
                                <span>{{ __('t_items.shop.buy_activate') }}</span>
                            </a>
                        </div>
                    @endif
                </div>
                @if (($item['package_text'] ?? null) !== null)
                    <p class="itemText">{{ $item['package_text'] }}</p>
                    @if ($item['storage_warning'])
                        <p class="itemWarning"><span class="itemWarningIcon">!</span>{{ __('t_items.storage_warning') }}</p>
                    @endif
                @endif
                <p class="itemDuration">{{ __('t_items.duration', ['duration' => $item['duration_label']]) }}</p>
                @if (($item['expires_in'] ?? null) !== null)
                    <p class="itemDuration">⏳ {{ __('t_items.expires_in', ['time' => $item['expires_in']]) }}</p>
                @endif
            </div>
        </div>
        <div class="itemHelp"><span class="itemHelpIcon">?</span>{{ $item['description'] }}</div>
    </div>
</div>
