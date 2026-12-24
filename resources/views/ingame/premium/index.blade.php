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

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>

    <div id="inhalt" class="officers">
        <div id="planet">
            <div id="header_text">
                <h2>{{ __('t_ingame.premium.recruit_officers') }}</h2>
            </div>

            <div id="detail" class="detail_screen small">
                <div id="techDetailLoading"></div>
                <style>
                    #premium .officerHireDetail .ohd-content { margin-left: 212px; padding: 10px 10px 0 0; }
                    #premium .officerHireDetail .ohd-head { height: 22px; }
                    #premium .officerHireDetail .ohd-head h2 { float: left; color: #ff9600; font-size: 13px; font-weight: bold; margin: 0; }
                    #premium .officerHireDetail .ohd-active { float: right; color: #9c0; font-size: 11px; font-weight: bold; margin-right: 8px; }
                    #premium .officerHireDetail .ohd-close { float: right; width: 13px; height: 13px; background: #2c4a6b; color: #fff; font-size: 10px; line-height: 13px; text-align: center; text-decoration: none; border: 1px solid #6f9fc8; }
                    #premium .officerHireDetail .ohd-desc { float: left; width: 265px; color: #848484; font-size: 11px; line-height: 14px; }
                    #premium .officerHireDetail .ohd-buy { float: right; width: 143px; }
                    #premium .officerHireDetail .ohd-buy a.build-it { float: none; margin-bottom: 12px; font-size: 12px; }
                    #premium .officerHireDetail .ohd-benefits { clear: both; position: absolute; top: 205px; left: 10px; width: 630px; }
                    #premium .officerHireDetail .ohd-benefits .benefits { float: left; width: 85px; color: #6f9fc8; font-weight: bold; }
                    #premium .officerHireDetail .ohd-benefits .benefitlist { float: left; width: 540px; color: #6f9fc8; font-weight: bold; line-height: 20px; }
                    #premium .officerHireDetail .ohd-benefits .benefitlist span { display: inline-block; background: url("/img/icons/b1c7ef5b1164eba44e55b7f6d25d35.gif") no-repeat 100% 60%; padding-right: 15px; margin: 0 25px 0 0; }
                </style>
                @foreach ($hireDetails as $detailRef => $hire)
                    <div class="officerHireDetail" id="officerHireDetail{{ $detailRef }}" style="display: none;">
                        <div class="image officers200 {{ $hire['sprite'] }}"></div>
                        <div class="ohd-content">
                            <div class="ohd-head">
                                <h2>{{ $hire['name'] }}</h2>
                                <a href="javascript:void(0);" class="ohd-close">&#10005;</a>
                                @if ($hire['days'] !== null)
                                    <span class="ohd-active">{{ __('t_ingame.premium.still_active_days', ['days' => $hire['days']]) }}</span>
                                @endif
                            </div>
                            <p class="ohd-desc">{{ $hire['description'] }}</p>
                            <div class="ohd-buy">
                                @foreach (['week', 'three_months'] as $duration)
                                    <form method="post" action="{{ route('premium.hire') }}">
                                        @csrf
                                        <input type="hidden" name="officer" value="{{ $hire['key'] }}">
                                        <input type="hidden" name="duration" value="{{ $duration }}">
                                        <input type="hidden" name="detail" value="{{ $detailRef }}">
                                        <a href="javascript:void(0);" class="{{ $darkMatter >= $prices[$hire['key']][$duration] ? 'build-it js_hireOfficer' : 'build-it_disabled' }}">
                                            <span>{!! __('t_ingame.premium.hire_' . $duration, ['price' => number_format($prices[$hire['key']][$duration])]) !!}</span>
                                        </a>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                        <div class="ohd-benefits">
                            <div class="benefits">{{ __('t_ingame.premium.benefits_label') }}</div>
                            <div class="benefitlist">
                                @foreach ($hire['benefits'] as $benefit)
                                    <span>{{ $benefit }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

        </div>	<div class="c-left"></div>
        <div class="c-right"></div>
        <div id="buttonz">
            <div class="header">
                <h2>{{ __('t_ingame.premium.your_officers') }}</h2>
            </div>
            <div class="content">
                <p class="stimulus">
                    {{ __('t_ingame.premium.intro_text') }}</p>

                <ul id="building">
                    <li class="on button" id="button1">
                        <div class="premium1">
                            <div class="officers100  darkMatter">
                                <a tabindex="1" href="javascript:void(0);" title="{{ __('t_ingame.premium.info_dark_matter') }}" class="detail_button tooltip js_hideTipOnMobile" ref="1">
                        <span class="ecke">
                            <span class="level">
                                {{ number_format($darkMatter, 0, ',', '.') }}
                            </span>
                        </span>
                                </a>
                            </div>
                        </div>			</li>
                    <li class="button" id="button2">
                        <div class="premium">
                            <div class="officers100  commander">
                                <a tabindex="2" href="javascript:void(0);" title="{{ __('t_ingame.premium.info_commander') }}" ref="2" class="detail_button tooltip js_hideTipOnMobile">
                        <span class="ecke">
                            <span class="level">
                                <img src="/img/icons/{{ isset($officersUntil['commander']) ? 'b1c7ef5b1164eba44e55b7f6d25d35' : 'aa2ad16d1e00956f7dc8af8be3ca52' }}.gif" width="12" height="11">
                            </span>
                        </span>
                                </a>
                            </div>
                            @isset($officersUntil['commander'])
                                <div class="remaining"><span class="remDate">{{ $officersUntil['commander']->format('d.m.y H:i') }}</span></div>
                            @endisset
                        </div>
                    </li>
                    <li class="button" id="button3">
                        <div class="premium">
                            <div class="officers100  admiral">
                                <a tabindex="3" href="javascript:void(0);" title="{{ __('t_ingame.premium.info_admiral') }}" ref="3" class="detail_button tooltip js_hideTipOnMobile">
                        <span class="ecke">
                            <span class="level">
                                <img src="/img/icons/{{ isset($officersUntil['admiral']) ? 'b1c7ef5b1164eba44e55b7f6d25d35' : 'aa2ad16d1e00956f7dc8af8be3ca52' }}.gif" width="12" height="11">
                            </span>
                        </span>
                                </a>
                            </div>
                            @isset($officersUntil['admiral'])
                                <div class="remaining"><span class="remDate">{{ $officersUntil['admiral']->format('d.m.y H:i') }}</span></div>
                            @endisset
                        </div>
                    </li>
                    <li class="button" id="button4">
                        <div class="premium">
                            <div class="officers100  engineer">
                                <a tabindex="4" href="javascript:void(0);" title="{{ __('t_ingame.premium.info_engineer') }}" ref="4" class="detail_button tooltip js_hideTipOnMobile">
                        <span class="ecke">
                            <span class="level">
                                <img src="/img/icons/{{ isset($officersUntil['engineer']) ? 'b1c7ef5b1164eba44e55b7f6d25d35' : 'aa2ad16d1e00956f7dc8af8be3ca52' }}.gif" width="12" height="11">
                            </span>
                        </span>
                                </a>
                            </div>
                            @isset($officersUntil['engineer'])
                                <div class="remaining"><span class="remDate">{{ $officersUntil['engineer']->format('d.m.y H:i') }}</span></div>
                            @endisset
                        </div>
                    </li>
                    <li class="button" id="button5">
                        <div class="premium">
                            <div class="officers100  geologist">
                                <a tabindex="5" href="javascript:void(0);" title="{{ __('t_ingame.premium.info_geologist') }}" ref="5" class="detail_button tooltip js_hideTipOnMobile">
                        <span class="ecke">
                            <span class="level">
                                <img src="/img/icons/{{ isset($officersUntil['geologist']) ? 'b1c7ef5b1164eba44e55b7f6d25d35' : 'aa2ad16d1e00956f7dc8af8be3ca52' }}.gif" width="12" height="11">
                            </span>
                        </span>
                                </a>
                            </div>
                            @isset($officersUntil['geologist'])
                                <div class="remaining"><span class="remDate">{{ $officersUntil['geologist']->format('d.m.y H:i') }}</span></div>
                            @endisset
                        </div>
                    </li>
                    <li class="button" id="button6">
                        <div class="premium">
                            <div class="officers100  technocrat">
                                <a tabindex="6" href="javascript:void(0);" title="{{ __('t_ingame.premium.info_technocrat') }}" ref="6" class="detail_button tooltip js_hideTipOnMobile">
                        <span class="ecke">
                            <span class="level">
                                <img src="/img/icons/{{ isset($officersUntil['technocrat']) ? 'b1c7ef5b1164eba44e55b7f6d25d35' : 'aa2ad16d1e00956f7dc8af8be3ca52' }}.gif" width="12" height="11">
                            </span>
                        </span>
                                </a>
                            </div>
                            @isset($officersUntil['technocrat'])
                                <div class="remaining"><span class="remDate">{{ $officersUntil['technocrat']->format('d.m.y H:i') }}</span></div>
                            @endisset
                        </div>
                    </li>
                    <li class="button" id="button12">
                        <div class="premium">
                            <div class="officers100  allOfficers">
                                <a tabindex="12" href="javascript:void(0);" title="{{ __('t_ingame.premium.info_commanding_staff') }}" ref="12" class="detail_button tooltip js_hideTipOnMobile">
                        <span class="ecke">
                            <span class="level">
                                <img src="/img/icons/{{ count($officersUntil) === 5 ? 'b1c7ef5b1164eba44e55b7f6d25d35' : 'aa2ad16d1e00956f7dc8af8be3ca52' }}.gif" width="12" height="11">
                            </span>
                        </span>
                                </a>
                            </div>
                            <div class="remaining tooltip " title="">
                                <span class="remDate">{{ count($officersUntil) === 5 ? collect($officersUntil)->min()->format('d.m.y H:i') : __('t_ingame.premium.remaining_officers', ['current' => count($officersUntil), 'max' => 5]) }}</span>
                            </div>
                        </div>
                    </li>

                    <li class="allOfficers {{ count($officersUntil) === 5 ? 'on' : 'off' }}">
                        <span title="{{ __('t_ingame.premium.benefit_fleet_slots_title') }}" class="tooltipCustom tooltipTop">{{ __('t_ingame.premium.benefit_fleet_slots') }}</span><span title="{{ __('t_ingame.premium.benefit_energy_title') }}" class="tooltipCustom tooltipTop">{{ __('t_ingame.premium.benefit_energy') }}</span><span title="{{ __('t_ingame.premium.benefit_mines_title') }}" class="tooltipCustom tooltipTop">{{ __('t_ingame.premium.benefit_mines') }}</span><span title="{{ __('t_ingame.premium.benefit_espionage_title') }}" class="tooltipCustom tooltipTop">{{ __('t_ingame.premium.benefit_espionage') }}</span>            </li>
                </ul>
                <br class="clearfloat">
                <div class="footer"></div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        $(function () {
            function showOfficerDetail(ref) {
                var $panel = $('#officerHireDetail' + ref);
                if ($panel.length === 0) {
                    $('#detail').hide();
                    return;
                }
                $('.officerHireDetail').hide();
                $('#techDetailLoading').hide();
                $panel.show();
                $('#detail').show();
            }
            $('#building .detail_button').on('click', function () {
                showOfficerDetail($(this).attr('ref'));
            });
            $('.officerHireDetail .ohd-close').on('click', function () {
                $('#detail').hide();
            });
            // Sent once: a double click must not hire twice. The answer is a new page; the browser's back button can show
            // this one again.
            var hireSent = false;
            $('.officerHireDetail .js_hireOfficer').on('click', function () {
                if (hireSent) { return; }
                hireSent = true;
                $(this).closest('form').trigger('submit');
            });
            $(window).on('pageshow', function () { hireSent = false; });
            @if ($openDetail > 0)
                showOfficerDetail({{ $openDetail }});
            @endif
        });
    </script>

@endsection
