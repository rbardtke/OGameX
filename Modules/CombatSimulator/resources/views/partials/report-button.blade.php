{{-- Espionage report footer button: opens the report in the combat simulator (a new tab). --}}
<gradient-button sq28="">
    <button class="custom_btn tooltip js_hideTipOnMobile msgCombatSimBtn" data-message-id="{{ $message_id }}"
            onclick="window.open('{{ route('combatsimulator.index', ['key' => $api_key]) }}', '_blank'); return false;"
            title="{{ __('combatsimulator::t_combatsimulator.open_in_simulator') }}">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#d8e2ec" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M5 19l3.5-3.5"/>
            <path d="M14.5 4.5c2.5-.8 4.3-.6 5 .1.7.7.9 2.5.1 5L13 16.2 7.8 11z"/>
            <path d="M7.8 11L5 10.4 7.6 7.8l3.6.2"/>
            <path d="M13 16.2l.6 2.8 2.6-2.6-.2-3.6"/>
            <circle cx="15.6" cy="8.4" r="1.4"/>
        </svg>
    </button>
</gradient-button>
