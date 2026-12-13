{{-- Scanner tab of the Interstellar Anomaly Scanner page: scan, offers and slots. --}}
<table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet" style="margin-top:0px;">
    <tbody>
    <tr>
        <td colspan="2" id="factor">
            <div class="secondcol">
                <span class="factorkey" id="orion_lithium">{{ __('t_orion.lithium') }}: {{ \OGame\Facades\AppUtil::formatNumber($lithium) }} / {{ \OGame\Facades\AppUtil::formatNumber($lithium_storage) }}</span>
                <br class="clearfloat">
            </div>
        </td>
    </tr>
    <tr class="alt">
        <td class="label">{{ __('t_orion.highest_level') }}</td>
        <td class="textRight" id="orion_highest_level">{{ $highest_level }}</td>
    </tr>
    <tr>
        <td class="label">{{ __('t_orion.anomaly_missions') }}</td>
        <td class="textRight" id="orion_mission_slots">{{ $mission_slots_used }} / {{ $mission_slots_max }}</td>
    </tr>
    <tr class="alt">
        <td class="label">{{ __('t_orion.scan_results') }}</td>
        <td class="textRight">{{ $scan_results }}</td>
    </tr>
    </tbody>
</table>

{{-- Scan --}}
<form method="POST" action="{{ route('orion.scan') }}">
    {{ csrf_field() }}
    <table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet">
        <tbody>
        <tr>
            <th colspan="4">{{ __('t_orion.scan') }}</th>
        </tr>
        @if ($highest_level < 1)
            <tr>
                <td colspan="4" class="textCenter">{{ __('t_orion.scan_no_scanner') }}</td>
            </tr>
        @else
            <tr class="alt">
                <td class="label">
                    {{ __('t_orion.level') }}:
                    <input type="number" min="1" max="{{ $highest_level }}" class="textInput w50 textCenter" name="level" value="{{ $highest_level }}" id="orion_scan_level"
                           data-cost-per-level="{{ $scan_cost_per_level }}">
                </td>
                <td>
                    {{ __('t_orion.range') }}:
                    <select name="range" size="1">
                        @foreach ($scan_ranges as $range)
                            <option value="{{ $range }}">{{ __('t_orion.range_systems', ['systems' => $range]) }}</option>
                        @endforeach
                    </select>
                </td>
                <td class="textRight">
                    {{ __('t_orion.scan_cost') }}: <span id="orion_scan_cost">{{ \OGame\Facades\AppUtil::formatNumber($scan_cost_highest) }}</span>
                </td>
                <td class="textRight"><input class="btn_blue" type="submit" value="{{ __('t_orion.scan') }}"></td>
            </tr>
        @endif
        </tbody>
    </table>
</form>
<script type="text/javascript">
    (function () {
        var input = document.getElementById('orion_scan_level');
        var cost = document.getElementById('orion_scan_cost');
        if (!input || !cost) {
            return;
        }
        input.addEventListener('input', function () {
            var level = parseInt(input.value, 10) || 0;
            cost.textContent = Math.round(parseFloat(input.dataset.costPerLevel) * level).toLocaleString('en-US');
        });
    })();
</script>

{{-- Offers --}}
<table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet">
    <tbody>
    <tr>
        <th colspan="9">{{ __('t_orion.offers') }}</th>
    </tr>
    @if (count($offers) === 0)
        <tr>
            <td colspan="9" class="textCenter">{{ __('t_orion.no_offers') }}</td>
        </tr>
    @else
        <tr>
            <th>{{ __('t_orion.offer') }}</th>
            <th>{{ __('t_orion.level') }}</th>
            <th>{{ __('t_orion.stars') }}</th>
            <th>{{ __('t_orion.waves') }}</th>
            <th>{{ __('t_orion.duration') }}</th>
            <th>{{ __('t_orion.coordinates') }}</th>
            <th>{{ __('t_orion.claim_cost') }}</th>
            <th>{{ __('t_orion.possible_rewards') }}</th>
            <th></th>
        </tr>
        @foreach ($offers as $row)
            @php($offer = $row['offer'])
            <tr class="{{ $loop->odd ? 'alt' : '' }}" data-offer-id="{{ $offer->id }}">
                <td class="label">{{ $offer->getTypeName() }}<br><span class="smallFont">{{ __('t_orion.pve') }} · {{ __('t_orion.delivery') }}</span></td>
                <td class="textRight">{{ $offer->level }}</td>
                <td class="textCenter">{{ str_repeat('★', $offer->stars) }}</td>
                <td class="textRight">{{ $offer->waves }}</td>
                <td class="textRight">{{ \OGame\Facades\AppUtil::formatTimeDuration($offer->getDuration()) }}</td>
                <td class="textCenter">
                    <a href="{{ route('galaxy.index', ['galaxy' => $offer->galaxy, 'system' => $offer->system, 'position' => $offer->position]) }}">[{{ $offer->getCoordinate()->asString() }}]</a>
                    <br><span class="smallFont">{{ __('t_orion.distance') }}: {{ \OGame\Facades\AppUtil::formatNumber($row['distance']) }}</span>
                </td>
                <td class="textRight">{{ \OGame\Facades\AppUtil::formatNumber($offer->claim_cost) }}</td>
                <td class="textRight smallFont">
                    @if ($offer->reward_metal > 0){{ __('t_orion.metal') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($offer->reward_metal) }}<br>@endif
                    @if ($offer->reward_crystal > 0){{ __('t_orion.crystal') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($offer->reward_crystal) }}<br>@endif
                    @if ($offer->reward_deuterium > 0){{ __('t_orion.deuterium') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($offer->reward_deuterium) }}@endif
                </td>
                <td class="textRight">
                    <form method="POST" action="{{ route('orion.investigate') }}">
                        {{ csrf_field() }}
                        <input type="hidden" name="offer_id" value="{{ $offer->id }}">
                        <input class="btn_blue" type="submit" value="{{ __('t_orion.investigate') }}">
                    </form>
                </td>
            </tr>
        @endforeach
    @endif
    </tbody>
</table>

{{-- Slots bought with resources --}}
<table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet">
    <tbody>
    <tr>
        <th colspan="3">{{ __('t_orion.buy_slots') }}</th>
    </tr>
    @foreach ($slot_kinds as $kind => $slot)
        <tr class="{{ $loop->odd ? 'alt' : '' }}">
            <td class="label">{{ __('t_orion.slot_' . $kind) }}</td>
            <td class="textRight">
                {{ \OGame\Facades\AppUtil::formatNumberShort($slot['price']->metal->get()) }} /
                {{ \OGame\Facades\AppUtil::formatNumberShort($slot['price']->crystal->get()) }} /
                {{ \OGame\Facades\AppUtil::formatNumberShort($slot['price']->deuterium->get()) }}
            </td>
            <td class="textRight">
                @if ($slot['can_buy'])
                    <form method="POST" action="{{ route('orion.buyslot') }}">
                        {{ csrf_field() }}
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        <input class="btn_blue" type="submit" value="{{ __('t_orion.buy') }}">
                    </form>
                @else
                    <span class="overmark smallFont">{{ __('t_orion.slot_max_reached') }}</span>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
