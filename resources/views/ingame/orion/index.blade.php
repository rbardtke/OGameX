@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">
            {{ session('error') }}
        </div>
    @endif

    <style>
        #orioncomponent { width: 670px; margin: 0 auto; }
        #orioncomponent .orionTabs { display: flex; justify-content: space-around; background: #0d1014; border: 2px solid #000; margin: 4px 5px 8px; }
        #orioncomponent .orionTabs a { flex: 1; text-align: center; padding: 6px 0; color: #848484; font: bold 12px Verdana, Arial, Helvetica, sans-serif; text-decoration: none; }
        #orioncomponent .orionTabs a.active { color: #fff; background: #1c242c; }
        #orioncomponent .orionTabs a:hover { color: #fff; }
        #orioncomponent .lfsettingsContentWrapper .lfsettingsContent { width: 640px; }
        #orioncomponent bonus-item-heading { cursor: default; }
        #orioncomponent .orionLithium { text-align: center; font-size: 14px; color: #fff; margin: 6px 0; }
        #orioncomponent .orionText { text-align: center; color: #d8d8d8; margin: 8px 12px; }
        #orioncomponent table.orionTable { width: 100%; border-collapse: separate; border-spacing: 0 2px; }
        #orioncomponent table.orionTable th { color: #6f9fc8; font-weight: normal; text-align: left; padding: 2px 4px; }
        #orioncomponent table.orionTable td { background: #12171c; padding: 4px; }
        #orioncomponent table.orionTable tr:hover td { background: #2a3642; }
        #orioncomponent .textRight { text-align: right; }
        #orioncomponent .orionBadge { display: inline-block; padding: 0 5px; border-radius: 3px; font-size: 10px; border: 1px solid; }
        #orioncomponent .orionBadge.pve { color: #2dad40; border-color: #2dad40; }
        #orioncomponent .orionBadge.pvp { color: #d43635; border-color: #d43635; }
        #orioncomponent .orionBadge.delivery { color: #e5a300; border-color: #e5a300; }
        #orioncomponent .orionCard { background: #0d1014; border: 1px solid #1c242c; margin: 6px 0 10px; padding: 6px; }
        #orioncomponent .orionCard h4 { color: #fff; font-size: 13px; margin: 0 0 6px; }
        #orioncomponent .orionCard .stars { color: #e5a300; }
        #orioncomponent .orionBriefing { display: flex; gap: 8px; align-items: center; margin-top: 6px; }
        #orioncomponent .orionBriefing .text { flex: 1; background: #12171c; padding: 4px 6px; }
        #orioncomponent .orionBriefing .text strong { color: #6f9fc8; }
        #orioncomponent .orionBigButton { min-width: 140px; height: 28px; font-size: 14px; }
        #orioncomponent .orionScanButton { height: 52px; min-width: 90px; font-size: 18px; }
        #orioncomponent .orionPlus { display: inline-block; width: 22px; height: 22px; line-height: 20px; text-align: center; color: #fff; background: #2dad40; border: 1px solid #000; font-weight: bold; }
        #orioncomponent .orionPlus.disabled { background: #444; color: #888; }
        #orioncomponent .orionTotal td { background: transparent; color: #fff; }
        #orioncomponent .orionCollapsible { cursor: pointer; }
    </style>

    <div id="orioncomponent" class="maincontent">
        <div class="orionTabs">
            @foreach (['missions' => __('t_orion.tab_missions'), 'production' => __('t_orion.tab_production'), 'scanner' => __('t_orion.tab_scanner'), 'controlcentre' => __('t_orion.tab_controlcentre')] as $tab_key => $tab_label)
                <a href="{{ route('orion.index', ['tab' => $tab_key]) }}" id="orion_tab_{{ $tab_key }}" class="{{ $tab === $tab_key ? 'active' : '' }}">{{ $tab_label }}</a>
            @endforeach
        </div>

        @if ($tab === 'scanner')
            @include('ingame.orion.scanner')
        @elseif ($tab === 'production')
            @include('ingame.orion.production')
        @elseif ($tab === 'controlcentre')
            @include('ingame.orion.controlcentre')
        @else
            @include('ingame.orion.missions')
        @endif
    </div>

    <script type="text/javascript">
        $(function () {
            // OGameX hides plain selects until its dropdown script has styled them.
            if (typeof $.fn.ogameDropDown === 'function') {
                $('#orioncomponent select').ogameDropDown();
            }
            // Collapsible rows and sections: the element after a [data-orion-toggle] opens and closes.
            $('#orioncomponent [data-orion-toggle]').on('click', function () {
                $(this).toggleClass('active');
                $($(this).data('orion-toggle')).toggle();
            });
        });
    </script>

@endsection
