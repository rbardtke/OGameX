<li>
    <span class="menu_icon">
        <a href="{{ route('empire.index') }}" class="tooltipRight js_hideTipOnMobile" target="_blank" title="{{ __('empire::t_empire.title') }}">
            <div class="menuImage overview {{ Request::is('empire') ? 'highlighted' : '' }}"></div>
        </a>
    </span>
    <a class="menubutton {{ Request::is('empire') ? 'selected' : '' }}" href="{{ route('empire.index') }}" target="_blank">
        <span class="textlabel">{{ __('empire::t_empire.menu') }}</span>
    </a>
</li>
