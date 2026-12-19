{{-- Lifeform building or research box under the overview page's building or research box. --}}
@if ($kind === \OGame\Enums\LifeformQueueKind::Building)
    @include ('lifeform::overview-box', ['box_id' => 'productionboxlfbuildingcomponent', 'box_class' => 'productionboxlfbuilding', 'box_title' => __('t_lifeforms.overview.buildings_title'), 'box_item' => $boxes[\OGame\Enums\LifeformQueueKind::Building->value], 'idle_tooltip' => __('t_lifeforms.overview.buildings_idle_tooltip'), 'idle_text' => __('t_lifeforms.overview.buildings_idle'), 'idle_link' => __('t_lifeforms.overview.buildings_link')])
@else
    @include ('lifeform::overview-box', ['box_id' => 'productionboxlfresearchcomponent', 'box_class' => 'productionboxlfresearch', 'box_title' => __('t_lifeforms.overview.research_title'), 'box_item' => $boxes[\OGame\Enums\LifeformQueueKind::Research->value], 'idle_tooltip' => __('t_lifeforms.overview.research_idle_tooltip'), 'idle_text' => __('t_lifeforms.overview.research_idle'), 'idle_link' => __('t_lifeforms.overview.research_link'), 'box_url' => route('lifeform.research')])
@endif
