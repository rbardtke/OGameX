{{-- Control Centre tab: bonus totals with each planet's part, the current planet's buildings and its building queue. --}}
<style>
    #orioncomponent .ccTiles { display: flex; flex-wrap: wrap; gap: 8px; padding: 6px 4px 10px; }
    #orioncomponent .ccTile { width: 100px; height: 100px; position: relative; background: #12171c url('/img/icons/e38c3b3157594e2be6f1fd7145391a.jpg') no-repeat; border-radius: 4px; box-sizing: border-box; padding: 4px; text-align: right; text-shadow: 1px 1px 1px #000, -1px -1px 1px #000; }
    #orioncomponent .ccTile .name { display: block; padding-left: 26px; font-size: 10px; color: #fff; line-height: 11px; word-wrap: break-word; }
    #orioncomponent .ccTile .level { background: rgba(0, 0, 0, .6); padding: 0 3px; border-radius: 2px; }
    #orioncomponent .ccTile .level { position: absolute; right: 5px; bottom: 4px; font-size: 13px; color: #e5a300; }
    #orioncomponent .ccTile .ccUpgrade { position: absolute; left: 4px; top: 4px; }
    #orioncomponent .ccTile .ccLocked { position: absolute; left: 4px; bottom: 4px; right: 30px; text-align: left; font-size: 9px; color: #d43635; line-height: 10px; }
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
                <div class="ccTile tooltipHTML" data-technology="{{ $row['id'] }}"
                     style="background-position: -{{ ($row['id'] - 4001) * 100 }}px -{{ $row['unlocked'] ? 4680 : 4880 }}px;"
                     title="{{ $row['title'] }}|{{ $row['description'] }}<br><br>{{ __('t_orion.control_centre_cost') }}: {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->metal->get()) }} / {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->crystal->get()) }} / {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->deuterium->get()) }}<br>{{ __('t_orion.control_centre_total') }}: {{ $row['summed_level'] }}">
                    <span class="name">{{ $row['title'] }}</span>
                    @if (!$row['unlocked'])
                        <span class="ccLocked">{{ __('t_orion.control_centre_unlock', ['level' => $row['unlock_level']]) }}</span>
                    @elseif ($row['can_build'])
                        <form method="POST" action="{{ route('orion.controlcentre.build') }}" class="ccUpgrade">
                            {{ csrf_field() }}
                            <input type="hidden" name="technologyId" value="{{ $row['id'] }}">
                            <button type="submit" class="orionPlus" title="{{ __('t_orion.upgrade') }}">+</button>
                        </form>
                    @endif
                    <span class="level">{{ $row['level'] }}</span>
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
