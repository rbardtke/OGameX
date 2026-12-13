@extends('ingame.layouts.main')

@section('content')
    @php
        $pct = fn (float $fraction) => \OGame\Facades\AppUtil::formatPercentTruncated($fraction);
        $pctOrDash = fn (float $fraction) => $fraction > 0 ? \OGame\Facades\AppUtil::formatPercentTruncated($fraction) : '-';
        $statIcons = ['armor-icon', 'shield-icon', 'weapon-icon', 'speed-icon', 'cargo-icon', 'fuel-icon'];
        $statLabels = [
            __('t_lifeforms.bonuses.structural_integrity'), __('t_lifeforms.bonuses.shield'), __('t_lifeforms.bonuses.weapon'),
            __('t_lifeforms.bonuses.speed'), __('t_lifeforms.bonuses.cargo'), __('t_lifeforms.bonuses.fuel'),
        ];
    @endphp
    <style>
        #lfbonusescomponent .lfBonusIcon { display: inline-block; width: 16px; height: 16px; }
        #lfbonusescomponent .lfObjectIcon { display: inline-block; width: 20px; height: 20px; background-size: 392.86px 600px; border: 1px solid #000; }
        #lfbonusescomponent bonus-item { width: 46px; font-size: 10px; text-align: center; }
        #lfbonusescomponent bonus-item .smallFont { font-size: 8px; color: #848484; }
        #lfbonusescomponent inner-bonus-item-heading { height: auto; min-height: 22px; }
        #lfbonusescomponent bonus-item-content { flex-direction: column; padding: 2px 8px 6px 30px; font-size: 11px; }
        #lfbonusescomponent bonus-item-content table { width: 100%; }
        #lfbonusescomponent bonus-item-content td { padding: 1px 4px; }
        #lfbonusescomponent .columnHeader { display: flex; justify-content: flex-end; padding: 2px 4px; }
        #lfbonusescomponent .lfXpLevelRing { border: 3px solid #2dad40; border-radius: 50%; padding: 2px; display: inline-block; }
    </style>

    <div id="lfbonusescomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_lifeforms.bonuses.title') }}</h2>
            <div class="bonusesButtonHolder" style="display: flex; justify-content: flex-end; padding: 0 10px 6px;">
                <a class="bonusesButton" href="{{ route('resources.settings') }}">{{ __('t_lifeforms.bonuses.resource_settings') }}</a>
            </div>
        </div>

        <div class="lfBonusReportWrapper">
            {{-- Lifeform experience level bonus --}}
            <div class="lfsettingsContentWrapper">
                <bonus-items-holder>
                    <bonus-item-heading class="active" data-lf-toggle>
                        <arrow-icon></arrow-icon>
                        <span>{{ __('t_lifeforms.bonuses.xp_title') }}</span>
                        <span class="info"></span>
                    </bonus-item-heading>
                    <bonus-item-content style="display: flex; flex-direction: row;">
                        <lifeform-items style="width: 100%;" id="lfBonusXp">
                            @foreach ($xp as $row)
                                <lifeform-item>
                                    <span class="currentlevel">{{ __('t_lifeforms.bonuses.level') }} {{ $row['level'] }}</span>
                                    <lifeform-avatar>
                                        <lifeform-avatar-xp-holder class="tooltip" title="{{ $row['species']->getName() }} - {{ __('t_lifeforms.bonuses.level') }} {{ $row['level'] }}">
                                            <span class="lfXpLevelRing"><div class="lifeform-item-icon lifeform{{ $row['species']->value }}"></div></span>
                                        </lifeform-avatar-xp-holder>
                                        <span class="bonusValue">{{ __('t_lifeforms.bonuses.bonus') }}: {{ $pct($row['bonus']) }}</span>
                                    </lifeform-avatar>
                                </lifeform-item>
                            @endforeach
                        </lifeform-items>
                    </bonus-item-content>
                </bonus-items-holder>
            </div>

            {{-- Global Lifeform Tech Bonus: resource and expedition groups --}}
            <div class="lfsettingsContentWrapper">
                <bonus-items-holder>
                    <bonus-item-heading class="active" data-lf-toggle>
                        <arrow-icon></arrow-icon>
                        <span>{{ __('t_lifeforms.bonuses.global_title') }}</span>
                        <span class="info"></span>
                    </bonus-item-heading>
                </bonus-items-holder>
            </div>
            @foreach ([[__('t_lifeforms.bonuses.resource_group'), $resourceBonuses], [__('t_lifeforms.bonuses.expedition_group'), $expeditionBonuses]] as [$groupTitle, $groupRows])
                @include('ingame.resources.partials.lifeform-bonus-rows', ['groupTitle' => $groupTitle, 'bonusRows' => $groupRows])
            @endforeach

            {{-- Ship bonuses --}}
            <div class="lfsettingsContentWrapper">
                <bonus-items-holder id="lfBonusShips">
                    <bonus-item-heading class="active" data-lf-toggle>
                        <arrow-icon></arrow-icon>
                        <span>{{ __('t_lifeforms.bonuses.ships_title') }}</span>
                        <span class="info"></span>
                    </bonus-item-heading>
                    <bonus-item-content-holder>
                        <div class="columnHeader">
                            <bonus-items>
                                @foreach ($statIcons as $i => $icon)
                                    <bonus-item><{{ $icon }} class="lfBonusIcon tooltip" title="{{ $statLabels[$i] }}"></{{ $icon }}></bonus-item>
                                @endforeach
                            </bonus-items>
                        </div>
                        @foreach ($ships as $ship)
                            <inner-bonus-item-heading>
                                <arrow-icon></arrow-icon>
                                <span class="sprite sprite_tiny lfObjectIcon {{ $ship['class_name'] }}"></span>
                                <span>{{ $ship['title'] }}</span>
                                <bonus-items>
                                    @foreach ($ship['values'] as $i => $value)
                                        <bonus-item class="{{ $value > 0 ? 'undermark' : '' }}">
                                            {{ $pctOrDash($value) }}
                                            @if ($i === 5)
                                                <span class="smallFont">{{ __('t_lifeforms.bonuses.max') }} {{ $pct($fuelMax) }}</span>
                                            @endif
                                        </bonus-item>
                                    @endforeach
                                </bonus-items>
                            </inner-bonus-item-heading>
                        @endforeach
                    </bonus-item-content-holder>
                </bonus-items-holder>
            </div>

            {{-- Defensive bonuses --}}
            <div class="lfsettingsContentWrapper">
                <bonus-items-holder id="lfBonusDefenses">
                    <bonus-item-heading class="active" data-lf-toggle>
                        <arrow-icon></arrow-icon>
                        <span>{{ __('t_lifeforms.bonuses.defenses_title') }}</span>
                        <span class="info"></span>
                    </bonus-item-heading>
                    <bonus-item-content-holder>
                        <div class="columnHeader">
                            <bonus-items>
                                @foreach (array_slice($statIcons, 0, 3) as $i => $icon)
                                    <bonus-item><{{ $icon }} class="lfBonusIcon tooltip" title="{{ $statLabels[$i] }}"></{{ $icon }}></bonus-item>
                                @endforeach
                            </bonus-items>
                        </div>
                        @foreach ($defenses as $defense)
                            <inner-bonus-item-heading>
                                <arrow-icon></arrow-icon>
                                <span class="sprite sprite_tiny lfObjectIcon {{ $defense['class_name'] }}"></span>
                                <span>{{ $defense['title'] }}</span>
                                <bonus-items>
                                    @foreach ($defense['values'] as $value)
                                        <bonus-item class="{{ $value > 0 ? 'undermark' : '' }}">{{ $pctOrDash($value) }}</bonus-item>
                                    @endforeach
                                </bonus-items>
                            </inner-bonus-item-heading>
                        @endforeach
                    </bonus-item-content-holder>
                </bonus-items-holder>
            </div>

            {{-- Cost and time reduction --}}
            <div class="lfsettingsContentWrapper">
                <bonus-items-holder id="lfBonusReductions">
                    <bonus-item-heading class="active" data-lf-toggle>
                        <arrow-icon></arrow-icon>
                        <span>{{ __('t_lifeforms.bonuses.reductions_title') }}</span>
                        <span class="info"></span>
                    </bonus-item-heading>
                    <bonus-item-content-holder>
                        <div class="columnHeader">
                            <bonus-items>
                                <bonus-item><cost-reduction-icon class="lfBonusIcon tooltip" title="{{ __('t_lifeforms.bonuses.cost') }}"></cost-reduction-icon></bonus-item>
                                <bonus-item><time-reduction-icon class="lfBonusIcon tooltip" title="{{ __('t_lifeforms.bonuses.time') }}"></time-reduction-icon></bonus-item>
                            </bonus-items>
                        </div>
                        @foreach ($reductions as $row)
                            <inner-bonus-item-heading>
                                <arrow-icon></arrow-icon>
                                @if ($row['class_name'] !== null)
                                    <span class="sprite sprite_tiny lfObjectIcon {{ $row['class_name'] }}"></span>
                                @endif
                                <span>{{ $row['title'] }}</span>
                                <bonus-items>
                                    <bonus-item class="{{ $row['cost'] > 0 ? 'undermark' : '' }}">
                                        {{ $pctOrDash($row['cost']) }}
                                        @if ($row['cost_max'] !== null)
                                            <span class="smallFont">{{ __('t_lifeforms.bonuses.max') }} {{ $pct($row['cost_max']) }}</span>
                                        @endif
                                    </bonus-item>
                                    <bonus-item class="{{ $row['time'] > 0 ? 'undermark' : '' }}">
                                        {{ $pctOrDash($row['time']) }}
                                        <span class="smallFont">{{ __('t_lifeforms.bonuses.max') }} {{ $pct($row['time_max']) }}</span>
                                    </bonus-item>
                                </bonus-items>
                            </inner-bonus-item-heading>
                        @endforeach
                    </bonus-item-content-holder>
                </bonus-items-holder>
            </div>

            {{-- Character class bonuses --}}
            @include('ingame.resources.partials.lifeform-bonus-rows', [
                'groupTitle' => __('t_lifeforms.bonuses.classes_title'),
                'bonusRows' => array_map(fn ($row) => ['label' => $row['class']->getName(), 'data' => $row['data']], $classes),
                'totalPrefix' => true,
            ])

            {{-- Misc. --}}
            @include('ingame.resources.partials.lifeform-bonus-rows', ['groupTitle' => __('t_lifeforms.bonuses.misc_title'), 'bonusRows' => $misc])
        </div>
    </div>

    <script type="text/javascript">
        $(function () {
            // Section headings fold their section; a row folds its per-planet breakdown.
            $('#lfbonusescomponent [data-lf-toggle]').on('click', function () {
                $(this).toggleClass('active');
                $(this).nextAll().toggle();
            });
            $('#lfbonusescomponent inner-bonus-item-heading[data-lf-row]').on('click', function () {
                var content = $(this).next('bonus-item-content');
                content.css('display', content.css('display') === 'none' ? 'flex' : 'none');
            });
        });
    </script>
@endsection
