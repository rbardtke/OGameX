{{-- ACS battle: every fleet of one side with its owner, origin, own weapons / shields / armour and its ships
     before -> after the battle (live lists each fleet of an ACS attack or ACS defend separately). --}}
@if (count($fleets) > 1)
    <div class="section_title">
        <div class="c-left"></div>
        <div class="c-right"></div>
        <span class="title_txt textCenter"><span>{{ __('t_ingame.messages.battle_fleets') }}</span></span>
    </div>
    <ul class="acs_fleet_list" style="list-style: none; margin: 4px 6px; padding: 0;">
        @foreach ($fleets as $fleet)
            <li style="margin-bottom: 6px; padding: 4px 6px; border: 1px solid #1e2a33; background: rgba(13, 16, 20, 0.6);">
                <div style="color: #6f9fc8;">
                    {{ $fleet['name'] }}
                    @if ($fleet['coordinates'] !== null)
                        {{ __('t_ingame.messages.battle_player_from') }} [{{ $fleet['coordinates'] }}]@if ($fleet['moon']) ({{ __('t_ingame.messages.battle_moon') }})@endif
                    @endif
                </div>
                <div style="font-size: 10px;">
                    {{ __('t_ingame.messages.battle_weapons') }}: {{ $fleet['weapons'] }}% &middot;
                    {{ __('t_ingame.messages.battle_shields') }}: {{ $fleet['shields'] }}% &middot;
                    {{ __('t_ingame.messages.battle_armour') }}: {{ $fleet['armor'] }}%
                </div>
                <div style="font-size: 10px;">
                    @foreach ($fleet['ships'] as $ship)
                        <span style="white-space: nowrap;">{{ $ship['title'] }}: {{ \OGame\Facades\AppUtil::formatNumber($ship['start']) }} &rarr; <span class="{{ $ship['end'] < $ship['start'] ? 'overmark' : '' }}">{{ \OGame\Facades\AppUtil::formatNumber($ship['end']) }}</span></span>@if (!$loop->last), @endif
                    @endforeach
                </div>
            </li>
        @endforeach
    </ul>
    <br class="clearfloat">
@endif
