{{-- Resource selection for the Auctioneer and Import / Export: amounts per planet or moon, valued 1 / 1.5 / 3. --}}
<div class="resourceSelection js_traderPayment">
    @php
        // Planets first; the moon icon switches the list to moons. Honour points are a third source: their row shows
        // while the honour icon is selected ($honourSelected: on at first for the Auctioneer).
        $tradeHasMoons = collect($bodies)->contains(static fn (array $b): bool => (bool)$b['moon']);
        $honourSelected = $honourSelected ?? false;
    @endphp
    <div class="selectWrapper">
        <a href="javascript:void(0);" class="source planet selected js_source tooltip js_hideTipOnMobile" data-source="planet" data-tooltip-title="{{ __('t_merchant.trader.select_planets') }}"></a>
        <a href="javascript:void(0);" @class(['source', 'moon', 'js_source', 'tooltip', 'js_hideTipOnMobile', 'disabled' => !$tradeHasMoons]) data-source="moon" data-tooltip-title="{{ __('t_merchant.trader.select_moons') }}"></a>
        <a href="javascript:void(0);" @class(['source', 'honor', 'js_honourSource', 'tooltip', 'js_hideTipOnMobile', 'selected' => $honourSelected]) data-tooltip-title="{{ __('t_merchant.trader.honour_points') }}"></a>
        <select class="js_traderBody">
            @foreach ($bodies as $body)
                @if (!$body['moon'])
                    <option value="{{ $body['id'] }}">{{ $body['name'] }} [{{ $body['coordinates'] }}]</option>
                @endif
            @endforeach
        </select>
    </div>
    <table class="table_ressources" cellspacing="0" cellpadding="0">
        @foreach (['metal', 'crystal', 'deuterium'] as $resource)
            <tr class="normalResource">
                <td><div class="resourceIcon {{ $resource }} resource_label"></div></td>
                <td class="multiplier undermark tooltip" data-tooltip-title="{{ __('t_merchant.trader.' . $resource . '_value') }}">
                    <span class="dark_highlight_tablet">x {{ rtrim(rtrim(number_format($values[$resource], 1, '.', ''), '0'), '.') }}</span>
                </td>
                <td><input type="text" pattern="[0-9,.]*" class="resourceAmount js_amount" data-resource="{{ $resource }}" value="0"/></td>
                <td><a class="value-control more js_more tooltip js_hideTipOnMobile" data-resource="{{ $resource }}" data-tooltip-title="{{ __('t_merchant.trader.bid_more') }}">+</a></td>
                <td><a class="value-control max js_max tooltipRight js_hideTipOnMobile" data-resource="{{ $resource }}" data-tooltip-title="{{ __('t_merchant.trader.bid_max') }}">&gt;&gt;</a></td>
            </tr>
            <tr class="normalResource">
                <td colspan="2">&nbsp;</td>
                <td><div class="max_hint">{{ __('t_merchant.trader.max') }} <span class="max_planet_res js_max_{{ $resource }}">0</span>)</div></td>
                <td colspan="2">&nbsp;</td>
            </tr>
        @endforeach
        <tr class="honorResource" @if (!$honourSelected) style="display: none;" @endif>
            <td><span class="resource_label textBeefy" style="font-size: 10px;">{{ __('t_merchant.trader.honour_points') }}</span></td>
            <td class="multiplier undermark tooltip" data-tooltip-title="{{ __('t_merchant.trader.honour_value') }}">
                <span class="dark_highlight_tablet">x {{ $values['honor'] }}</span>
            </td>
            <td><input type="text" pattern="[0-9,.]*" class="resourceAmount js_honour" value="0"/></td>
            <td><a class="value-control more js_honourMore tooltip js_hideTipOnMobile" data-tooltip-title="{{ __('t_merchant.trader.honour_more') }}">+</a></td>
            <td><a class="value-control max js_honourMax tooltipRight js_hideTipOnMobile" data-tooltip-title="{{ __('t_merchant.trader.bid_max') }}">&gt;&gt;</a></td>
        </tr>
        <tr class="honorResource" @if (!$honourSelected) style="display: none;" @endif>
            <td colspan="2">&nbsp;</td>
            <td><div class="max_hint">{{ __('t_merchant.trader.max') }} <span class="max_planet_res js_max_honour">0</span>)</div></td>
            <td colspan="2">&nbsp;</td>
        </tr>
    </table>
</div>
<script type="text/javascript">
    /**
     * Keeps the amounts entered per planet or moon and their value (crystal 1.5, deuterium 3).
     * target() returns the value still wanted, for the ">>" buttons.
     */
    function TraderPayment($root, bodies, honour, values, target, onChange) {
        var self = this;
        this.bodies = {};
        this.amounts = {};
        this.honourMax = 0;
        this.honour = 0;
        this.setBodies = function (list, honourMax) {
            self.bodies = {};
            self.amounts = {};
            self.honourMax = Math.max(0, honourMax || 0);
            self.honour = 0;
            self.list = list;
            $.each(list, function (i, b) { self.bodies[b.id] = b; self.amounts[b.id] = {metal: 0, crystal: 0, deuterium: 0}; });
            self.show();
        };
        this.current = function () { return parseInt($root.find('.js_traderBody').val(), 10); };
        this.value = function () {
            var v = 0;
            $.each(self.amounts, function (id, a) { v += a.metal * values.metal + a.crystal * values.crystal + a.deuterium * values.deuterium; });
            return Math.floor(v + 1e-9) + self.honour * values.honor;
        };
        this.payload = function () {
            var out = {};
            $.each(self.amounts, function (id, a) {
                if (a.metal + a.crystal + a.deuterium > 0) { out['bid[' + id + '][metal]'] = a.metal; out['bid[' + id + '][crystal]'] = a.crystal; out['bid[' + id + '][deuterium]'] = a.deuterium; }
            });
            if (self.honour > 0) { out['bid[honor]'] = self.honour; }
            return out;
        };
        this.setHonour = function (amount) {
            self.honour = Math.max(0, Math.min(Math.floor(amount) || 0, self.honourMax));
            self.show();
        };
        this.set = function (resource, amount) {
            var body = self.bodies[self.current()];
            if (!body) { return; }
            self.amounts[body.id][resource] = Math.max(0, Math.min(Math.floor(amount) || 0, body[resource]));
            self.show();
        };
        this.show = function () {
            var body = self.bodies[self.current()];
            if (!body) { return; }
            $.each(['metal', 'crystal', 'deuterium'], function (i, r) {
                $root.find('.js_amount[data-resource="' + r + '"]').val(traderFormat(self.amounts[body.id][r]));
                $root.find('.js_max_' + r).text(traderFormat(body[r]));
            });
            $root.find('.js_honour').val(traderFormat(self.honour));
            $root.find('.js_max_honour').text(traderFormat(self.honourMax));
            onChange();
        };
        $root.find('.js_traderBody').on('change', self.show);
        // Planet / moon icons: which bodies the list offers. Amounts already entered on other bodies are kept.
        this.source = 'planet';
        this.fillList = function () {
            var $select = $root.find('.js_traderBody');
            var wasDropdown = $select.hasClass('dropdownInitialized') && typeof $.fn.ogameDropDown === 'function';
            if (wasDropdown) { $select.ogameDropDown('destroy'); }
            $select.empty();
            $.each(self.list, function (i, b) {
                if (!!b.moon === (self.source === 'moon')) {
                    $('<option/>').val(b.id).text(b.name + ' [' + b.coordinates + ']').appendTo($select);
                }
            });
            if (wasDropdown) { $select.ogameDropDown(); }
            self.show();
        };
        $root.find('.js_source').on('click', function () {
            var source = $(this).data('source');
            if ($(this).hasClass('disabled') || source === self.source) { return; }
            self.source = source;
            $root.find('.js_source').removeClass('selected');
            $(this).addClass('selected');
            self.fillList();
        });
        // Honour icon: shows or hides the honour points row; hiding it takes back the honour points entered.
        $root.find('.js_honourSource').on('click', function () {
            var on = !$(this).hasClass('selected');
            $(this).toggleClass('selected', on);
            $root.find('.honorResource').toggle(on);
            if (!on) { self.setHonour(0); }
        });
        $root.find('.js_amount').on('change keyup', function () {
            self.set($(this).data('resource'), parseInt(String($(this).val()).replace(/[^0-9]/g, ''), 10));
        });
        $root.find('.js_more').on('click', function () {
            var r = $(this).data('resource'), body = self.bodies[self.current()];
            if (body) { self.set(r, self.amounts[body.id][r] + 1000); }
        });
        $root.find('.js_max').on('click', function () {
            var r = $(this).data('resource'), body = self.bodies[self.current()];
            if (!body) { return; }
            var missing = target() - self.value();
            self.set(r, self.amounts[body.id][r] + Math.max(0, Math.ceil(missing / values[r])));
        });
        $root.find('.js_honour').on('change keyup', function () {
            self.setHonour(parseInt(String($(this).val()).replace(/[^0-9]/g, ''), 10));
        });
        $root.find('.js_honourMore').on('click', function () { self.setHonour(self.honour + 1000); });
        $root.find('.js_honourMax').on('click', function () {
            self.setHonour(self.honour + Math.max(0, Math.ceil((target() - self.value()) / values.honor)));
        });
        this.setBodies(bodies, honour);
    }

    function traderFormat(n) {
        return (typeof number_format === 'function') ? number_format(Math.floor(n), 0) : String(Math.floor(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }
</script>
