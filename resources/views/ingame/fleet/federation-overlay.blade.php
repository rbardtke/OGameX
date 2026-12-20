<div id="FederationLayer">
<div id="sftcontainer">
    <!--<br class="clearfloat" />-->
    <div id="changefleetname">
        <form action="{{ route('fleet.union.create') }}" id="unionform" name="unionform" onsubmit="submit_unionform(); return false;">
            <input type="hidden" name="fleetID" value="{{ $fleetMissionId ?? '' }}">
            <input type="hidden" name="targetID" value="">
            <input type="hidden" name="unionID" value="">
            <input type="hidden" id="unionUsers" name="unionUsers" value="">
            <input type="hidden" name="_token" value="{{ csrf_token() }}">
        <div class="wrap">
            <div class="col textCenter">
                <a id="switch" href="javascript:void(0);" class="textBeefy">{{ __('t_ingame.fleet.search_user') }}</a>
            </div>
            <div class="col">
                <span class="textBeefy">{{ __('t_ingame.fleet.union_name') }}</span>
                <input class="textInput fix" id="groupNameInput" type="text" value="{{ $unionName ?? '' }}" name="groupname">
            </div>
            <br class="clearfloat">
        </div>
        <div class="wrap" style="position:relative">
            <div class="wrapInner">
                {{-- Live: two tabs, the buddy list and the alliance's members, each with an online dot. A player on
                     both lists has one entry, shown on both tabs. --}}
                <div class="federationTabs">
                    <a href="javascript:void(0);" class="federationTab active" data-list="buddy">{{ __('t_ingame.fleet.buddy_list') }}</a>
                    <a href="javascript:void(0);" class="federationTab" data-list="alliance">{{ __('t_ingame.fleet.alliance') }}</a>
                </div>
                @php
                    $candidates = [];
                    foreach ($buddyCandidates as $row) {
                        $candidates[$row['name']] = ['online' => $row['online'], 'lists' => ['buddy']];
                    }
                    foreach ($allianceCandidates as $row) {
                        $candidates[$row['name']] ??= ['online' => $row['online'], 'lists' => []];
                        $candidates[$row['name']]['lists'][] = 'alliance';
                    }
                    ksort($candidates, SORT_NATURAL | SORT_FLAG_CASE);
                @endphp
                    <ul size="7" id="buddyselect" class="ui-selectable">
                        @foreach ($candidates as $name => $candidate)
                            <li ref="{{ $name }}" class="ui-selectee" data-lists="{{ implode(' ', $candidate['lists']) }}"><span class="federationDot {{ $candidate['online'] ? 'online' : 'offline' }}"></span>{{ $name }}</li>
                        @endforeach
                        <li class="empty federationEmpty" data-lists="buddy">{{ __('t_ingame.fleet.buddy_list_empty') }}</li>
                        <li class="empty federationEmpty" data-lists="alliance">{{ __('t_ingame.fleet.alliance_list_empty') }}</li>
                    </ul>
                </div>
                <div class="buttonWrap">
                        <input type="button" onclick="addUserToUnion(); return false" class="btn_blue" value="{{ __('t_ingame.fleet.invite') }} &gt;&gt;">
                        <input type="button" onclick="removeUserFromUnion(); return false" class="btn_blue" value="&lt;&lt; {{ __('t_ingame.fleet.kick') }}">
                </div>
                <div class="wrapInner">
                    <div class="textBeefy">{{ __('t_ingame.fleet.union_user') }}: ({{ 1 + count($unionMembers) }}/{{ $maxPlayers }})</div>
                    <ul size="7" id="participantselect" class="ui-selectable">
                        <li ref="current" class="undermark"><span class="federationDot online"></span>{{ $playerName }}</li>
                        @foreach ($unionMembers as $memberName)
                            <li ref="{{ $memberName }}" class="undermark"><span class="federationDot {{ ($unionMembersOnline[$memberName] ?? false) ? 'online' : 'offline' }}"></span>{{ $memberName }}</li>
                        @endforeach
                    </ul>
                </div><!-- float1 -->
                   <br class="clearfloat">
            </div>
            <input type="submit" id="fleetOK" class="btn_blue float_right buttonOK" value="{{ __('t_ingame.fleet.ok') }}">
        </form>
        <form action="#" name="unionUserSearch" id="unionUserSearch" onsubmit="submit_unionUserSearch(); return false;">
            <div id="searchFed">
                <div id="honorWarning">
                    {{ __('t_ingame.fleet.desc_acs_attack') }}
                </div>
                <div class="wrap" style="display:none;">
                    <span class="textBeefy">{{ __('t_ingame.fleet.search_user') }}:</span>
                    <input class="textInput fix" type="text" name="addtogroup">
                    <input type="submit" class="btn_blue" value="{{ __('t_ingame.fleet.search') }}">
                    </div>
            </div><!-- float2 -->
        </form>
        <br class="clearfloat">
    </div><!-- changefleetname -->
</div><!-- sftcontainer -->
</div>
<script type="text/javascript">
function submit_unionUserSearch(){ajaxFormSubmit('unionUserSearch','{{ route('fleet.federation.search') }}',unionUser,{_token: '{{ csrf_token() }}'});}

$(function () {
    initFederationLayer();

    // Buddy list / Alliance tabs: show the entries of the chosen list (an entry moved back by "Kick" follows the
    // tab too), with the list's "empty" line when it has none.
    var federationList = 'buddy';
    function showFederationList() {
        var shown = 0;
        $('#buddyselect li').not('.federationEmpty').each(function () {
            var on = (' ' + ($(this).data('lists') || '') + ' ').indexOf(' ' + federationList + ' ') !== -1;
            $(this).toggle(on);
            shown += on ? 1 : 0;
        });
        $('#buddyselect li.federationEmpty').each(function () {
            $(this).toggle(shown === 0 && $(this).data('lists') === federationList);
        });
        $('.federationTab').removeClass('active').filter('[data-list="' + federationList + '"]').addClass('active');
    }
    $('#FederationLayer').on('click', '.federationTab', function () {
        federationList = $(this).data('list');
        showFederationList();
    });
    $('#FederationLayer').on('click dblclick', '.buttonWrap input, #buddyselect li, #participantselect li', function () {
        setTimeout(showFederationList, 0);
    });
    showFederationList();
});
</script>
<style>
    #FederationLayer .federationTabs { display: flex; gap: 2px; margin: 0 0 -5px; }
    #FederationLayer .federationTab { flex: 1; text-align: center; padding: 5px 0; border-radius: 3px 3px 0 0;
        background: #1C242B; color: #848484; text-decoration: none; }
    #FederationLayer .federationTab.active { background: #2E3A48; color: #fff; }
    #FederationLayer .federationDot { display: inline-block; width: 7px; height: 7px; border-radius: 50%;
        margin: 0 6px 1px 0; vertical-align: middle; background: #5b5b5b; }
    #FederationLayer .federationDot.online { background: #99CC00; }
</style>
