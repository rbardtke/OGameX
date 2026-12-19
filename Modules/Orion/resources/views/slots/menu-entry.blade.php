{{-- Interstellar Anomaly Scanner entry of the game's left menu, after Facilities. --}}
<li>
    <span class="menu_icon">
        <div class="menuImage station {{(Request::is('orion') ? 'highlighted' : '') }}"></div>
    </span>
    <a class="menubutton {{(Request::is('orion') ? 'selected' : '') }}"
       href="{{ route('orion.index') }}"
       accesskey=""
       target="_self"
    >
        <span class="textlabel">{{ __('t_ingame.layout.menu_ias') }}</span>
    </a>
</li>
