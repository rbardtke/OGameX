{{-- One node of a lifeform tech tree. --}}
<div class="techtreeNode">
    <div class="techImage js_hideTipOnMobile tooltipHTML tech{{ $node->id }} techt{{ $node->id }}l{{ $required }} {{ $current >= $required ? 'built' : 'notBuilt' }}"
         title="{{ $node->title }} {{ __('t_ingame.techtree.level') }} ({{ $required }})|{{ $node->description }}">
        <a href="{{ route('lifeform.techtree', ['tab' => 1, 'object_id' => $node->id]) }}"
           class="lifeformsprite sprite_small small overlay lifeformTech{{ $node->id }}"
           data-overlay-same="true"
           data-tech-id="{{ $node->id }}"
           data-tech-name="{{ $node->title }}"
           data-tech-type="Type Buildings"></a>
    </div>
</div>
