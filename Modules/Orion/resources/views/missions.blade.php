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
    /* Journey strip in the Fleet movement layout: starfield track (live image), planet/anomaly/wave at the
       stops, fleet arrows placed by flight progress, countdown + clock + mission at the sides. */
    #orioncomponent .orionJourney { position: relative; height: 92px; font: normal 10px Verdana, Arial, Helvetica, sans-serif; color: #7c8e9a; }
    #orioncomponent .orionJourney .side { position: absolute; top: 4px; width: 112px; line-height: 15px; white-space: nowrap; overflow: hidden; }
    #orioncomponent .orionJourney .side.left { left: 0; }
    #orioncomponent .orionJourney .side.right { right: 0; text-align: right; }
    #orioncomponent .orionJourney .side .timer { color: #fff; font-size: 11px; }
    #orioncomponent .orionJourney .side .mission { font-weight: bold; }
    #orioncomponent .orionJourney .friendly { color: #9c0; }
    #orioncomponent .orionJourney .hostile { color: #d43635; }
    #orioncomponent .orionJourney .starStreak { position: absolute; left: 116px; top: 4px; width: 408px; height: 42px; border: 1px solid #000;
        background: url("/img/icons/6006050db8c19f1d3734c7f1ee4c89.gif") 0 0 no-repeat; }
    #orioncomponent .orionJourney .starStreak .stop { position: absolute; top: 5px; width: 30px; height: 30px; }
    #orioncomponent .orionJourney .starStreak .stop.origin { left: 12px; }
    #orioncomponent .orionJourney .starStreak .stop.anomaly { left: 189px; border-radius: 50%; background: radial-gradient(circle, #ffcf6b 0%, #e06d00 45%, #3a1a00 75%); }
    #orioncomponent .orionJourney .starStreak .stop.wave { left: 366px; }
    #orioncomponent .orionJourney .starStreak .route { position: absolute; top: 12px; height: 16px; width: 145px; }
    #orioncomponent .orionJourney .starStreak .route.fleet { left: 42px; }
    #orioncomponent .orionJourney .starStreak .route.wave { left: 219px; }
    #orioncomponent .orionJourney .starStreak .route .fleet_icon_forward_end { margin-left: 129px; }
    #orioncomponent .orionJourney .label { position: absolute; top: 50px; width: 120px; margin-left: -60px; text-align: center; line-height: 13px; color: #fff; font-size: 10px; }
    #orioncomponent .orionJourney .label .coords { color: #6f9fc8; }
    #orioncomponent .orionJourney .label .timer { color: #9c0; font-weight: bold; }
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
        @include('orion::partials.lithium-line')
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
            @if ($mission['combat'])
                <span class="orionBadge pvp">{{ __('t_orion.combat') }}</span>
            @else
                <span class="orionBadge delivery">{{ __('t_orion.delivery') }}</span>
            @endif
            <span class="stars" style="color: #e5a300;">{{ str_repeat('★', $anomaly->stars) }}</span>
            <arrow-icon class="toggle js_orion_mission_toggle"></arrow-icon>
        </div>

        {{-- Journey strip in the Fleet movement layout: own planet or moon → anomaly (the fleet arrow placed by its
             flight progress), anomaly ← next wave (the wave arrow placed by how close the wave is). The fleet's
             countdown and clock are on the left, the next wave's on the right, the anomaly's removal (its last
             wave, as live) under it. Every countdown ticks; when one runs out the card is reloaded. --}}
        @php
            $journeyFleet = null;
            foreach ($mission['fleets'] as $fleet) {
                // The fleet on its way out first, then the one holding, then one coming home.
                $rank = !$fleet['returning'] ? ($fleet['physical_arrival'] > $now ? 0 : 1) : 2;
                if ($journeyFleet === null || $rank < $journeyFleet['rank']) {
                    $journeyFleet = $fleet + ['rank' => $rank];
                }
            }
            $fleetTarget = null;
            if ($journeyFleet !== null) {
                $fleetTarget = $journeyFleet['rank'] === 1 ? $journeyFleet['arrival'] : $journeyFleet['physical_arrival'];
            }
            $previousWaveAt = $anomaly->started_at;
            if ($next !== null) {
                foreach ($mission['waves'] as $wave) {
                    if ($wave->wave === $next->wave - 1) {
                        $previousWaveAt = $wave->arrives_at;
                    }
                }
            }
            $timerId = 'orion_' . $anomaly->id;
        @endphp
        {{-- Hover tooltips of the strip's arrows, in the Fleet movement layout: the player's fleet and the next wave. --}}
        @if ($journeyFleet !== null)
            <div style="display:none;" id="{{ $timerId }}_fleetTip">
                <div class="htmlTooltip">
                    <h1>{{ __('t_ingame.fleet.fleet_details') }}:</h1>
                    <div class="splitLine"></div>
                    <table cellpadding="0" cellspacing="0" class="fleetinfo">
                        <tr><th colspan="2">{{ __('t_ingame.fleet.ships') }}:</th></tr>
                        @foreach ($journeyFleet['units']->units as $unit)
                            <tr><td>{{ $unit->unitObject->title }}:</td><td class="value">{{ $fmt($unit->amount) }}</td></tr>
                        @endforeach
                    </table>
                </div>
            </div>
        @endif
        @if ($next !== null)
            @include('orion::partials.wave-tooltip', ['wave' => $next, 'tooltipId' => $timerId . '_waveTip'])
        @endif
        <div class="orionJourney">
            <div class="side left">
                @if ($journeyFleet !== null)
                    <div class="timer js_orion_countdown" id="{{ $timerId }}_fleet" data-seconds="{{ max(0, $fleetTarget - $now) }}" data-reload="1">{{ $countdown($fleetTarget - $now) }}</div>
                    <div>{{ $clock($fleetTarget) }} {{ __('t_ingame.fleet.clock') }}</div>
                    <div class="mission friendly">{{ __('t_orion.mission_anomaly_encounter') }}{{ $journeyFleet['returning'] ? ' (R)' : '' }}</div>
                @endif
            </div>
            <div class="starStreak">
                @if ($origin !== null)
                    <img class="stop origin" src="{{ $origin->isMoon() ? asset('img/moons/big/' . $origin->getPlanetImageType() . '.gif') : $planetImage($origin) }}" width="30" height="30" alt="">
                @endif
                <div class="route fleet">
                    @if ($journeyFleet !== null)
                        @if ($journeyFleet['returning'])
                            <span class="fleet_icon_reverse tooltipRel tooltipClose" rel="{{ $timerId }}_fleetTip" id="{{ $timerId }}_fleetArrow" data-seconds="{{ max(0, $journeyFleet['arrival'] - $now) }}" data-duration="{{ max(1, $journeyFleet['arrival'] - $journeyFleet['departure']) }}" data-return="1"></span>
                        @elseif ($journeyFleet['rank'] === 1)
                            <span class="fleet_icon_forward_end tooltipRel tooltipClose" rel="{{ $timerId }}_fleetTip"></span>
                        @else
                            <span class="fleet_icon_forward tooltipRel tooltipClose" rel="{{ $timerId }}_fleetTip" id="{{ $timerId }}_fleetArrow" data-seconds="{{ max(0, $journeyFleet['physical_arrival'] - $now) }}" data-duration="{{ max(1, $journeyFleet['physical_arrival'] - $journeyFleet['departure']) }}" data-return="0"></span>
                        @endif
                    @endif
                </div>
                <a class="stop anomaly" href="{{ $galaxyLink }}" title="{{ $anomaly->getTypeName() }} [{{ $coords }}]"></a>
                <div class="route wave">
                    @if ($next !== null)
                        <span class="fleet_icon_reverse tooltipRel tooltipClose" rel="{{ $timerId }}_waveTip" id="{{ $timerId }}_waveArrow" data-seconds="{{ max(0, $next->arrives_at - $now) }}" data-duration="{{ max(1, $next->arrives_at - $previousWaveAt) }}" data-return="1"></span>
                    @endif
                </div>
                <img class="stop wave" src="/img/icons/449345bf70822be196b2bff6fc4763.gif" width="30" height="30" alt="">
            </div>
            <div class="side right">
                @if ($next !== null)
                    <div class="timer js_orion_countdown" id="{{ $timerId }}_wave" data-seconds="{{ max(0, $next->arrives_at - $now) }}" data-reload="1">{{ $countdown($next->arrives_at - $now) }}</div>
                    <div>{{ $clock($next->arrives_at) }} {{ __('t_ingame.fleet.clock') }}</div>
                    <div class="mission hostile">{{ __('t_orion.wave_name', ['wave' => $next->wave]) }}</div>
                @endif
            </div>

            <div class="label" style="left: {{ 116 + 27 }}px;">
                @if ($origin !== null)
                    <div>{{ $origin->getPlanetName() }}</div>
                    <div class="coords">{{ $origin->getPlanetCoordinates()->asString() }}</div>
                @endif
            </div>
            <div class="label" style="left: {{ 116 + 204 }}px;">
                <div class="timer js_orion_countdown" id="{{ $timerId }}_remove" data-seconds="{{ max(0, $anomaly->last_wave_at - $now) }}" data-reload="1">{{ $countdown($anomaly->last_wave_at - $now) }}</div>
                <div>{{ $anomaly->getTypeName() }}</div>
                <div class="coords"><a href="{{ $galaxyLink }}">{{ $coords }}</a></div>
            </div>
            <div class="label" style="left: {{ 116 + 381 }}px;">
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
                <a href="javascript:void(0);" class="btn_blue js_orion_collect" data-anomaly-id="{{ $anomaly->id }}">{{ __('t_orion.rewards_available', ['count' => $mission['collectable_count']]) }}</a>
            @else
                <span class="btn_blue" style="opacity: 0.5; cursor: default;">{{ __('t_orion.no_rewards_available') }}</span>
            @endif
            @if ($mission['in_space'] && $mission['holds'])
                <a href="{{ route('fleet.index', ['galaxy' => $anomaly->galaxy, 'system' => $anomaly->system, 'position' => $anomaly->position, 'type' => \OGame\Models\Enums\PlanetType::DeepSpace->value, 'mission' => \Modules\Orion\GameConstants\OrionConstants::MISSION_ANOMALY_ENCOUNTER]) }}" class="btn_blue" style="background: #2dad40; color: #fff;">{{ __('t_orion.reinforce_mission') }}</a>
            @endif
        </div>

        @if (!$mission['holds'] && $mission['in_space'])
            {{-- PvP: another player wiped out the holding fleets and holds the remaining waves. --}}
            <div class="orionText" style="color: #d43635;">{{ __('t_orion.taken_over_by', ['name' => $mission['holder_name']]) }}</div>
        @endif
        @foreach ($mission['attacks'] as $attack)
            {{-- PvP: an attack on the holding fleets shows here only (live: no red alarm). --}}
            <div class="orionText" style="color: #d43635;">
                {{ __('t_orion.attack_incoming', ['name' => $attack['attacker'], 'coordinates' => $attack['origin']]) }}
                <span class="js_orion_countdown" id="{{ $timerId }}_attack{{ $loop->index }}" data-seconds="{{ max(0, $attack['arrival'] - $now) }}" data-reload="1">{{ $countdown($attack['arrival'] - $now) }}</span>
                ({{ $clock($attack['arrival']) }} {{ __('t_ingame.fleet.clock') }})
            </div>
        @endforeach

        <div class="orionMissionDetails">
            {{-- Missions --}}
            <div class="orionPanelTitle">{{ __('t_orion.missions_title') }}</div>
            <div class="orionCells">
                <div><div class="label">{{ __('t_orion.next_wave') }}</div><div class="value js_orion_countdown" id="{{ $timerId }}_cellWave" data-seconds="{{ $next !== null ? max(0, $next->arrives_at - $now) : 0 }}">{{ $next !== null ? $countdown($next->arrives_at - $now) : '-' }}</div></div>
                <div><div class="label">{{ __('t_orion.remove') }}</div><div class="value js_orion_countdown" id="{{ $timerId }}_cellRemove" data-seconds="{{ max(0, $anomaly->last_wave_at - $now) }}">{{ $countdown($anomaly->last_wave_at - $now) }}</div></div>
                <div><div class="label">{{ __('t_orion.reward_costs') }}</div><div class="value">{{ \OGame\Facades\AppUtil::formatNumberLong($anomaly->claim_cost) }}@if ($mission['msu_per_lithium'] !== null)<br><span class="tooltip js_msu_per_lithium" title="{{ __('t_orion.msu_per_lithium_tooltip') }}" style="color: #9c0;">{{ __('t_orion.msu_per_lithium') }} {{ number_format($mission['msu_per_lithium'], 2) }}</span>@endif</div></div>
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
                        @if ($mission['lifeform'] !== null)
                            &nbsp; {{ __('t_orion.lifeform_experience_range', ['min' => $fmt($mission['lifeform']['xp']['min']), 'max' => $fmt($mission['lifeform']['xp']['max'])]) }}
                            @if ($mission['lifeform']['artefacts'] !== null) &nbsp; {{ __('t_orion.artefacts_range', ['min' => $fmt($mission['lifeform']['artefacts']['min']), 'max' => $fmt($mission['lifeform']['artefacts']['max'])]) }}@endif
                        @endif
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
                                    @if ($wave->reward_lifeform_xp > 0){{ __('t_orion.lifeform_experience') }} {{ $fmt($wave->reward_lifeform_xp) }} @endif
                                    @if ($wave->reward_artefacts > 0){{ __('t_orion.artefacts') }} {{ $fmt($wave->reward_artefacts) }}@endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif
            @if ($mission['collectable_count'] > 0)
                @php
                    // The collect dialog: what the first n waves still to collect pay, in wave order, and their cost.
                    $collectWaves = [];
                    foreach ($mission['collectable'] as $wave) {
                        $ships = [];
                        foreach ($wave->reward_ships ?? [] as $machineName => $amount) {
                            $ships[\OGame\Services\ObjectService::getUnitObjectByMachineName($machineName)->title] = (int)$amount;
                        }
                        if ($wave->reward_lifeform_xp > 0) {
                            $ships[__('t_orion.lifeform_experience')] = (int)$wave->reward_lifeform_xp;
                        }
                        if ($wave->reward_artefacts > 0) {
                            $ships[__('t_orion.artefacts')] = (int)$wave->reward_artefacts;
                        }
                        $collectWaves[] = ['metal' => (int)$wave->metal, 'crystal' => (int)$wave->crystal, 'deuterium' => (int)$wave->deuterium, 'ships' => $ships];
                    }
                    $collectData = [
                        'waves' => array_slice($collectWaves, 0, $mission['collectable_count']),
                        'cost_per_wave' => $anomaly->getClaimCostPerWave(),
                        'delivered_to' => $mission['receiving']->getPlanetName() . ' [' . $mission['receiving']->getPlanetCoordinates()->asString() . ']',
                    ];
                @endphp
                <script type="application/json" id="orionCollectData{{ $anomaly->id }}">@json($collectData)</script>
                <form method="POST" action="{{ route('orion.anomaly.collect') }}" class="orionText" id="orionCollectForm{{ $anomaly->id }}">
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
                        <td class="undermark js_orion_countdown" id="{{ $timerId }}_f{{ $fleet['id'] }}" data-seconds="{{ max(0, $fleet['arrival'] - $now) }}">{{ $countdown($fleet['arrival'] - $now) }}</td>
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
                        <td class="undermark js_orion_countdown" id="{{ $timerId }}_fw" data-seconds="{{ max(0, $next->arrives_at - $now) }}">{{ $countdown($next->arrives_at - $now) }}</td>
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
                                @if ($wave->npc_fleet !== null)
                                    <td class="textRight">{{ $fmt(array_sum($wave->npc_fleet['units'])) }}</td>
                                @else
                                    <td class="textRight tooltip" title="{{ __('t_orion.capacity') }}: {{ $fmt($wave->convoy_capacity) }}">{{ $fmt($wave->convoy_large_cargo) }}</td>
                                @endif
                                <td>
                                    <span class="tooltipRel tooltipClose" rel="{{ $timerId }}_wt{{ $wave->wave }}" style="cursor: pointer;">&#9664;</span>
                                    @include('orion::partials.wave-tooltip', ['wave' => $wave, 'tooltipId' => $timerId . '_wt' . $wave->wave])
                                </td>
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
        // Open cards stay open across the reloads below.
        var openKey = 'orion_open_missions';
        var open = [];
        try { open = JSON.parse(sessionStorage.getItem(openKey) || '[]'); } catch (e) { open = []; }
        $('#orioncomponent .orionMission').each(function () {
            if (open.indexOf(String($(this).data('anomaly-id'))) !== -1) {
                $(this).addClass('expanded');
            }
        });
        function rememberOpen() {
            var ids = $('#orioncomponent .orionMission.expanded').map(function () { return String($(this).data('anomaly-id')); }).get();
            try { sessionStorage.setItem(openKey, JSON.stringify(ids)); } catch (e) {}
        }

        // A card opens with its arrow and with the rewards button; Reinforce Mission opens the fleet page.
        $('#orioncomponent .js_orion_mission_toggle').on('click', function () {
            $(this).closest('.orionMission').toggleClass('expanded');
            rememberOpen();
        });
        $('#orioncomponent .js_orion_mission_expand').on('click', function () {
            $(this).closest('.orionMission').addClass('expanded');
            rememberOpen();
        });

        // Collecting opens a dialog: how many waves, what they bring, where to and the Lithium they cost.
        @php
            $collectLoca = [
                'title' => __('t_orion.collect_rewards'),
                'waves' => __('t_orion.collect_waves'),
                'receive' => __('t_orion.you_receive'),
                'deliveredTo' => __('t_orion.delivered_to'),
                'totalCost' => __('t_orion.total_cost'),
                'lithium' => __('t_orion.lithium'),
                'metal' => __('t_orion.metal'),
                'crystal' => __('t_orion.crystal'),
                'deuterium' => __('t_orion.deuterium'),
                'cancel' => __('t_orion.cancel'),
            ];
        @endphp
        var collectLoca = @json($collectLoca);
        function collectSummary(data, count) {
            var total = {metal: 0, crystal: 0, deuterium: 0}, ships = {};
            data.waves.slice(0, count).forEach(function (wave) {
                total.metal += wave.metal; total.crystal += wave.crystal; total.deuterium += wave.deuterium;
                $.each(wave.ships, function (title, amount) { ships[title] = (ships[title] || 0) + amount; });
            });
            var rows = [];
            $.each(['metal', 'crystal', 'deuterium'], function (i, key) {
                if (total[key] > 0) { rows.push('<tr><td>' + collectLoca[key] + ':</td><td class="textRight">' + tsdpkt(total[key]) + '</td></tr>'); }
            });
            $.each(ships, function (title, amount) {
                rows.push('<tr><td>' + $('<span>').text(title).html() + ':</td><td class="textRight">' + tsdpkt(amount) + '</td></tr>');
            });
            return '<table style="width: 100%;">' + rows.join('') + '</table>'
                + '<p>' + collectLoca.deliveredTo + ': ' + $('<span>').text(data.delivered_to).html() + '</p>'
                + '<p><strong>' + collectLoca.totalCost + ': ' + tsdpkt(data.cost_per_wave * count) + ' ' + collectLoca.lithium + '</strong></p>';
        }
        $('#orioncomponent .js_orion_collect').on('click', function () {
            var id = $(this).data('anomaly-id');
            var data = JSON.parse($('#orionCollectData' + id).text());
            var count = data.waves.length;
            var options = '';
            for (var n = data.waves.length; n >= 1; n--) { options += '<option value="' + n + '">' + n + '</option>'; }
            var content = '<div id="orionCollectDialog">' + collectLoca.waves + ': <select id="orionCollectCount">' + options + '</select>'
                + '<p>' + collectLoca.receive + ':</p><div id="orionCollectSummary">' + collectSummary(data, count) + '</div></div>';
            errorBoxDecision(collectLoca.title, content, collectLoca.title, collectLoca.cancel, function () {
                var form = $('#orionCollectForm' + id);
                form.find('select[name=waves]').val(String(count));
                form.submit();
            });
            $(document).off('change.orionCollect').on('change.orionCollect', '#orionCollectCount', function () {
                count = parseInt($(this).val(), 10);
                $('#orionCollectSummary').html(collectSummary(data, count));
            });
        });

        // Countdowns tick like on the Fleet movement page; when a fleet or wave arrives or the anomaly is
        // removed, the tab is reloaded (as the Fleet movement page does), so the card moves on.
        var reloading = false;
        function reloadMissions() {
            if (reloading) { return; }
            reloading = true;
            // A moment later, so the server's clock has passed the arrival too.
            setTimeout(function () { window.location.href = @json(route('orion.index', ['tab' => 'missions'])); }, 1500);
        }
        $('#orioncomponent .js_orion_countdown').each(function () {
            var seconds = parseInt($(this).data('seconds'), 10);
            if (seconds > 0) {
                new simpleCountdown(this, seconds, $(this).data('reload') ? reloadMissions : null);
            }
        });
        // The fleet and wave arrows move along the track by flight progress (145 px route, 16 px arrow).
        $('#orioncomponent .orionJourney [data-duration]').each(function () {
            var seconds = parseInt($(this).data('seconds'), 10);
            if (seconds > 0) {
                new movementImageCountdown(this, seconds, parseInt($(this).data('duration'), 10), parseInt($(this).data('return'), 10), 0, 129);
            }
        });
        $('#orioncomponent .js_orion_recall').on('click', function () {
            $.post(@json(route('fleet.dispatch.recallfleet')), {fleet_mission_id: $(this).data('fleet-id'), _token: @json(csrf_token())})
                .always(function () { window.location.reload(); });
        });
    });
</script>
