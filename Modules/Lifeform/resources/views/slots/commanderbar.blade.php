{{-- Lifeform icon of the commander bar (planets only): link to the lifeform page, the active species as tooltip. --}}
<div id="lifeform" class="fleft">
    <a href="{{ route('lifeform.index') }}" class="tooltipHTML js_hideTipOnMobile ipiHintable"
       title="{{ __('t_lifeforms.page.title') }}|{{ $species->getName() }}" data-ipi-hint="ipiLifeformSettings">
        <div class="resourceIcon population"></div>
    </a>
</div>
