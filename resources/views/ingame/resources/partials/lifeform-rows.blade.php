@foreach ($lifeform_rows as $lifeform_row)
    <tr class="{{ $loop->iteration % 2 == 0 ? 'alt' : '' }}">
        <td class="label">
            {{ $lifeform_row['title'] }} ({{ __('t_ingame.resource_settings.level') }} {{ $lifeform_row['level'] }})
        </td>
        <td>
        </td>
        @foreach (['metal', 'crystal', 'deuterium', 'energy'] as $resource)
            <td class="{{ $lifeform_row['production']->{$resource}->get() > 0 ? 'undermark' : ($lifeform_row['production']->{$resource}->get() < 0 ? 'overmark' : 'normalmark') }}">
                <span class="tooltipCustom" title="{{ $lifeform_row['production']->{$resource}->getFormattedFull() }}">
                    {{ \OGame\Facades\AppUtil::formatNumberMillions(abs($lifeform_row['production']->{$resource}->get())) }}
                </span>
            </td>
        @endforeach
        <td>
        </td>
    </tr>
@endforeach
