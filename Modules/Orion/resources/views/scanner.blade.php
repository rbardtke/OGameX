{{-- Scanner tab of the Interstellar Anomaly Scanner page: scan, slots and the scanned anomalies. --}}
<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading>
            <span></span>
            <span>{{ __('t_orion.search_title') }}</span>
            <span></span>
        </bonus-item-heading>
        @include('orion::partials.lithium-line')
        <div class="lfsettingsContent">
            @if ($highest_level < 1)
                <p class="orionText">{{ __('t_orion.scan_no_scanner') }}</p>
            @else
                <form method="POST" action="{{ route('orion.scan') }}">
                    {{ csrf_field() }}
                    <table class="orionTable" id="orionScanForm">
                        <tr>
                            <th>{{ __('t_orion.anomaly_level_max', ['level' => $highest_level]) }}</th>
                            <th>{{ __('t_orion.range') }}</th>
                            <th>{{ __('t_orion.from') }}</th>
                            <th>{{ __('t_orion.to') }}</th>
                            <th class="textRight">{{ __('t_orion.scan_costs') }}</th>
                            <td rowspan="2" style="background: transparent; text-align: right;">
                                <input class="btn_blue orionScanButton" type="submit" value="{{ __('t_orion.scan') }}">
                            </td>
                        </tr>
                        <tr>
                            <td style="white-space: nowrap;">
                                <a href="javascript:void(0);" class="orionStep" data-step="-1">&#9664;</a>
                                <input type="number" min="1" max="{{ $highest_level }}" class="textInput w50 textCenter" name="level" value="{{ $highest_level }}" id="orion_scan_level"
                                       data-cost-per-level="{{ $scan_cost_per_level }}">
                                <a href="javascript:void(0);" class="orionStep" data-step="1">&#9654;</a>
                            </td>
                            <td>
                                <select name="range" size="1" id="orion_scan_range" style="width: 100px;">
                                    @foreach ($scan_ranges as $range)
                                        <option value="{{ $range }}">{{ __('t_orion.range_systems', ['systems' => $range]) }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td id="orion_scan_from">-</td>
                            <td id="orion_scan_to">-</td>
                            <td class="textRight" id="orion_scan_cost">{{ \OGame\Facades\AppUtil::formatNumberLong($scan_cost_highest) }}</td>
                        </tr>
                    </table>
                </form>
            @endif

            {{-- Max. results and discovery limit, each with its buy button --}}
            <table class="orionTable">
                <tr>
                    @foreach (['scan_result' => __('t_orion.max_results', ['count' => $scan_results]), 'mission_slot' => __('t_orion.discovery_limit', ['used' => $mission_slots_used, 'max' => $mission_slots_max])] as $kind => $label)
                        <td style="width: 50%;">
                            @php $slot = $slot_kinds[$kind]; @endphp
                            @if ($slot['can_buy'])
                                <form method="POST" action="{{ route('orion.buyslot') }}" style="display: inline;">
                                    {{ csrf_field() }}
                                    <input type="hidden" name="kind" value="{{ $kind }}">
                                    <button type="submit" class="orionPlus tooltip" title="{{ __('t_orion.slot_' . $kind) }}: {{ \OGame\Facades\AppUtil::formatNumberShort($slot['price']->metal->get()) }} / {{ \OGame\Facades\AppUtil::formatNumberShort($slot['price']->crystal->get()) }} / {{ \OGame\Facades\AppUtil::formatNumberShort($slot['price']->deuterium->get()) }}">+</button>
                                </form>
                            @else
                                <span class="orionPlus disabled tooltip" title="{{ __('t_orion.slot_max_reached') }}">+</span>
                            @endif
                            <span id="orion_{{ $kind }}_label" style="margin-left: 8px;">{{ $label }}</span>
                        </td>
                    @endforeach
                </tr>
            </table>
        </div>
    </bonus-items-holder>
</div>

{{-- Scanned anomalies --}}
<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading>
            <span></span>
            <span>{{ __('t_orion.scanned_anomalies') }}</span>
            <span></span>
        </bonus-item-heading>
        <div class="lfsettingsContent">
            @if (count($offers) === 0)
                <p class="orionText">{{ __('t_orion.no_offers') }}</p>
            @endif
            @foreach ($offers as $row)
                @php($offer = $row['offer'])
                <div class="orionCard" data-offer-id="{{ $offer->id }}">
                    <h4>{{ $offer->getTypeName() }} <span class="stars">{{ str_repeat('★', $offer->stars) }}</span> @if ($offer->pvp)<span class="orionBadge pvp">{{ __('t_orion.pvp') }}</span>@else<span class="orionBadge pve">{{ __('t_orion.pve') }}</span>@endif</h4>
                    <table class="orionTable">
                        <tr>
                            <th>{{ __('t_orion.level') }}</th>
                            <th>{{ __('t_orion.target') }}</th>
                            <th>{{ __('t_orion.duration') }}</th>
                            <th>{{ __('t_orion.waves') }}</th>
                            <th>{{ __('t_orion.distance') }}</th>
                            <th>{{ __('t_orion.type') }}</th>
                            <th class="textRight">{{ __('t_orion.reward_costs') }}</th>
                        </tr>
                        <tr>
                            <td>{{ $offer->level }}</td>
                            <td><a href="{{ route('galaxy.index', ['galaxy' => $offer->galaxy, 'system' => $offer->system, 'position' => $offer->position]) }}">[{{ $offer->getCoordinate()->asString() }}]</a></td>
                            <td>{{ \OGame\Facades\AppUtil::formatTimeDuration((int)$offer->getDuration()) }}</td>
                            <td>{{ $offer->waves }}</td>
                            <td class="tooltip" title="{{ $row['from'] }}">{{ \OGame\Facades\AppUtil::formatNumber($row['distance']) }}</td>
                            <td>@if ($row['combat'])<span class="orionBadge pvp">{{ __('t_orion.combat') }}</span>@else<span class="orionBadge delivery">{{ __('t_orion.delivery') }}</span>@endif</td>
                            <td class="textRight">{{ \OGame\Facades\AppUtil::formatNumberLong($offer->claim_cost) }}@if ($row['msu_per_lithium'] !== null)<br><span class="tooltip js_msu_per_lithium" title="{{ __('t_orion.msu_per_lithium_tooltip') }}" style="color: #9c0;">{{ __('t_orion.msu_per_lithium') }} {{ number_format($row['msu_per_lithium'], 2) }}</span>@endif</td>
                        </tr>
                        <tr>
                            <td colspan="7">
                                <strong style="color: #6f9fc8;">{{ __('t_orion.possible_rewards_title') }}</strong>
                                @if ($row['rewards']->metal->get() > 0) &nbsp; {{ __('t_orion.metal') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($row['rewards']->metal->get()) }}@endif
                                @if ($row['rewards']->crystal->get() > 0) &nbsp; {{ __('t_orion.crystal') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($row['rewards']->crystal->get()) }}@endif
                                @if ($row['rewards']->deuterium->get() > 0) &nbsp; {{ __('t_orion.deuterium') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($row['rewards']->deuterium->get()) }}@endif
                                @if ($row['ships'] !== null) &nbsp; {{ __('t_orion.random_ships', ['min' => \OGame\Facades\AppUtil::formatNumber($row['ships']['min']), 'max' => \OGame\Facades\AppUtil::formatNumber($row['ships']['max'])]) }}@endif
                                @if ($row['lifeform'] !== null)
                                    &nbsp; {{ __('t_orion.lifeform_experience_range', ['min' => \OGame\Facades\AppUtil::formatNumber($row['lifeform']['xp']['min']), 'max' => \OGame\Facades\AppUtil::formatNumber($row['lifeform']['xp']['max'])]) }}
                                    @if ($row['lifeform']['artefacts'] !== null) &nbsp; {{ __('t_orion.artefacts_range', ['min' => \OGame\Facades\AppUtil::formatNumber($row['lifeform']['artefacts']['min']), 'max' => \OGame\Facades\AppUtil::formatNumber($row['lifeform']['artefacts']['max'])]) }}@endif
                                @endif
                            </td>
                        </tr>
                    </table>
                    <div class="orionBriefing">
                        <div class="text">
                            <strong>{{ __('t_orion.mission_briefing') }}</strong><br>
                            {{ __('t_orion.briefing_' . $offer->type) }}
                        </div>
                        <form method="POST" action="{{ route('orion.investigate') }}">
                            {{ csrf_field() }}
                            <input type="hidden" name="offer_id" value="{{ $offer->id }}">
                            <input class="btn_blue orionBigButton" type="submit" value="{{ __('t_orion.investigate') }}">
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </bonus-items-holder>
</div>

<script type="text/javascript">
    (function () {
        var input = document.getElementById('orion_scan_level');
        var cost = document.getElementById('orion_scan_cost');
        var range = document.getElementById('orion_scan_range');
        if (!input || !cost) {
            return;
        }
        var galaxy = {{ (int)$scan_galaxy }}, system = {{ (int)$scan_system }}, systems = {{ (int)$number_of_systems }};
        function wrap(s) {
            return ((s - 1) % systems + systems) % systems + 1;
        }
        function formatLong(n) {
            return n >= 1000000 ? (Math.floor(n / 1000) / 1000).toString() + 'Mn' : Math.round(n).toLocaleString('en-US');
        }
        function refresh() {
            var level = Math.max(1, Math.min(parseInt(input.max, 10), parseInt(input.value, 10) || 1));
            cost.textContent = formatLong(parseFloat(input.dataset.costPerLevel) * level);
            var r = parseInt(range.value, 10) || 0;
            document.getElementById('orion_scan_from').textContent = galaxy + ':' + wrap(system - r);
            document.getElementById('orion_scan_to').textContent = galaxy + ':' + wrap(system + r);
        }
        input.addEventListener('input', refresh);
        range.addEventListener('change', refresh);
        document.querySelectorAll('.orionStep').forEach(function (step) {
            step.addEventListener('click', function () {
                var level = (parseInt(input.value, 10) || 1) + parseInt(step.dataset.step, 10);
                input.value = Math.max(1, Math.min(parseInt(input.max, 10), level));
                refresh();
            });
        });
        refresh();
    })();
</script>
