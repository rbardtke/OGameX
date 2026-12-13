{{-- Bonus rows with their account total; each row expands to the planets and research that add to it. --}}
<table class="list lfBonusRows" cellpadding="0" cellspacing="0" style="width: 100%;">
    <tr>
        <th></th>
        <th class="textRight">{{ __('t_lifeforms.bonuses.total') }}</th>
    </tr>
    @foreach ($bonusRows as $bonusRow)
        <tr>
            <td colspan="2" style="padding: 0;">
                <details>
                    <summary style="cursor: pointer; display: flex; justify-content: space-between; padding: 2px 4px;">
                        <span>{{ $bonusRow['label'] }}</span>
                        <span class="{{ $bonusRow['data']['total'] > 0 ? 'undermark' : '' }}">{{ \OGame\Facades\AppUtil::formatPercentTruncated($bonusRow['data']['total']) }}</span>
                    </summary>
                    @if ($bonusRow['data']['planets'] === [])
                        <p class="smallFont" style="padding: 2px 12px;">{{ __('t_lifeforms.bonuses.no_bonus') }}</p>
                    @else
                        <table cellpadding="0" cellspacing="0" style="width: 100%; margin: 2px 0 6px;">
                            @foreach ($bonusRow['data']['planets'] as $planetRow)
                                <tr>
                                    <td colspan="3" style="padding-left: 12px;"><strong>{{ $planetRow['name'] }} [{{ $planetRow['coordinates'] }}]</strong></td>
                                    <td class="textRight"><strong>{{ \OGame\Facades\AppUtil::formatPercentTruncated($planetRow['total']) }}</strong></td>
                                </tr>
                                @foreach ($planetRow['rows'] as $researchRow)
                                    <tr class="smallFont">
                                        <td style="padding-left: 24px;">{{ __('t_lifeforms.bonuses.slot') }} {{ $researchRow['slot'] }}</td>
                                        <td>{{ __('t_lifeforms.bonuses.level') }} {{ $researchRow['level'] }}</td>
                                        <td>{{ $researchRow['title'] }}</td>
                                        <td class="textRight">{{ \OGame\Facades\AppUtil::formatPercentTruncated($researchRow['value']) }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </table>
                    @endif
                </details>
            </td>
        </tr>
    @endforeach
</table>
