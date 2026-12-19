{{-- One lifeform building or research tile; a click opens its details panel. --}}
@php
    $status = $row['queued'] ? 'active' : (($row['inactive'] ?? false) ? 'off' : ($row['refusal'] !== null ? 'disabled' : 'on'));
    $title = $row['object']->title;
    if ($row['refusal'] !== null) {
        $title .= '<br/>' . $row['refusal'];
    }
    if ($row['other_species'] ?? false) {
        $title .= '<br/>' . $row['object']->species->getName();
    }
    if ($row['inactive'] ?? false) {
        $title .= '<br/>' . __('t_lifeforms.page.inactive');
    }
@endphp
<li class="technology lifeformTech{{ $row['object']->id }} tooltip js_hideTipOnMobile {{ ($row['other_species'] ?? false) ? 'otherSpecies' : '' }}"
    data-technology="{{ $row['object']->id }}"
    data-lf-details="lfdetails{{ $row['object']->id }}"
    data-status="{{ $status }}"
    title="{{ $title }}"
    aria-label="{{ $row['object']->title }}"
    style="cursor: pointer;">
    <span class="icon lifeformsprite sprite_medium medium lifeformTech{{ $row['object']->id }}">
        @if ($row['refusal'] === null)
            <button class="upgrade js_lf_upgrade" type="button" data-object-id="{{ $row['object']->id }}"
                    title="{{ $kind === 'building' ? __('t_lifeforms.page.improve') : __('t_lifeforms.page.research_button') }} {{ $row['object']->title }} {{ __('t_lifeforms.page.level') }} {{ $row['next_level'] }}"></button>
            @if (($row['multi_small'] ?? false) && !($row['inactive'] ?? false))
                <button class="buildmulti js_lf_upgrade" type="button" data-object-id="{{ $row['object']->id }}" data-levels="{{ \Modules\Lifeform\Services\LifeformQueueService::SMALL_MULTI_LEVELS }}"
                        title="{{ __('t_lifeforms.page.research_button') }} {{ $row['object']->title }} +{{ \Modules\Lifeform\Services\LifeformQueueService::SMALL_MULTI_LEVELS }}">+{{ \Modules\Lifeform\Services\LifeformQueueService::SMALL_MULTI_LEVELS }}</button>
            @endif
            @if (($row['multi'] ?? false) && !($row['inactive'] ?? false))
                <button class="buildmulti js_lf_upgrade" type="button" data-object-id="{{ $row['object']->id }}" data-levels="{{ \Modules\Lifeform\Services\LifeformQueueService::MULTI_BUILD_LEVELS }}" @if ($row['multi_small'] ?? false) style="top: 32px !important;" @endif
                        title="{{ $kind === 'building' ? __('t_lifeforms.page.improve') : __('t_lifeforms.page.research_button') }} {{ $row['object']->title }} +{{ \Modules\Lifeform\Services\LifeformQueueService::MULTI_BUILD_LEVELS }}">+{{ \Modules\Lifeform\Services\LifeformQueueService::MULTI_BUILD_LEVELS }}</button>
            @endif
        @endif
        @if ($row['queued'])
            <span class="targetlevel" data-value="{{ $row['next_level'] - 1 }}" data-bonus="0">{{ $row['next_level'] - 1 }}</span>
        @endif
        <span class="level" data-value="{{ $row['level'] }}" data-bonus="0">
            <span class="stockAmount">{{ $row['level'] }}</span>
            <span class="bonus"></span>
        </span>
    </span>
</li>
