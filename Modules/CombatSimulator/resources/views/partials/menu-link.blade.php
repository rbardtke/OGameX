<li>
    <span class="menu_icon">
        <a href="{{ route('combatsimulator.index') }}" class="tooltipRight js_hideTipOnMobile" title="{{ __('combatsimulator::t_combatsimulator.title') }}">
            <div class="menuImage fleet1 {{ Request::is('simulator') ? 'highlighted' : '' }}"></div>
        </a>
    </span>
    <a class="menubutton {{ Request::is('simulator') ? 'selected' : '' }}" href="{{ route('combatsimulator.index') }}">
        <span class="textlabel">{{ __('combatsimulator::t_combatsimulator.menu') }}</span>
    </a>
</li>
