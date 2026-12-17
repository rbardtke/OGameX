{{-- Control Centre tab: bonus totals with each planet's part, the current planet's buildings and its building queue. --}}
<style>
    #orioncomponent .ccTiles { display: flex; flex-wrap: wrap; gap: 7px; padding: 6px 10px 10px; }
    #orioncomponent .ccTile .ccIcon { background: #0d1014 url('/img/icons/e38c3b3157594e2be6f1fd7145391a.jpg') no-repeat; background-size: 2000px 3000px; }
    #orioncomponent .ccTile .ccName { position: absolute; top: 0; right: 0; max-width: 74px; padding: 2px 4px; background: rgba(0, 0, 0, .6); border-bottom-left-radius: 5px; color: #fff; font-size: 10px; line-height: 11px; text-align: right; word-wrap: break-word; z-index: 2; }
    #orioncomponent .ccTile .ccLocked { position: absolute; left: 0; right: 0; bottom: 16px; padding: 1px 4px; background: rgba(0, 0, 0, .7); color: #d43635; font-size: 9px; line-height: 10px; z-index: 3; }
    #orioncomponent .ccTile form { margin: 0; }
</style>

<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading>
            <span></span>
            <span>{{ __('t_orion.cc_title', ['planet' => $current_planet_name]) }}</span>
            <span></span>
        </bonus-item-heading>
        <p class="orionText">{{ __('t_orion.cc_description') }}</p>
        @if (!$current_planet_is_planet)
            <p class="orionText overmark">{{ __('t_orion.control_centre_moon') }}</p>
        @endif
    </bonus-items-holder>
</div>

{{-- Overview: bonus totals, each row opens the planets' parts --}}
<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading class="active orionCollapsible" data-orion-toggle="#orionCcOverview">
            <arrow-icon></arrow-icon>
            <span>{{ __('t_orion.overview') }}</span>
            <span></span>
        </bonus-item-heading>
        <bonus-item-content-holder id="orionCcOverview">
            <div class="columnHeader" style="display: flex; justify-content: flex-end; padding: 2px 4px;"><span>{{ __('t_orion.total') }}</span></div>
            @foreach ($control_centre_overview as $index => $bonus)
                <inner-bonus-item-heading class="orionCollapsible" data-orion-toggle="#orionCcPlanets{{ $index }}">
                    <arrow-icon></arrow-icon>
                    <span>{{ $bonus['label'] }}</span>
                    <span class="subCategoryBonus">{{ \OGame\Facades\AppUtil::formatPercentTruncated($bonus['total']) }}</span>
                </inner-bonus-item-heading>
                <div id="orionCcPlanets{{ $index }}" style="display: none; padding: 2px 8px 6px 30px;">
                    <table class="orionTable">
                        @foreach ($bonus['planets'] as $planet)
                            <tr>
                                <td>{{ $planet['name'] }} <span style="color: #6f9fc8;">[{{ $planet['coordinates'] }}]</span></td>
                                <td class="textRight">{{ \OGame\Facades\AppUtil::formatPercentTruncated($planet['value']) }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
        </bonus-item-content-holder>
    </bonus-items-holder>
</div>

{{-- Control Centre buildings of the current planet --}}
<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading>
            <span></span>
            <span>{{ __('t_orion.cc_buildings') }}</span>
            <span></span>
        </bonus-item-heading>
        <div class="ccTiles">
            @foreach ($control_centre_rows as $row)
                @php($ccStatus = !$row['unlocked'] ? 'off' : ($row['can_build'] && $row['affordable'] ? 'on' : 'disabled'))
                <div class="technology ccTile tooltipHTML" data-technology="{{ $row['id'] }}" data-status="{{ $ccStatus }}"
                     title="{{ $row['title'] }}|{{ $row['description'] }}<br><br>{{ __('t_orion.control_centre_cost') }}: {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->metal->get()) }} / {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->crystal->get()) }} / {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->deuterium->get()) }}<br>{{ __('t_orion.control_centre_total') }}: {{ $row['summed_level'] }}">
                    <span class="icon medium ccIcon" style="background-position: -{{ ($row['id'] - 4001) * 100 }}px -2240px;">
                        @if ($ccStatus === 'on')
                            <form method="POST" action="{{ route('orion.controlcentre.build') }}">
                                {{ csrf_field() }}
                                <input type="hidden" name="technologyId" value="{{ $row['id'] }}">
                                <button type="submit" class="upgrade" title="{{ __('t_orion.upgrade') }}"></button>
                            </form>
                            @if ($row['multi_affordable'])
                                <form method="POST" action="{{ route('orion.controlcentre.build') }}">
                                    {{ csrf_field() }}
                                    <input type="hidden" name="technologyId" value="{{ $row['id'] }}">
                                    <input type="hidden" name="levels" value="{{ \OGame\GameConstants\OrionConstants::CONTROL_CENTRE_MULTI_BUILD_LEVELS }}">
                                    <button type="submit" class="buildmulti" title="{{ __('t_orion.upgrade') }} +{{ \OGame\GameConstants\OrionConstants::CONTROL_CENTRE_MULTI_BUILD_LEVELS }}">+{{ \OGame\GameConstants\OrionConstants::CONTROL_CENTRE_MULTI_BUILD_LEVELS }}</button>
                                </form>
                            @endif
                        @endif
                        <span class="ccName">{{ $row['title'] }}</span>
                        @if (!$row['unlocked'])
                            <span class="ccLocked">{{ __('t_orion.control_centre_unlock', ['level' => $row['unlock_level']]) }}</span>
                        @endif
                        <span class="level">{{ $row['level'] }}</span>
                    </span>
                </div>
            @endforeach
        </div>
    </bonus-items-holder>
</div>

{{-- The planet's building queue --}}
<div class="content-box-s" style="margin: 0 5px 10px;">
    <div class="header"><h3>{{ __('t_orion.buildings') }}</h3></div>
    <div class="content">
        @include ('ingame.shared.buildqueue.building-active', ['build_active' => $build_active])
        @include ('ingame.shared.buildqueue.building-queue', ['build_queue' => $build_queue])
    </div>
    <div class="footer"></div>
</div>
