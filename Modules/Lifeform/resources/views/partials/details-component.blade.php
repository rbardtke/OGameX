{{-- The game's technology details panel on the lifeform pages: a tile click loads the details from
     lifeform.details, the panel's button queues the next level through lifeform.ajaxbuild. --}}
<div id="technologydetailscomponent" class="technologydetails injectedComponent parent lifeform">
    <script type="text/javascript">
        var scheduleBuildListEntryUrl = '{{ route('lifeform.ajaxbuild') }}';
        var planetMoveInProgress = false;
        var lastBuildingSlot = {"showWarning": false, "shouldWarnForTechnologyId": function () { return false; }};
        var showLifeformBonusCapReached = false;
        var LOCA_ERROR_INQUIRY_NOT_WORKED_TRYAGAIN = @json(__('t_ingame.buildings.last_inquiry_error'));
        var loca = {!! json_encode([
            'LOCA_ALL_NOTICE' => __('t_ingame.buildings.loca_notice'),
            'LOCA_ALL_NETWORK_ATTENTION' => __('t_ingame.shared.caution'),
            'locaDemolishStructureQuestion' => __('t_ingame.buildings.loca_demolish'),
            'LOCA_ALL_YES' => __('t_ingame.shared.yes'),
            'LOCA_ALL_NO' => __('t_ingame.shared.no'),
            'LOCA_LIFEFORM_BONUS_CAP_REACHED_WARNING' => __('t_ingame.buildings.loca_lifeform_cap'),
        ]) !!};

        var technologyDetails = new TechnologyDetails({
            technologyDetailsEndpoint: "{{ route('lifeform.details') }}",
            selectCharacterClassEndpoint: '',
            deselectCharacterClassEndpoint: '',
            loca: loca
        });
        technologyDetails.init();
    </script>
</div>
