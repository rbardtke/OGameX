{{-- Resource selection for the Auctioneer and Import / Export: amounts per planet or moon, valued 1 / 1.5 / 3. --}}
<div class="resourceSelection js_traderPayment">
    <div class="selectWrapper" style="margin-bottom: 6px;">
        <select class="js_traderBody" style="width: 100%;">
            <optgroup label="{{ __('t_merchant.trader.select_planets') }}">
                @foreach ($bodies as $body)
                    @if (!$body['moon'])
                        <option value="{{ $body['id'] }}">{{ $body['name'] }} [{{ $body['coordinates'] }}]</option>
                    @endif
                @endforeach
            </optgroup>
            <optgroup label="{{ __('t_merchant.trader.select_moons') }}">
                @foreach ($bodies as $body)
                    @if ($body['moon'])
                        <option value="{{ $body['id'] }}">{{ $body['name'] }} [{{ $body['coordinates'] }}]</option>
                    @endif
                @endforeach
            </optgroup>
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
    </table>
</div>
<script type="text/javascript">
    /**
     * Keeps the amounts entered per planet or moon and their value (crystal 1.5, deuterium 3).
     * target() returns the value still wanted, for the ">>" buttons.
     */
    function TraderPayment($root, bodies, values, target, onChange) {
        var self = this;
        this.bodies = {};
        this.amounts = {};
        this.setBodies = function (list) {
            self.bodies = {};
            self.amounts = {};
            $.each(list, function (i, b) { self.bodies[b.id] = b; self.amounts[b.id] = {metal: 0, crystal: 0, deuterium: 0}; });
            self.show();
        };
        this.current = function () { return parseInt($root.find('.js_traderBody').val(), 10); };
        this.value = function () {
            var v = 0;
            $.each(self.amounts, function (id, a) { v += a.metal * values.metal + a.crystal * values.crystal + a.deuterium * values.deuterium; });
            return Math.floor(v + 1e-9);
        };
        this.payload = function () {
            var out = {};
            $.each(self.amounts, function (id, a) {
                if (a.metal + a.crystal + a.deuterium > 0) { out['bid[' + id + '][metal]'] = a.metal; out['bid[' + id + '][crystal]'] = a.crystal; out['bid[' + id + '][deuterium]'] = a.deuterium; }
            });
            return out;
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
            onChange();
        };
        $root.find('.js_traderBody').on('change', self.show);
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
        this.setBodies(bodies);
    }

    function traderFormat(n) {
        return (typeof number_format === 'function') ? number_format(Math.floor(n), 0) : String(Math.floor(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }
</script>
