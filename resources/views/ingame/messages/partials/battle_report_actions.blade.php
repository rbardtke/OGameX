{{-- Footer buttons of a combat report: favourite, share and, when the fight was not at one of the viewer's own
     planets, attack and espionage on its location. The game's message script toggles the favourite
     (icon_(not_)favorited); share opens the share dialog. Combat reports have no API key in OGameX yet, so there is no
     API button. --}}
<gradient-button sq28="">
    <button class="custom_btn tooltip js_hideTipOnMobile msgFavouriteBtn {{ $favourite ? 'icon_favorited' : 'icon_not_favorited' }}" data-message-id="{{ $message_id }}"
            title="{{ $favourite ? __('t_ingame.messages.remove_favourite') : __('t_ingame.messages.battle_favourite') }}"><img
                src="/img/icons/basic/{{ $favourite ? 'favorited' : 'not_favorited' }}.png" style="width:20px;height:20px;"></button>
</gradient-button>
<gradient-button sq28="">
    <button class="custom_btn tooltip js_hideTipOnMobile msgShareBtn overlay" data-message-id="{{ $message_id }}"
            data-target="{{ route('messages.share.overlay', ['messageId' => $message_id]) }}"
            data-overlay-title="{{ __('t_ingame.messages.battle_share') }}"
            title="{{ __('t_ingame.messages.battle_share') }}"><img
                src="/img/icons/basic/share.png" style="width:20px;height:20px;"></button>
</gradient-button>
@if ($target_actions)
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
@endif
