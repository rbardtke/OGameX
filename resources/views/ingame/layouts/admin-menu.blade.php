@php /** @var OGame\Services\PlayerService $currentPlayer */ @endphp
<div id="adminbar">
    <style>
        #adminbar {
            background: transparent url('/img/admin/admin-menu-bg.jpg') repeat-x;
            font: normal 11px Tahoma, Arial, Helvetica, sans-serif;
            height: 32px;
            left: 0;
            padding: 0;
            text-align: center;
            top: 0;
            width: 100%;
            z-index: 3000;
        }

        #adminbar #mmoContent {
            height: 32px;
            margin: 0 auto;
            width: 990px;
            position: relative;
        }

        #adminbar #adminLogo {
            float: left;
            display: block;
            height: 32px;
            width: auto;
            padding: 5px 10px;
            padding-left: 0;
            font-size: 14px;
            color: #f48406 !important;
            font-weight: bold;
        }

        #adminbar #adminLogo span {
            font-size: 18px;
            vertical-align: middle;
        }

        #adminbar ul {
            list-style: none;
            margin-top: 8px;
            padding: 0 0 4px;
            float: right;
            white-space: nowrap;
            /* Module links can make the menu wider than the bar: scroll sideways instead of wrapping. */
            max-width: calc(100% - 110px);
            overflow-x: auto;
            overflow-y: hidden;
            scrollbar-width: thin;
        }

        #adminbar ul li {
            display: inline;
            margin-right: 4px;
        }

        #adminbar ul li:last-child {
            margin-right: 0;
        }

        #adminbar ul li a {
            color: #fff;
            background-color: #333;
            padding: 3px 7px;
            text-decoration: none;
            border-radius: 3px;
            font-size: 11px;
        }

        #adminbar ul li a:hover, #adminbar ul li a.active  {
            background-color: #555;
        }
    </style>
    <div id="mmoContent">
        <div id="adminLogo">
            @if(!empty($isImpersonating))
                {{ __('Masquerading as user') }}
            @else
                Server admin
            @endif
        </div>
        @if(!empty($isImpersonating) && !empty($impersonateLeaveUrl))
            <ul>
                <li>
                    <a href="{{ $impersonateLeaveUrl }}" class="active">
                        {{ __('Exit masquerade') }}
                    </a>
                </li>
            </ul>
        @else
            <ul>
                <li><a class="{{(Request::is('admin/developer-shortcuts') ? 'active' : '') }}" href="{{ route('admin.developershortcuts.index') }}">Dev shortcuts</a></li>
                <li><a class="{{(Request::is('admin/server-settings') ? 'active' : '') }}" href="{{ route('admin.serversettings.index') }}">Server settings</a></li>
                <li><a class="{{(Request::is('admin/artefact-shop') ? 'active' : '') }}" href="{{ route('admin.artefactshop.index') }}">{{ __('t_items.artefact_shop.title') }}</a></li>
                <li><a class="{{(Request::is('admin/shop-categories') ? 'active' : '') }}" href="{{ route('admin.shopcategories.index') }}">{{ __('t_items.shop_categories.admin_title') }}</a></li>
                <li><a class="{{(Request::is('admin/universe-rewards') ? 'active' : '') }}" href="{{ route('admin.universerewards.index') }}">{{ __('t_rewards.title') }}</a></li>
                <li><a class="{{(Request::is('admin/fleet-timing*') ? 'active' : '') }}" href="{{ route('admin.fleettiming.index') }}">Fleet Timing</a></li>
                <li><a class="{{(Request::is('admin/rules') ? 'active' : '') }}" href="{{ route('admin.rules.index') }}">Rules & Legal</a></li>
                <li><a class="{{(Request::is('admin/server-administration*') ? 'active' : '') }}" href="{{ route('admin.server-administration.index') }}">Server admin</a></li>
                <li><a class="{{(Request::is('admin/modules*') ? 'active' : '') }}" href="{{ route('admin.modules.index') }}">Modules</a></li>
                @moduleSlot('admin.menu')
            </ul>
        @endif
    </div>
</div>
