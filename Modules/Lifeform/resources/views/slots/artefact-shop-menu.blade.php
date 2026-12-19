{{-- Artefact Shop entry of the game's left menu, after the Shop, while the Artefact Shop event runs. --}}
<li>
    <span class="menu_icon">
        <a href="{{ route('artefactshop.index') }}" class="tooltipRight js_hideTipOnMobile" target="_self" title="{{ __('t_items.artefact_shop.title') }}">
            <div class="menuImage shop {{(Request::is('artefact-shop') ? 'highlighted' : '') }}"></div>
        </a>
    </span>
    <a class="menubutton premiumHighligt {{(Request::is('artefact-shop') ? 'selected' : '') }}" href="{{ route('artefactshop.index') }}" target="_self">
        <span class="textlabel">{{ __('t_items.artefact_shop.title') }}</span>
    </a>
</li>
