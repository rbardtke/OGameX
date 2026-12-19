{{-- Tech tree of a lifeform building: the building and the lifeform buildings it requires. --}}
@php
    /** @var \OGame\GameObjects\Models\Abstracts\LifeformObject $object */
    /** @var list<array{object: \OGame\GameObjects\Models\Abstracts\LifeformObject, required: int, current: int}> $requirements */
    $columns = max(1, count($requirements));
    $graphId = 'lf' . $object->id;
@endphp
<div id="technologytree" data-title="{{ __('t_ingame.techtree.page_title') }} - {{ $object->title }}">
    @include('lifeform::techtree.nav', ['currentAction' => 'technologytree', 'objectId' => $object->id, 'isBuilding' => true])
    <div class="content technologytree">
        @if ($requirements !== [])
            <div class="graph columns_{{ $columns }}" data-id="{{ $graphId }}">
                <div class="techWrapper depth0 clearfix">
                    @include('lifeform::techtree.node', ['node' => $object, 'required' => 0, 'current' => $level])
                </div>
                <div class="techWrapper depth1 clearfix">
                    @foreach ($requirements as $requirement)
                        @include('lifeform::techtree.node', ['node' => $requirement['object'], 'required' => $requirement['required'], 'current' => $requirement['current']])
                    @endforeach
                </div>
            </div>
        @else
            <p class="hint">{{ __('t_ingame.techtree.no_requirements') }}</p>
        @endif
    </div>
    <script>
        var endpoints = [
            "t{{ $object->id }}l0",
            @foreach ($requirements as $requirement)
                "t{{ $requirement['object']->id }}l{{ $requirement['required'] }}",
            @endforeach
        ];
        var connections = [
            @foreach ($requirements as $requirement)
                {"source":"t{{ $requirement['object']->id }}l{{ $requirement['required'] }}","target":"t{{ $object->id }}l0","label":"{{ $requirement['current'] >= $requirement['required'] ? $requirement['required'] : $requirement['current'] . '/' . $requirement['required'] }}","paintStyle":"{{ $requirement['current'] >= $requirement['required'] ? 'hasRequirements' : 'hasNotRequirements' }}"},
            @endforeach
        ];
        (function ($) {
            initTechtree("{{ $graphId }}")
        })(jQuery);
    </script>
</div>
<script type="text/javascript">
    $(function () {
        initOverlayName();
    });
</script>
