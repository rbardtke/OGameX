{{-- Missions tab of the Interstellar Anomaly Scanner page: one card per anomaly mission, as on live. --}}
@php
    $fmt = fn ($n) => \OGame\Facades\AppUtil::formatNumber($n);
    $countdown = fn (int $seconds) => \OGame\Facades\AppUtil::formatTimeDuration(max(0, $seconds));
    $clock = fn (int $timestamp) => \Illuminate\Support\Facades\Date::createFromTimestamp($timestamp)->format('H:i:s');
    $planetImage = function ($planet) {
        return $planet->isMoon()
            ? asset('img/moons/small/' . $planet->getPlanetImageType() . '.gif')
            : asset('img/planets/medium/' . $planet->getPlanetBiomeType() . '_' . $planet->getPlanetImageType() . '.png');
    };
    $missionIcon = fn (int $type) => file_exists(public_path('img/fleet/' . $type . '.gif')) ? asset('img/fleet/' . $type . '.gif') : asset('img/fleet/3.gif');
@endphp
<style>
    #orioncomponent .orionMission { background: #0d1014; border: 2px solid #000; margin: 0 5px 12px; padding: 6px 8px; }
    #orioncomponent .orionMission .missionHead { display: flex; align-items: center; justify-content: center; gap: 8px; position: relative; padding: 2px 0 6px; }
    #orioncomponent .orionMission .missionHead .name { color: #6f9fc8; font-size: 15px; font-weight: bold; }
    #orioncomponent .orionMission .missionHead .toggle { position: absolute; right: 4px; top: 4px; cursor: pointer; }
    #orioncomponent .orionStrip { display: flex; align-items: flex-end; justify-content: space-between; padding: 0 16px; }
    #orioncomponent .orionNode { width: 90px; text-align: center; font-size: 11px; color: #fff; }
    #orioncomponent .orionNode .timer { color: #9c0; font-size: 11px; font-weight: bold; height: 14px; }
    #orioncomponent .orionNode .icon { width: 40px; height: 40px; margin: 3px auto; border-radius: 50%; background-size: cover; background-position: center; border: 2px solid #1c242c; }
    #orioncomponent .orionNode .icon.anomaly { background: radial-gradient(circle, #ffcf6b 0%, #e06d00 45%, #3a1a00 75%); }
    #orioncomponent .orionNode .icon.unknown { background: #12171c; border-color: #848484; color: #d8d8d8; font: bold 26px/36px Verdana, sans-serif; }
    #orioncomponent .orionNode .coords { color: #6f9fc8; font-size: 10px; }
    #orioncomponent .orionTrack { flex: 1; height: 26px; margin: 0 4px 34px; background: repeating-linear-gradient(90deg, #13273a 0 10px, #1c3a55 10px 12px); border: 1px solid #1c3a55; color: #d8d8d8; font-size: 14px; line-height: 24px; padding: 0 6px; }
    #orioncomponent .orionTrack.wave { text-align: right; }
    #orioncomponent .orionStripButtons { display: flex; justify-content: center; gap: 140px; margin: 6px 0 4px; padding-left: 230px; }
    #orioncomponent .orionPanelTitle { background: url("/img/icons/a4e7913209228ebaf2297429aeb87b.png"); color: #6f9fc8; font: bold 12px/24px Verdana, Arial, sans-serif; text-align: center; margin: 8px 0 4px; }
    #orioncomponent .orionCells { display: flex; gap: 2px; }
    #orioncomponent .orionCells > div { flex: 1; background: #12171c; text-align: center; padding: 4px 2px; }
    #orioncomponent .orionCells .label { color: #6f9fc8; font-size: 9px; }
    #orioncomponent .orionCells .value { color: #fff; font-size: 12px; }
    #orioncomponent .orionMissionDetails { display: none; }
    #orioncomponent .orionMission.expanded .orionMissionDetails { display: block; }
    #orioncomponent .orionMission img.missionIcon { width: 16px; height: 16px; vertical-align: middle; }
</style>

<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading>
            <span></span>
            <span>{{ __('t_orion.missions_title') }}</span>
            <span class="info" id="orion_mission_slots" style="color: #6f9fc8;">{{ __('t_orion.anomaly_missions') }}: {{ $mission_slots_used }} / {{ $mission_slots_max }}</span>
        </bonus-item-heading>
        @include('ingame.orion.partials.lithium-line')
        @if (count($missions) === 0)
            <p class="orionText">{{ __('t_orion.no_missions') }}</p>
            <p class="orionText"><a class="btn_blue orionBigButton" href="{{ route('orion.index', ['tab' => 'scanner']) }}">{{ __('t_orion.open_scanner') }}</a></p>
        @endif
    </bonus-items-holder>
</div>

@foreach ($missions as $mission)
    @php
        $anomaly = $mission['anomaly'];
        $next = $mission['next_wave'];
        $coords = $anomaly->getCoordinate()->asString();
        $galaxyLink = route('galaxy.index', ['galaxy' => $anomaly->galaxy, 'system' => $anomaly->system, 'position' => $anomaly->position]);
        $origin = $mission['origin_planet'];
    @endphp
    <div class="orionMission" data-anomaly-id="{{ $anomaly->id }}">
        {{-- Header --}}
        <div class="missionHead">
            <span class="name">{{ $anomaly->getTypeName() }}</span>
            <span>{{ __('t_orion.level') }} {{ $anomaly->level }} -</span>
            @if ($anomaly->pvp)
                <span class="orionBadge pvp">{{ __('t_orion.pvp') }}</span>
            @else
                <span class="orionBadge pve">{{ __('t_orion.pve') }}</span>
            @endif
            <span class="orionBadge delivery">{{ __('t_orion.delivery') }}</span>
            <span class="stars" style="color: #e5a300;">{{ str_repeat('★', $anomaly->stars) }}</span>
            <arrow-icon class="toggle js_orion_mission_toggle"></arrow-icon>
        </div>

        {{-- Journey strip: own planet, anomaly (countdown to its removal at the last wave, as live), next wave.
             Uncollected rewards last one hour after that ("They will disappear in"). --}}
        <div class="orionStrip">
            <div class="orionNode">
                <div class="timer">{{ $mission['fleet_arrival'] !== null ? $countdown($mission['fleet_arrival'] - $now) : '' }}</div>
                @if ($origin !== null)
                    <div class="icon" style="background-image: url('{{ $planetImage($origin) }}');"></div>
                    <div>{{ $origin->getPlanetName() }}</div>
                    <div class="coords">{{ $origin->getPlanetCoordinates()->asString() }}</div>
                @else
                    <div class="icon"></div>
                @endif
            </div>
            <div class="orionTrack">@if ($mission['fleet_arrival'] !== null)&#9654;@endif</div>
            <div class="orionNode">
                <div class="timer">{{ $countdown($anomaly->last_wave_at - $now) }}</div>
                <div class="icon anomaly"></div>
                <div>{{ $anomaly->getTypeName() }}</div>
                <div class="coords"><a href="{{ $galaxyLink }}">{{ $coords }}</a></div>
            </div>
            <div class="orionTrack wave">@if ($next !== null)&#9664;@endif</div>
            <div class="orionNode">
                <div class="timer">{{ $next !== null ? $countdown($next->arrives_at - $now) : '' }}</div>
                <div class="icon unknown">?</div>
                @if ($next !== null)
                    <div>{{ __('t_orion.wave_name', ['wave' => $next->wave]) }}</div>
                    <div class="coords">{{ __('t_orion.wave_of', ['wave' => $next->wave, 'waves' => $anomaly->waves]) }}</div>
                @else
                    <div class="coords">{{ $mission['in_space'] ? __('t_orion.last_wave_running') : __('t_orion.rewards_disappear_in', ['time' => $countdown($anomaly->expires_at - $now)]) }}</div>
                @endif
            </div>
        </div>
        <div class="orionStripButtons">
            @if ($mission['collectable_count'] > 0)
                <a href="javascript:void(0);" class="btn_blue js_orion_mission_expand">{{ __('t_orion.rewards_available', ['count' => $mission['collectable_count']]) }}</a>
            @else
                <span class="btn_blue" style="opacity: 0.5; cursor: default;">{{ __('t_orion.no_rewards_available') }}</span>
            @endif
            @if ($mission['in_space'])
                <a href="javascript:void(0);" class="btn_blue js_orion_mission_expand" style="background: #2dad40; color: #fff;">{{ __('t_orion.reinforce_mission') }}</a>
            @endif
        </div>

        <div class="orionMissionDetails">
            {{-- Missions --}}
            <div class="orionPanelTitle">{{ __('t_orion.missions_title') }}</div>
            <div class="orionCells">
                <div><div class="label">{{ __('t_orion.next_wave') }}</div><div class="value">{{ $next !== null ? $countdown($next->arrives_at - $now) : '-' }}</div></div>
                <div><div class="label">{{ __('t_orion.remove') }}</div><div class="value">{{ $countdown($anomaly->last_wave_at - $now) }}</div></div>
                <div><div class="label">{{ __('t_orion.reward_costs') }}</div><div class="value">{{ \OGame\Facades\AppUtil::formatNumberLong($anomaly->claim_cost) }}</div></div>
                <div><div class="label">{{ __('t_orion.spawned') }}</div><div class="value">{{ \Illuminate\Support\Facades\Date::createFromTimestamp($anomaly->started_at)->format('d.m.Y H:i:s') }}</div></div>
            </div>
            <div class="orionCells" style="margin-top: 2px;">
                <div>
                    <div class="label">{{ __('t_orion.possible_rewards_title') }}</div>
                    <div class="value">
                        @if ($mission['rewards']->metal->get() > 0) {{ __('t_orion.metal') }} ≈{{ $fmt($mission['rewards']->metal->get()) }} @endif
                        @if ($mission['rewards']->crystal->get() > 0) &nbsp; {{ __('t_orion.crystal') }} ≈{{ $fmt($mission['rewards']->crystal->get()) }} @endif
                        @if ($mission['rewards']->deuterium->get() > 0) &nbsp; {{ __('t_orion.deuterium') }} ≈{{ $fmt($mission['rewards']->deuterium->get()) }} @endif
                        @if ($mission['ships'] !== null) &nbsp; {{ __('t_orion.random_ships', ['min' => $fmt($mission['ships']['min']), 'max' => $fmt($mission['ships']['max'])]) }} @endif
                    </div>
                </div>
            </div>
            <div class="orionCells" style="margin-top: 2px;">
                <div style="text-align: left; padding: 4px 8px;">
                    <div class="label" style="text-align: center;">{{ __('t_orion.mission_briefing') }}</div>
                    <div class="value">{{ __('t_orion.briefing_' . $anomaly->type) }}</div>
                </div>
            </div>
            <div style="text-align: right; margin-top: 4px;">
                <form method="POST" action="{{ route('orion.anomaly.remove') }}" onsubmit="return confirm('{{ __('t_orion.remove_confirm') }}');" style="display: inline;">
                    {{ csrf_field() }}
                    <input type="hidden" name="anomaly_id" value="{{ $anomaly->id }}">
                    <input class="btn_blue" type="submit" value="{{ __('t_orion.remove') }}">
                </form>
            </div>

            {{-- Mission Rewards: waves so far and collecting --}}
            <div class="orionPanelTitle">{{ __('t_orion.mission_rewards') }}</div>
            @php $processedWaves = $mission['waves']->filter(fn ($wave) => $wave->processed); @endphp
            @if ($processedWaves->isEmpty())
                <p class="orionText">{{ __('t_orion.no_rewards') }}</p>
            @else
                <table class="orionTable">
                    @foreach ($processedWaves as $wave)
                        <tr data-wave="{{ $wave->wave }}">
                            <td>{{ __('t_orion.wave_name', ['wave' => $wave->wave]) }}</td>
                            <td>
                                @if ($wave->collected)
                                    {{ __('t_orion.wave_collected') }}
                                @elseif ($wave->paid)
                                    <span class="undermark">{{ __('t_orion.wave_earned') }}</span>
                                @elseif ($wave->battle_report_id !== null)
                                    <span class="overmark">{{ __('t_orion.wave_not_destroyed') }}</span>
                                @elseif ($wave->forfeited)
                                    <span class="overmark">{{ __('t_orion.wave_forfeited') }}</span>
                                @else
                                    <span class="overmark">{{ __('t_orion.wave_missed') }}</span>
                                @endif
                            </td>
                            <td class="textRight">
                                @if ($wave->paid)
                                    @if ($wave->metal > 0){{ __('t_orion.metal') }} {{ $fmt($wave->metal) }} @endif
                                    @if ($wave->crystal > 0){{ __('t_orion.crystal') }} {{ $fmt($wave->crystal) }} @endif
                                    @if ($wave->deuterium > 0){{ __('t_orion.deuterium') }} {{ $fmt($wave->deuterium) }}@endif
                                    @foreach ($wave->reward_ships ?? [] as $machineName => $amount)
                                        {{ \OGame\Services\ObjectService::getUnitObjectByMachineName($machineName)->title }} {{ $fmt($amount) }}
                                    @endforeach
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif
            @if ($mission['collectable_count'] > 0)
                <form method="POST" action="{{ route('orion.anomaly.collect') }}" class="orionText">
                    {{ csrf_field() }}
                    <input type="hidden" name="anomaly_id" value="{{ $anomaly->id }}">
                    {{ __('t_orion.collect_waves') }}:
                    <select name="waves" size="1" style="width: 150px;">
                        @for ($count = $mission['collectable_count']; $count >= 1; $count--)
                            <option value="{{ $count }}">{{ $count }} ({{ __('t_orion.lithium') }} {{ $fmt($anomaly->getClaimCostPerWave() * $count) }})</option>
                        @endfor
                    </select>
                    · {{ __('t_orion.delivered_to') }}: {{ $mission['receiving']->getPlanetName() }} [{{ $mission['receiving']->getPlanetCoordinates()->asString() }}]
                    <input class="btn_blue" type="submit" value="{{ __('t_orion.collect_rewards') }}">
                </form>
            @endif

            {{-- Fleets: the player's fleets for this mission and the wave coming next --}}
            <div class="orionPanelTitle">{{ __('t_orion.fleets') }}</div>
            <table class="orionTable">
                @foreach ($mission['fleets'] as $fleet)
                    <tr data-fleet-id="{{ $fleet['id'] }}">
                        <td class="undermark">{{ $countdown($fleet['arrival'] - $now) }}</td>
                        <td>{{ $clock($fleet['arrival']) }}</td>
                        <td><img class="missionIcon" src="{{ $missionIcon($fleet['mission_type']) }}" alt=""></td>
                        <td>{{ $fleet['origin']?->getPlanetName() ?? '-' }}</td>
                        <td><span style="color: #6f9fc8;">[{{ $fleet['origin']?->getPlanetCoordinates()->asString() ?? '' }}]</span></td>
                        <td class="textRight">{{ $fmt($fleet['ships']) }}</td>
                        <td>{!! $fleet['returning'] ? '&#9664;' : '&#9654;' !!} {{ $anomaly->getTypeName() }} <a href="{{ $galaxyLink }}">[{{ $coords }}]</a></td>
                        <td>
                            @if (!$fleet['returning'] && $fleet['arrival'] > $now)
                                <a href="javascript:void(0);" class="btn_blue js_orion_recall" data-fleet-id="{{ $fleet['id'] }}" title="{{ __('t_orion.recall') }}">&#8617;</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                @if ($next !== null)
                    <tr>
                        <td class="undermark">{{ $countdown($next->arrives_at - $now) }}</td>
                        <td>{{ $clock($next->arrives_at) }}</td>
                        <td><img class="missionIcon" src="{{ $missionIcon(3) }}" alt=""></td>
                        <td style="color: #e5a300;">{{ __('t_orion.wave_name', ['wave' => $next->wave]) }}</td>
                        <td></td>
                        <td class="textRight">{{ $fmt($next->npc_fleet !== null ? array_sum($next->npc_fleet['units']) : $next->convoy_large_cargo) }}</td>
                        <td>&#9664; {{ $anomaly->getTypeName() }} <a href="{{ $galaxyLink }}">[{{ $coords }}]</a></td>
                        <td></td>
                    </tr>
                @endif
            </table>

            {{-- Combat: every wave still to come, with its ships and its weapons, shielding and armour levels --}}
            @if ($mission['combat'])
                @php $openWaves = $mission['waves']->filter(fn ($wave) => !$wave->processed && $wave->npc_fleet !== null); @endphp
                @if ($openWaves->isNotEmpty())
                    <div class="orionPanelTitle">{{ __('t_orion.enemy_waves') }}</div>
                    <table class="orionTable">
                        @foreach ($openWaves as $wave)
                            <tr data-enemy-wave="{{ $wave->wave }}">
                                <td style="color: #e5a300; white-space: nowrap;">{{ __('t_orion.wave_name', ['wave' => $wave->wave]) }}</td>
                                <td class="undermark" style="white-space: nowrap;">{{ $countdown($wave->arrives_at - $now) }}</td>
                                <td style="text-align: left;">
                                    @foreach ($wave->npc_fleet['units'] as $machineName => $amount)
                                        {{ \OGame\Services\ObjectService::getUnitObjectByMachineName($machineName)->title }}: {{ $fmt($amount) }}@if (!$loop->last), @endif
                                    @endforeach
                                </td>
                                <td class="smallFont">{{ __('t_orion.wave_techs', ['weapon' => $wave->npc_fleet['weapon'], 'shield' => $wave->npc_fleet['shield'], 'armor' => $wave->npc_fleet['armor']]) }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            @endif

            {{-- Send fleet (Reinforce Mission) --}}
            @if ($mission['in_space'])
                <form method="POST" action="{{ route('orion.anomaly.sendfleet') }}" class="orionText" id="orionSendFleet{{ $anomaly->id }}" style="text-align: left;">
                    {{ csrf_field() }}
                    <input type="hidden" name="anomaly_id" value="{{ $anomaly->id }}">
                    @if (count($current_ships) === 0)
                        <span class="smallFont">{{ __('t_orion.no_ships_here') }}</span>
                    @else
                        @foreach ($current_ships as $ship)
                            <label class="smallFont" style="display:inline-block; margin-right: 8px;">
                                {{ $ship['title'] }} ({{ $fmt($ship['amount']) }}):
                                <input type="text" pattern="^[0-9]+$" class="textInput w50 textCenter" name="ships[{{ $ship['machine_name'] }}]" placeholder="0">
                            </label>
                        @endforeach
                        <br>
                        {{ __('t_orion.holding_time') }}:
                        <select name="holding_hours" size="1" style="width: 60px;">
                            @for ($hours = 0; $hours <= $max_holding_hours; $hours++)
                                <option value="{{ $hours }}" {{ $hours === $mission['holding_hours_default'] ? 'selected' : '' }}>{{ $hours }}h</option>
                            @endfor
                        </select>
                        {{ __('t_orion.speed') }}:
                        <select name="speed" size="1" style="width: 60px;">
                            @for ($speed = 10; $speed >= 1; $speed--)
                                <option value="{{ $speed }}">{{ $speed * 10 }}%</option>
                            @endfor
                        </select>
                        <span class="smallFont">{{ $mission['combat'] ? __('t_orion.combat_note') : __('t_orion.cargo_only_note') }}</span>
                        <input class="btn_blue" type="submit" value="{{ __('t_orion.send_fleet') }}">
                    @endif
                </form>
            @endif

            {{-- Incoming Wave and Upcoming Waves --}}
            @foreach ([[__('t_orion.incoming_wave'), $next !== null ? collect([$next]) : collect()], [__('t_orion.upcoming_waves'), $mission['upcoming_waves']]] as [$title, $waveRows])
                @if ($waveRows->isNotEmpty())
                    <div class="orionPanelTitle">{{ $title }}</div>
                    <table class="orionTable">
                        <tr>
                            <th>{{ __('t_orion.arrival') }}</th>
                            <th>{{ __('t_orion.arrival_time') }}</th>
                            <th>{{ __('t_orion.mission') }}</th>
                            <th>{{ __('t_orion.npc') }}</th>
                            <th>{{ __('t_orion.coordinates') }}</th>
                            <th class="textRight">{{ __('t_orion.ships') }}</th>
                            <th>{{ __('t_orion.fleet') }}</th>
                        </tr>
                        @foreach ($waveRows as $wave)
                            <tr data-wave="{{ $wave->wave }}">
                                <td>{{ $countdown($wave->arrives_at - $now) }}</td>
                                <td>{{ $clock($wave->arrives_at) }}</td>
                                <td><img class="missionIcon" src="{{ $missionIcon(3) }}" alt=""></td>
                                <td>{{ __('t_orion.wave_name', ['wave' => $wave->wave]) }}</td>
                                <td><a href="{{ $galaxyLink }}">[{{ $coords }}]</a></td>
                                <td class="textRight tooltip" title="{{ __('t_orion.capacity') }}: {{ $fmt($wave->convoy_capacity) }}">{{ $fmt($wave->convoy_large_cargo) }}</td>
                                <td>&#9664;</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            @endforeach
        </div>
    </div>
@endforeach

<script type="text/javascript">
    $(function () {
        // A card opens with its arrow, with the rewards button and with Reinforce Mission.
        $('#orioncomponent .js_orion_mission_toggle').on('click', function () {
            $(this).closest('.orionMission').toggleClass('expanded');
        });
        $('#orioncomponent .js_orion_mission_expand').on('click', function () {
            $(this).closest('.orionMission').addClass('expanded');
        });
        $('#orioncomponent .js_orion_recall').on('click', function () {
            $.post(@json(route('fleet.dispatch.recallfleet')), {fleet_mission_id: $(this).data('fleet-id'), _token: @json(csrf_token())})
                .always(function () { window.location.reload(); });
        });
    });
</script>
