{{-- Control Centre tab: bonus totals with each planet's part, the current planet's buildings and its building queue. --}}
<style>
    #orioncomponent .ccTiles { display: flex; flex-wrap: wrap; gap: 7px; padding: 6px 10px 10px; }
    #orioncomponent .ccTile .ccIcon { background: #0d1014 url('/img/icons/e38c3b3157594e2be6f1fd7145391a.jpg') no-repeat; background-size: 2000px 3000px; }
    #orioncomponent .ccTile .ccName { position: absolute; top: 0; right: 0; max-width: 74px; padding: 2px 4px; background: rgba(0, 0, 0, .6); border-bottom-left-radius: 5px; color: #fff; font-size: 10px; line-height: 11px; text-align: right; word-wrap: break-word; z-index: 2; }
    #orioncomponent .ccTile .ccLocked { position: absolute; left: 0; right: 0; bottom: 16px; padding: 1px 4px; background: rgba(0, 0, 0, .7); color: #d43635; font-size: 9px; line-height: 10px; z-index: 3; }
    #orioncomponent .ccTile form { margin: 0; }
    #orioncomponent .ccDetailsHost { position: relative; width: 654px; margin: 0 auto 8px; }
    #orioncomponent .ccHeader { display: block; position: relative; width: 654px; height: 250px; background: url('{{ asset('img/headers/controlcenter/controlcenter.jpg') }}') no-repeat; }
    #orioncomponent .ccHeader h2 { position: absolute; left: 134px; right: 12px; top: 4px; margin: 0; padding: 3px 9px; background: linear-gradient(to right, rgba(13, 16, 20, .85), rgba(13, 16, 20, .35)); border-radius: 3px; font: bold 18px/22px Verdana, Arial, Helvetica, sans-serif; color: #fff; }
    #orioncomponent .ccIntroText { padding: 6px 10px; min-height: 30px; background: #0d1014; color: #6f9fc8; font-size: 12px; line-height: 14px; }
    #orioncomponent .ccDetailsHost #technologydetails_wrapper { left: 0; width: 654px; }
    #orioncomponent #technologydetails .sprite.sprite_large { background-image: url('/img/icons/e38c3b3157594e2be6f1fd7145391a.jpg'); background-size: 4000px 6000px; }
    #orioncomponent #technologydetails .sprite.sprite_large.intergalacticRecoveryCentre { background-position: -0px -4480px; }
    #orioncomponent #technologydetails .sprite.sprite_large.lithiumElectrolysisLab { background-position: -200px -4480px; }
    #orioncomponent #technologydetails .sprite.sprite_large.metalRecyclingUnit { background-position: -400px -4480px; }
    #orioncomponent #technologydetails .sprite.sprite_large.crystalFinishingStation { background-position: -600px -4480px; }
    #orioncomponent #technologydetails .sprite.sprite_large.anomalyAnalysisCentre { background-position: -800px -4480px; }
    #orioncomponent #technologydetails .sprite.sprite_large.highPressureDeuteriumTanks { background-position: -1000px -4480px; }
    #orioncomponent #technologydetails .sprite.sprite_large.catalyticConvertor { background-position: -1200px -4480px; }
</style>

{{-- Header with the planet's name; a click on a building tile opens its details panel over it (like live). --}}
<div class="ccDetailsHost">
    <header class="ccHeader" data-anchor="technologyDetails" data-technologydetails-size="large">
        <h2>{{ __('t_orion.cc_title', ['planet' => $current_planet_name]) }}</h2>
    </header>
    <div class="ccIntroText">
        {{ __('t_orion.cc_description') }}
        @if (!$current_planet_is_planet)
            <br><span class="overmark">{{ __('t_orion.control_centre_moon') }}</span>
        @endif
    </div>
    <div id="technologydetails_wrapper">
        <div id="technologydetails_content"></div>
    </div>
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
                <div class="technology ccTile hasDetails tooltipHTML" data-technology="{{ $row['id'] }}" data-status="{{ $ccStatus }}"
                     title="{{ $row['title'] }}|{{ $row['description'] }}<br><br>{{ __('t_orion.control_centre_cost') }}: {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->metal->get()) }} / {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->crystal->get()) }} / {{ \OGame\Facades\AppUtil::formatNumberShort($row['price']->deuterium->get()) }}<br>{{ __('t_orion.control_centre_total') }}: {{ $row['summed_level'] }}">
                    <span class="icon medium ccIcon" style="background-position: -{{ ($row['id'] - 4001) * 100 }}px -2240px;">
                        @if ($ccStatus === 'on')
                            <form method="POST" action="{{ route('orion.controlcentre.build') }}">
                                {{ csrf_field() }}
                                <input type="hidden" name="technologyId" value="{{ $row['id'] }}">
                                <button type="submit" class="upgrade" onclick="event.stopPropagation();" title="{{ __('t_orion.upgrade') }}"></button>
                            </form>
                            @if ($row['multi_affordable'])
                                <form method="POST" action="{{ route('orion.controlcentre.build') }}">
                                    {{ csrf_field() }}
                                    <input type="hidden" name="technologyId" value="{{ $row['id'] }}">
                                    <input type="hidden" name="levels" value="{{ \Modules\Orion\GameConstants\OrionConstants::CONTROL_CENTRE_MULTI_BUILD_LEVELS }}">
                                    <button type="submit" class="buildmulti" onclick="event.stopPropagation();" title="{{ __('t_orion.upgrade') }} +{{ \Modules\Orion\GameConstants\OrionConstants::CONTROL_CENTRE_MULTI_BUILD_LEVELS }}">+{{ \Modules\Orion\GameConstants\OrionConstants::CONTROL_CENTRE_MULTI_BUILD_LEVELS }}</button>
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

<script type="text/javascript">
    var scheduleBuildListEntryUrl = '{{ route('orion.controlcentre.buildrequest') }}';
    var planetMoveInProgress = false;
    var LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN = @json(__('t_ingame.buildings.last_inquiry_error'));
    (function () {
        var technologyDetails = new TechnologyDetails({
            technologyDetailsEndpoint: '{{ route('orion.controlcentre.ajax') }}',
            selectCharacterClassEndpoint: '',
            deselectCharacterClassEndpoint: '',
            loca: {!! json_encode([
                'LOCA_ALL_NOTICE' => __('t_ingame.buildings.loca_notice'),
                'LOCA_ALL_NETWORK_ATTENTION' => __('t_ingame.shared.caution'),
                'locaDemolishStructureQuestion' => __('t_ingame.buildings.loca_demolish'),
                'LOCA_ALL_YES' => __('t_ingame.shared.yes'),
                'LOCA_ALL_NO' => __('t_ingame.shared.no'),
                'LOCA_LIFEFORM_BONUS_CAP_REACHED_WARNING' => __('t_ingame.buildings.loca_lifeform_cap'),
            ]) !!}
        });
        technologyDetails.init();
    })();
</script>
