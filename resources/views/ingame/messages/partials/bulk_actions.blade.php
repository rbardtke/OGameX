{{-- "Delete all in tab ..." (live's trash box: the open tab or subtab, favourites kept; the game's message script
     sends it, js_actionKillAll) and "Mark all as read" (every message). No delete in the Favourites tab. --}}
@php
    /** @var string $tabName */
    /** @var bool $canDelete */
@endphp
<div class="msg_bulk_actions" style="color: #848484; padding: 4px 10px 2px;">
    @if ($canDelete)
        <span class="not_in_trash"><span class="trash_action js_actionKillAll">{{ __('t_ingame.messages.delete_all_action') }}</span></span>
        {{ __('t_ingame.messages.delete_all_in_tab') }} <span class="js_active_tab">{{ $tabName }}</span>.
        &nbsp;|&nbsp;
    @endif
    <span class="trash_action js_actionReadAll">{{ __('t_ingame.messages.mark_all_read') }}</span>
</div>
