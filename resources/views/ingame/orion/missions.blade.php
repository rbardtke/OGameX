{{-- Missions tab of the Interstellar Anomaly Scanner page: the player's anomaly missions. --}}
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
        <td class="label">{{ __('t_orion.anomaly_missions') }}</td>
        <td class="textRight" id="orion_mission_slots">{{ $mission_slots_used }} / {{ $mission_slots_max }}</td>
    </tr>
    </tbody>
</table>

@if (count($missions) === 0)
    <table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet">
        <tbody>
        <tr>
            <td class="textCenter">{{ __('t_orion.no_missions') }}</td>
        </tr>
        </tbody>
    </table>
@endif

@foreach ($missions as $mission)
    @php($anomaly = $mission['anomaly'])
    <table cellpadding="0" cellspacing="0" class="list listOfResourceSettingsPerPlanet" data-anomaly-id="{{ $anomaly->id }}">
        <tbody>
        <tr>
            <th colspan="5">
                {{ $anomaly->getTypeName() }} ·
                {{ __('t_orion.level') }} {{ $anomaly->level }} ·
                {{ str_repeat('★', $anomaly->stars) }} ·
                {{ __('t_orion.pve') }} · {{ __('t_orion.delivery') }} ·
                <a href="{{ route('galaxy.index', ['galaxy' => $anomaly->galaxy, 'system' => $anomaly->system, 'position' => $anomaly->position]) }}">[{{ $anomaly->getCoordinate()->asString() }}]</a>
            </th>
        </tr>
        <tr class="alt">
            <td class="label" colspan="2">
                @if ($mission['next_wave'] !== null)
                    {{ __('t_orion.next_wave') }}: {{ \OGame\Facades\AppUtil::formatTimeDuration($mission['next_wave']->arrives_at - $now) }}
                @elseif ($mission['in_space'])
                    {{ __('t_orion.last_wave_running') }}
                @else
                    {{ __('t_orion.rewards_disappear_in', ['time' => \OGame\Facades\AppUtil::formatTimeDuration(max(0, $anomaly->expires_at - $now))]) }}
                @endif
            </td>
            <td class="textRight" colspan="3">
                {{ __('t_orion.claim_cost') }}: {{ \OGame\Facades\AppUtil::formatNumber($anomaly->claim_cost) }}
                ({{ \OGame\Facades\AppUtil::formatNumber($anomaly->getClaimCostPerWave()) }} {{ __('t_orion.per_wave') }})
            </td>
        </tr>
        <tr>
            <td class="label" colspan="5">
                {{ __('t_orion.possible_rewards') }}:
                {{ __('t_orion.metal') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($anomaly->reward_metal) }} ·
                {{ __('t_orion.crystal') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($anomaly->reward_crystal) }} ·
                {{ __('t_orion.deuterium') }} ≈{{ \OGame\Facades\AppUtil::formatNumber($anomaly->reward_deuterium) }}
            </td>
        </tr>
        <tr>
            <th>{{ __('t_orion.wave') }}</th>
            <th>{{ __('t_orion.arrival') }}</th>
            <th>{{ __('t_orion.convoy') }}</th>
            <th>{{ __('t_orion.wave_status') }}</th>
            <th>{{ __('t_orion.wave_rewards') }}</th>
        </tr>
        @foreach ($mission['waves'] as $wave)
            <tr class="{{ $loop->odd ? 'alt' : '' }}" data-wave="{{ $wave->wave }}">
                <td class="textCenter">{{ $wave->wave }} / {{ $anomaly->waves }}</td>
                <td class="textCenter">{{ \Illuminate\Support\Facades\Date::createFromTimestamp($wave->arrives_at)->format('d.m.Y H:i:s') }}</td>
                <td class="textRight">{{ \OGame\Facades\AppUtil::formatNumber($wave->convoy_large_cargo) }} {{ __('t_orion.large_cargos') }}
                    <br><span class="smallFont">{{ __('t_orion.capacity') }}: {{ \OGame\Facades\AppUtil::formatNumber($wave->convoy_capacity) }}</span></td>
                <td class="textCenter">
                    @if (!$wave->processed)
                        {{ __('t_orion.wave_pending') }}
                    @elseif ($wave->collected)
                        {{ __('t_orion.wave_collected') }}
                    @elseif ($wave->paid)
                        <span class="undermark">{{ __('t_orion.wave_earned') }}</span>
                    @elseif ($wave->forfeited)
                        <span class="overmark">{{ __('t_orion.wave_forfeited') }}</span>
                    @else
                        <span class="overmark">{{ __('t_orion.wave_missed') }}</span>
                    @endif
                </td>
                <td class="textRight smallFont">
                    @if ($wave->paid)
                        @if ($wave->metal > 0){{ __('t_orion.metal') }} {{ \OGame\Facades\AppUtil::formatNumber($wave->metal) }}<br>@endif
                        @if ($wave->crystal > 0){{ __('t_orion.crystal') }} {{ \OGame\Facades\AppUtil::formatNumber($wave->crystal) }}<br>@endif
                        @if ($wave->deuterium > 0){{ __('t_orion.deuterium') }} {{ \OGame\Facades\AppUtil::formatNumber($wave->deuterium) }}@endif
                    @endif
                </td>
            </tr>
        @endforeach

        {{-- Collect Rewards --}}
        @if ($mission['collectable_count'] > 0)
            <tr class="alt">
                <td colspan="5">
                    <form method="POST" action="{{ route('orion.anomaly.collect') }}">
                        {{ csrf_field() }}
                        <input type="hidden" name="anomaly_id" value="{{ $anomaly->id }}">
                        {{ __('t_orion.collect_waves') }}:
                        <select name="waves" size="1">
                            @for ($count = $mission['collectable_count']; $count >= 1; $count--)
                                <option value="{{ $count }}">{{ $count }} ({{ __('t_orion.lithium') }} {{ \OGame\Facades\AppUtil::formatNumber($anomaly->getClaimCostPerWave() * $count) }})</option>
                            @endfor
                        </select>
                        · {{ __('t_orion.delivered_to') }}: {{ $mission['receiving']->getPlanetName() }} [{{ $mission['receiving']->getPlanetCoordinates()->asString() }}]
                        <input class="btn_blue" type="submit" value="{{ __('t_orion.collect_rewards') }}">
                    </form>
                </td>
            </tr>
        @endif

        {{-- Send fleet --}}
        @if ($mission['in_space'])
            <tr>
                <td colspan="5">
                    <form method="POST" action="{{ route('orion.anomaly.sendfleet') }}">
                        {{ csrf_field() }}
                        <input type="hidden" name="anomaly_id" value="{{ $anomaly->id }}">
                        @if (count($current_ships) === 0)
                            <span class="smallFont">{{ __('t_orion.no_ships_here') }}</span>
                        @else
                            @foreach ($current_ships as $ship)
                                <label class="smallFont" style="display:inline-block; margin-right: 8px;">
                                    {{ $ship['title'] }} ({{ \OGame\Facades\AppUtil::formatNumber($ship['amount']) }}):
                                    <input type="text" pattern="^[0-9]+$" class="textInput w50 textCenter" name="ships[{{ $ship['machine_name'] }}]" placeholder="0">
                                </label>
                            @endforeach
                            <br>
                            {{ __('t_orion.holding_time') }}:
                            <select name="holding_hours" size="1">
                                @for ($hours = 0; $hours <= $max_holding_hours; $hours++)
                                    <option value="{{ $hours }}" {{ $hours === $mission['holding_hours_default'] ? 'selected' : '' }}>{{ $hours }}h</option>
                                @endfor
                            </select>
                            {{ __('t_orion.speed') }}:
                            <select name="speed" size="1">
                                @for ($speed = 10; $speed >= 1; $speed--)
                                    <option value="{{ $speed }}">{{ $speed * 10 }}%</option>
                                @endfor
                            </select>
                            <span class="smallFont">{{ __('t_orion.cargo_only_note') }}</span>
                            <input class="btn_blue" type="submit" value="{{ __('t_orion.send_fleet') }}">
                        @endif
                    </form>
                </td>
            </tr>
        @endif

        {{-- Remove --}}
        <tr class="alt">
            <td colspan="5" class="textRight">
                <form method="POST" action="{{ route('orion.anomaly.remove') }}" onsubmit="return confirm('{{ __('t_orion.remove_confirm') }}');">
                    {{ csrf_field() }}
                    <input type="hidden" name="anomaly_id" value="{{ $anomaly->id }}">
                    <input class="btn_blue" type="submit" value="{{ __('t_orion.remove') }}">
                </form>
            </td>
        </tr>
        </tbody>
    </table>
@endforeach
