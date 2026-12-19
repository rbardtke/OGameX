{{-- Lifeform entry of the game's left menu, after Research. --}}
<li>
    <span class="menu_icon">
        <a href="{{ route('lifeform.research') }}"
           class="tooltipRight js_hideTipOnMobile"
           title="{{ __('t_lifeforms.page.research') }}">
            <div class="menuImage research {{(Request::is('lifeform/research') ? 'highlighted' : '') }}"></div>
        </a>
    </span>
    <a class="menubutton {{(Request::is('lifeform*') ? 'selected' : '') }}"
       href="{{ route('lifeform.index') }}"
       accesskey=""
       target="_self"
    >
        <span class="textlabel">{{ __('t_lifeforms.page.title') }}</span>
    </a>
</li>
