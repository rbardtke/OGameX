{{--
    The merchant header shared by the overview and the four merchants. $trader is null on the overview, else the key
    of the merchant shown below the header (resources, auctioneer, scrap, importexport). Switching between them
    happens in place (see partials/switcher); a direct visit renders the header already in the merchant's state.
--}}
@extends('ingame.layouts.main')

@section('content')
    @php
        $traders = [
            'resources' => ['id' => 'traderResources', 'title' => __('t_merchant.resource_market'), 'description' => __('t_merchant.exchange_resources_desc'), 'url' => route('merchant.resource-market'), 'position' => '0px 0px', 'side' => 'right', 'tooltip' => 'tooltipLeft'],
            'auctioneer' => ['id' => 'traderAuctioneer', 'title' => __('t_merchant.auctioneer'), 'description' => __('t_merchant.auctioneer_desc'), 'url' => route('merchant.auctioneer'), 'position' => '-546px 0px', 'side' => 'left', 'tooltip' => 'tooltipRight'],
            'scrap' => ['id' => 'traderScrap', 'title' => __('t_merchant.scrap_merchant'), 'description' => __('t_merchant.scrap_merchant_desc'), 'url' => route('merchant.scrap'), 'position' => '0px -220px', 'side' => 'right', 'tooltip' => 'tooltipLeft'],
            'importexport' => ['id' => 'traderImportExport', 'title' => __('t_merchant.import_export'), 'description' => __('t_merchant.import_export_desc'), 'url' => route('merchant.import-export'), 'position' => '-546px -220px', 'side' => 'left', 'tooltip' => 'tooltipRight'],
        ];
        $trader = $trader ?? null;
        $active = $trader !== null ? $traders[$trader] : null;
    @endphp

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>
    <div id="traderOverviewcomponent" class="maincontent">
        <div id="traderOverview">
            <div id="inhalt">
                <div id="planet" class="{{ $active !== null ? 'detail' : '' }}" style="background-position: {{ $active['position'] ?? '-273px 0px' }}; height: {{ $active !== null ? '250px' : '470px' }};">
                    <div id="detail" class="detail_screen small">
                        <div id="techDetailLoading"></div>
                    </div>
                    <div id="loadingOverlay" style="display: none;">
                        <img src="/img/icons/4161a64a933a5345d00cb9fdaa25c7.gif" alt="load...">
                    </div>
                    <div id="header_text" @if ($active !== null) style="display: block;" @endif>
                        <h2>{{ $active['title'] ?? '' }}</h2>
                        <a class="back_to_overview js_backToOverview tooltip js_hideTipOnMobile {{ $active['side'] ?? '' }}" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}" @if ($active !== null) style="display: inline;" @endif></a>
                        <a class="small_back_to_overview js_backToOverview tooltip js_hideTipOnMobile" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}"></a>
                    </div>
                    @foreach ($traders as $key => $link)
                        <a href="{{ $link['url'] }}" id="js_{{ $link['id'] }}" data-trader="{{ $key }}" class="js_trader trader_link {{ $link['tooltip'] }} js_hideTipOnMobile ipiHintable" data-ipi-hint="ipi{{ ucfirst($link['id']) }}" data-tooltip-title="{{ $link['description'] }}" @if ($active !== null) style="display: none;" @endif>
                            <h2>{{ $link['title'] }}</h2>
                        </a>
                        @if ($key === 'auctioneer')
                            <br>
                        @endif
                    @endforeach
                </div>
                <div class="c-left {{ $active !== null ? 'c-small' : '' }}"></div>
                <div class="c-right {{ $active !== null ? 'c-small' : '' }}"></div>

                <div id="js_traderContent">@yield('trader_content')</div>
            </div>
        </div>
    </div>

    @include('ingame.merchant.partials.switcher', ['traders' => $traders, 'trader' => $trader])
@endsection
