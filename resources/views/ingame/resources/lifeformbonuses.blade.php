@extends('ingame.layouts.main')

@section('content')
    @php
        $pct = fn (float $fraction) => \OGame\Facades\AppUtil::formatPercentTruncated($fraction);
        $pctOrDash = fn (float $fraction) => $fraction > 0 ? \OGame\Facades\AppUtil::formatPercentTruncated($fraction) : '-';
    @endphp

    <div id="lfbonusescomponent" class="maincontent">
        <div id="inhalt">
            <div id="planet" class="shortHeader">
                <h2>{{ __('t_lifeforms.bonuses.title') }}</h2>
            </div>

            <div style="width: 654px; margin: 0 auto 7px; text-align: right;">
                <a class="btn_blue" href="{{ route('resources.settings') }}">{{ __('t_lifeforms.bonuses.resource_settings') }}</a>
            </div>

            {{-- Lifeform experience level bonus --}}
            <div class="content-box-s lfbonuses" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.bonuses.xp_title') }}</h3></div>
                <div class="content" style="padding: 8px;">
                    <table class="list" id="lfBonusXp" cellpadding="0" cellspacing="0" style="width: 100%;">
                        <tr>
                            @foreach ($xp as $row)
                                <td style="text-align: center;">
                                    <strong>{{ $row['species']->getName() }}</strong><br>
                                    {{ __('t_lifeforms.bonuses.level') }} {{ $row['level'] }}<br>
                                    {{ __('t_lifeforms.bonuses.bonus') }}: {{ $pct($row['bonus']) }}
                                </td>
                            @endforeach
                        </tr>
                    </table>
                </div>
                <div class="footer"></div>
            </div>

            {{-- Global Lifeform Tech Bonus --}}
            <div class="content-box-s lfbonuses" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.bonuses.global_title') }}</h3></div>
                <div class="content" style="padding: 8px;">
                    @foreach ([[__('t_lifeforms.bonuses.resource_group'), $resourceBonuses], [__('t_lifeforms.bonuses.expedition_group'), $expeditionBonuses]] as [$groupTitle, $groupRows])
                        <h4 style="margin: 6px 0 3px;">{{ $groupTitle }}</h4>
                        @include('ingame.resources.partials.lifeform-bonus-rows', ['bonusRows' => $groupRows])
                    @endforeach
                </div>
                <div class="footer"></div>
            </div>

            {{-- Ship bonuses --}}
            <div class="content-box-s lfbonuses" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.bonuses.ships_title') }}</h3></div>
                <div class="content" style="padding: 8px;">
                    <table class="list" id="lfBonusShips" cellpadding="0" cellspacing="0" style="width: 100%;">
                        <tr>
                            <th></th>
                            <th>{{ __('t_lifeforms.bonuses.structural_integrity') }}</th>
                            <th>{{ __('t_lifeforms.bonuses.shield') }}</th>
                            <th>{{ __('t_lifeforms.bonuses.weapon') }}</th>
                            <th>{{ __('t_lifeforms.bonuses.speed') }}</th>
                            <th>{{ __('t_lifeforms.bonuses.cargo') }}</th>
                            <th>{{ __('t_lifeforms.bonuses.fuel') }}<br><span class="smallFont">{{ __('t_lifeforms.bonuses.max') }} {{ $pct($fuelMax) }}</span></th>
                        </tr>
                        @foreach ($ships as $ship)
                            <tr>
                                <td>{{ $ship['title'] }}</td>
                                @foreach ($ship['values'] as $value)
                                    <td class="textRight {{ $value > 0 ? 'undermark' : '' }}">{{ $pctOrDash($value) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </div>
                <div class="footer"></div>
            </div>

            {{-- Defensive bonuses --}}
            <div class="content-box-s lfbonuses" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.bonuses.defenses_title') }}</h3></div>
                <div class="content" style="padding: 8px;">
                    <table class="list" id="lfBonusDefenses" cellpadding="0" cellspacing="0" style="width: 100%;">
                        <tr>
                            <th></th>
                            <th>{{ __('t_lifeforms.bonuses.structural_integrity') }}</th>
                            <th>{{ __('t_lifeforms.bonuses.shield') }}</th>
                            <th>{{ __('t_lifeforms.bonuses.weapon') }}</th>
                        </tr>
                        @foreach ($defenses as $defense)
                            <tr>
                                <td>{{ $defense['title'] }}</td>
                                @foreach ($defense['values'] as $value)
                                    <td class="textRight {{ $value > 0 ? 'undermark' : '' }}">{{ $pctOrDash($value) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </div>
                <div class="footer"></div>
            </div>

            {{-- Cost and time reduction --}}
            <div class="content-box-s lfbonuses" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.bonuses.reductions_title') }}</h3></div>
                <div class="content" style="padding: 8px;">
                    <table class="list" id="lfBonusReductions" cellpadding="0" cellspacing="0" style="width: 100%;">
                        <tr>
                            <th></th>
                            <th>{{ __('t_lifeforms.bonuses.cost') }}</th>
                            <th>{{ __('t_lifeforms.bonuses.time') }}</th>
                        </tr>
                        @foreach ($reductions as $row)
                            <tr>
                                <td>{{ $row['title'] }}</td>
                                <td class="textRight">
                                    {{ $pctOrDash($row['cost']) }}
                                    @if ($row['cost_max'] !== null)
                                        <br><span class="smallFont">{{ __('t_lifeforms.bonuses.max') }} {{ $pct($row['cost_max']) }}</span>
                                    @endif
                                </td>
                                <td class="textRight">
                                    {{ $pctOrDash($row['time']) }}
                                    <br><span class="smallFont">{{ __('t_lifeforms.bonuses.max') }} {{ $pct($row['time_max']) }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>
                <div class="footer"></div>
            </div>

            {{-- Character class bonuses --}}
            <div class="content-box-s lfbonuses" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.bonuses.classes_title') }}</h3></div>
                <div class="content" style="padding: 8px;">
                    @include('ingame.resources.partials.lifeform-bonus-rows', ['bonusRows' => array_map(fn ($row) => ['label' => $row['class']->getName(), 'data' => $row['data']], $classes)])
                </div>
                <div class="footer"></div>
            </div>

            {{-- Misc. --}}
            <div class="content-box-s lfbonuses" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.bonuses.misc_title') }}</h3></div>
                <div class="content" style="padding: 8px;">
                    @include('ingame.resources.partials.lifeform-bonus-rows', ['bonusRows' => $misc])
                </div>
                <div class="footer"></div>
            </div>
        </div>
    </div>
@endsection
