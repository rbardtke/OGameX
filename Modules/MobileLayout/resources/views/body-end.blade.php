{{-- MobileLayout: phone-only markup (hidden on desktop by the stylesheet) and the module script. --}}
@if ($area === 'ingame')
    @include('mobilelayout::partials.ingame')
@else
    @include('mobilelayout::partials.outgame')
@endif
<script>
    window.OGXMobileText = {!! json_encode(__('mobilelayout::t_mobilelayout.js')) !!};
</script>
<script src="{{ \Modules\MobileLayout\Services\MobileAssets::url($area, 'js') }}"></script>
