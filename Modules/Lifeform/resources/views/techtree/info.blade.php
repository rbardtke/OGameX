{{-- Technical information of a lifeform building or research (the panel's "more details"). --}}
<div id="technologytree" data-title="{{ __('t_ingame.techtree.page_title') }} - {{ $object->title }}">
    @include('lifeform::techtree.nav', ['currentAction' => 'technologyinformation', 'objectId' => $object->id, 'isBuilding' => $isBuilding])
    <div class="content technologyinformation">
        <div class="lifeformsprite sprite_large large lifeformTech{{ $object->id }}" style="float: left; margin: 0 10px 10px 0;"></div>
        <div class="information">
            <p>{!! nl2br(e($object->description_long !== '' ? $object->description_long : $object->description)) !!}</p>
        </div>
    </div>
</div>
<script type="text/javascript">
    $(function () {
        initOverlayName();
    });
</script>
