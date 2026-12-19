{{-- Details of a lifeform building or research, in the game's technology details panel (opened by the game's
     TechnologyDetails script from the tile, like on the other build pages). --}}
@php
    /** @var array<string, mixed> $row */
    $object = $row['object'];
    $isResearch = $kind === 'research';
    $price = $row['price'];
    $disabled = $row['refusal'] !== null || ($row['inactive'] ?? false);
    $buttonTitle = $row['refusal'] ?? (($row['inactive'] ?? false) ? __('t_lifeforms.page.inactive') : '');
@endphp
<div id="technologydetails" data-technology-id="{{ $object->id }}">
    <div class="sprite sprite_large lifeformsprite lifeformTech{{ $object->id }}">
        @if (!$isResearch)
            @php $hasRequirements = $object instanceof \OGame\GameObjects\Models\LifeformBuildingObject && $object->lifeformRequirements !== []; @endphp
            <button class="technology_tree {{ $hasRequirements ? '' : 'no_prerequisites' }} tooltip js_hideTipOnMobile overlay"
                    aria-label="{{ __('t_ingame.ajax_object.open_techtree') }}"
                    title="{{ $hasRequirements ? __('t_ingame.ajax_object.open_techtree') : __('t_ingame.ajax_object.no_requirements') }}"
                    data-target="{{ route('lifeform.techtree', ['tab' => 1, 'object_id' => $object->id]) }}">
                {{ __('t_ingame.ajax_object.techtree') }}
            </button>
        @endif
        @if ($activeQueueId !== null)
            <a role="button" href="javascript:void(0);" class="tooltip abort_link js_hideTipOnMobile" title=""
               onclick="lfCancelQueueItem({{ $activeQueueId }}, @js(__('t_lifeforms.page.cancel_question', ['title' => $object->title, 'level' => $activeQueueLevel]))); return false;"></a>
        @endif
    </div>

    <div class="content">
        <button class="close">✖</button>
        <h3>{{ $object->title }}</h3>

        <div class="information">
            <span class="level" data-value="{{ $row['next_level'] }}">
                {{ __('t_ingame.ajax_object.level') }} {{ $row['level'] }}
            </span>
            <ul class="narrow">
                <li class="build_duration"><strong>{{ __('t_ingame.ajax_object.production_duration') }}</strong>
                    <time class="value tooltip" datetime="{{ \OGame\Facades\AppUtil::formatDateTimeDuration($row['duration']) }}" title="">{{ \OGame\Facades\AppUtil::formatTimeDuration($row['duration']) }}</time>
                </li>
                @if (!$isResearch && ($row['energy_next'] ?? 0) > 0)
                    <li class="additional_energy_consumption"><strong>{{ __('t_ingame.ajax_object.energy_needed') }}</strong>
                        <span class="value tooltip" data-value="{{ $row['energy_next'] }}" title="">{{ \OGame\Facades\AppUtil::formatNumber($row['energy_next']) }}</span>
                    </li>
                @endif
                @if ($isResearch)
                    <li><strong>{{ __('t_lifeforms.page.population_required') }}:</strong>
                        <span class="value">{{ \OGame\Facades\AppUtil::formatNumber($row['population_required']) }}</span>
                    </li>
                    @if ($row['other_species'])
                        <li><strong>{{ __('t_lifeforms.page.species') }}:</strong> <span class="value">{{ $object->species->getName() }}</span></li>
                    @endif
                @endif
            </ul>

            <div class="costs">
                <p>{{ __('t_ingame.ajax_object.required_to_improve') }} {{ $row['next_level'] }}:</p>
                <ul class="ipiHintable" data-ipi-hint="">
                    @foreach (['metal', 'crystal', 'deuterium'] as $resource)
                        @if (!empty($price->{$resource}->get()))
                            <li class="resource {{ $resource }} icon tooltip js_hideTipOnMobile {{ $planet->{$resource}()->get() < $price->{$resource}->get() ? 'insufficient' : 'sufficient' }}"
                                data-value="{{ $price->{$resource}->get() }}"
                                aria-label="{{ $price->{$resource}->getFormattedLong() }} {{ __('t_ingame.ajax_object.' . $resource) }}"
                                title="{{ $price->{$resource}->getFormattedLong() }} {{ __('t_ingame.ajax_object.' . $resource) }}">
                                {{ $price->{$resource}->getFormatted() }}
                            </li>
                        @endif
                    @endforeach
                </ul>
            </div>

            <div class="build-it_wrap">
                <div class="ipiHintable" data-ipi-hint="">
                    <button class="upgrade" @if ($disabled) disabled @endif data-technology="{{ $object->id }}">
                        <span class="tooltip" title="{{ $buttonTitle }}">
                            {{ $isResearch ? __('t_lifeforms.page.research_button') : __('t_ingame.ajax_object.improve') }}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div class="description">
        <div class="txt_box">
            <button class="details tooltip js_hideTipOnMobile overlay" aria-label="{{ __('t_ingame.ajax_object.more_details') }}" title="{{ __('t_ingame.ajax_object.more_details') }}"
                    data-target="{{ route('lifeform.techtree', ['tab' => 2, 'object_id' => $object->id]) }}"
                    data-overlay-title="{{ $object->title }}"> ?
            </button>
            <span class="text">{!! $object->description !!}</span>
        </div>
    </div>
</div>
<script type="text/javascript">
    var showLifeformBonusCapReached = false
</script>
