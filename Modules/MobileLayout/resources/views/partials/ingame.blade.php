{{-- Phone-only markup for the game pages (top bar, drawers). Owned by the frame part of the module. --}}
{{-- 10-frame.js fills the planet button and moves the menu, officers, player links and admin bar into the drawers. --}}
<div id="ogx-topbar" class="ogx-mobile-only">
    <button type="button" id="ogx-menu-btn" class="ogx-tb-btn" aria-controls="ogx-menu-drawer" aria-expanded="false"
            aria-label="{{ __('mobilelayout::t_mobilelayout.menu') }}"><span class="ogx-burger" aria-hidden="true">&#9776;</span></button>
    <button type="button" id="ogx-planet-btn" class="ogx-tb-btn" aria-controls="ogx-planet-drawer" aria-expanded="false"
            aria-label="{{ __('mobilelayout::t_mobilelayout.planets') }}">
        <img id="ogx-planet-pic" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="" width="32" height="32">
        <span class="ogx-planet-text">
            <span id="ogx-planet-name"></span>
            <span id="ogx-planet-coords"></span>
        </span>
        <span class="ogx-caret" aria-hidden="true"></span>
    </button>
    <button type="button" id="ogx-events-btn" class="ogx-tb-btn" aria-expanded="false"
            aria-label="{{ __('mobilelayout::t_mobilelayout.events') }}">
        <span class="menu_icon"><span class="menuImage fleet1"></span></span>
        <span id="ogx-events-count" hidden></span>
    </button>
</div>
<div id="ogx-backdrop" class="ogx-mobile-only"></div>
<div id="ogx-menu-drawer" class="ogx-mobile-only ogx-drawer" aria-hidden="true">
    <div class="ogx-drawer-head">
        <button type="button" class="ogx-drawer-close" aria-label="{{ __('mobilelayout::t_mobilelayout.close') }}">&times;</button>
    </div>
    <div id="ogx-menu-slots"></div>
    <div class="ogx-drawer-foot">
        <a href="javascript:void(0);" id="ogx-desktop-view-link"></a>
    </div>
</div>
<div id="ogx-planet-drawer" class="ogx-mobile-only ogx-drawer" aria-hidden="true">
    <div class="ogx-drawer-head">
        <button type="button" class="ogx-drawer-close" aria-label="{{ __('mobilelayout::t_mobilelayout.close') }}">&times;</button>
    </div>
    <div id="ogx-planet-slots"></div>
</div>
{{-- Shown by the script only in "Desktop view" on a small screen; not phone-only, as that view is 1024 px wide. --}}
<button type="button" id="ogx-mobile-view-btn" hidden
        style="position: fixed; left: 10px; bottom: 30px; z-index: 1000000; padding: 0.5em 0.9em; color: #fff; background: #1c2830; border: 1px solid #6f9fc8; border-radius: 6px; font: bold 13px Verdana, Arial, sans-serif; box-shadow: 0 0 6px #000; cursor: pointer;"></button>
