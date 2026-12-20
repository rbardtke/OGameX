{{-- Footer buttons of an espionage report, left to right as live: favourite, API key, modules' buttons (the combat
     simulator's), share, attack, espionage. The game's message script toggles the favourite (icon_(not_)favorited);
     share opens the share dialog. --}}
<gradient-button sq28="">
    <button class="custom_btn tooltip js_hideTipOnMobile msgFavouriteBtn {{ $favourite ? 'icon_favorited' : 'icon_not_favorited' }}" data-message-id="{{ $message_id }}"
            title="{{ $favourite ? __('t_ingame.messages.remove_favourite') : __('t_ingame.messages.battle_favourite') }}"><img
                src="/img/icons/basic/{{ $favourite ? 'favorited' : 'not_favorited' }}.png" style="width:20px;height:20px;"></button>
</gradient-button>
@if ($api_key)
    <gradient-button sq28="">
        <button class="custom_btn icon_apikey tooltipCustom tooltipClose msgApiKeyBtn" data-tooltip-width="400" data-message-id="{{ $message_id }}"
                title="{{ __('t_ingame.messages.api_key_tooltip') }}<br/><input value='{{ $api_key }}' readonly onclick='select()' style='width:360px'></input>"><img
                    src="/img/icons/basic/apikey.png" style="width:20px;height:20px;"></button>
    </gradient-button>
    @moduleSlot('messages.espionage.actions', ['api_key' => $api_key, 'message_id' => $message_id])
@endif
<gradient-button sq28="">
    <button class="custom_btn tooltip js_hideTipOnMobile msgShareBtn overlay" data-message-id="{{ $message_id }}"
            data-target="{{ route('messages.share.overlay', ['messageId' => $message_id]) }}"
            data-overlay-title="{{ __('t_ingame.messages.battle_share') }}"
            title="{{ __('t_ingame.messages.battle_share') }}"><img
                src="/img/icons/basic/share.png" style="width:20px;height:20px;"></button>
</gradient-button>
<gradient-button sq28="">
    <button class="custom_btn tooltip js_hideTipOnMobile msgAttackBtn" data-message-id="{{ $message_id }}"
            onclick="window.location.href='{{ route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet_type, 'mission' => 1]) }}';"
            title="{{ __('t_ingame.messages.battle_attack') }}">
        <div class="msgAttackIconContainer"><img src="/img/icons/basic/attack.png" style="width:20px;height:20px;"></div>
    </button>
</gradient-button>
<gradient-button sq28="">
    <button class="custom_btn tooltip js_hideTipOnMobile msgEspionageBtn" data-message-id="{{ $message_id }}"
            onclick="sendShipsWithPopup(6,{{ $galaxy }},{{ $system }},{{ $position }},{{ $planet_type }},0); return false;"
            title="{{ __('t_ingame.messages.battle_espionage') }}"><img
                src="/img/icons/basic/espionage.png" style="width:20px;height:20px;"></button>
</gradient-button>
