{{-- A bonus section: each row has its account total and opens the planets and research that add to it. --}}
<div class="lfsettingsContentWrapper">
    <bonus-items-holder>
        <bonus-item-heading class="active" data-lf-toggle>
            <arrow-icon></arrow-icon>
            <span>{{ $groupTitle }}</span>
            <span class="info"></span>
        </bonus-item-heading>
        <bonus-item-content-holder class="lfBonusRows">
            @if (!($totalPrefix ?? false))
                <div class="columnHeader"><span>{{ __('t_lifeforms.bonuses.total') }}</span></div>
            @endif
            @foreach ($bonusRows as $bonusRow)
                <inner-bonus-item-heading data-lf-row>
                    <arrow-icon></arrow-icon>
                    <span>{{ $bonusRow['label'] }}</span>
                    <span class="subCategoryBonus {{ $bonusRow['data']['total'] > 0 ? 'undermark' : '' }}">@if ($totalPrefix ?? false){{ __('t_lifeforms.bonuses.total') }}: @endif{{ \OGame\Facades\AppUtil::formatPercentTruncated($bonusRow['data']['total']) }}</span>
                </inner-bonus-item-heading>
                <bonus-item-content>
                    @if ($bonusRow['data']['planets'] === [])
                        <p class="smallFont">{{ __('t_lifeforms.bonuses.no_bonus') }}</p>
                    @else
                        <table cellpadding="0" cellspacing="0">
                            @foreach ($bonusRow['data']['planets'] as $planetRow)
                                <tr>
                                    <td colspan="3"><strong>{{ $planetRow['name'] }} [{{ $planetRow['coordinates'] }}]</strong></td>
                                    <td class="textRight"><strong>{{ \OGame\Facades\AppUtil::formatPercentTruncated($planetRow['total']) }}</strong></td>
                                </tr>
                                @foreach ($planetRow['rows'] as $researchRow)
                                    <tr>
                                        <td>{{ __('t_lifeforms.bonuses.slot') }} {{ $researchRow['slot'] }}</td>
                                        <td>{{ __('t_lifeforms.bonuses.level') }} {{ $researchRow['level'] }}</td>
                                        <td>{{ $researchRow['title'] }}</td>
                                        <td class="textRight">{{ \OGame\Facades\AppUtil::formatPercentTruncated($researchRow['value']) }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </table>
                    @endif
                </bonus-item-content>
            @endforeach
        </bonus-item-content-holder>
    </bonus-items-holder>
</div>
