<form method="POST" action="{{ route('lifeform.addbuildrequest') }}" id="lfUpgradeForm" style="display: none;">
    @csrf
    <input type="hidden" name="return" value="{{ $returnTo ?? 'buildings' }}">
    <input type="hidden" name="object_id" value="">
    <input type="hidden" name="levels" value="1">
</form>
<script type="text/javascript">
    $(function () {
        // OGameX hides plain selects until its dropdown script has styled them.
        if (typeof $.fn.ogameDropDown === 'function') {
            $('#lfdetails_wrapper select').ogameDropDown();
        }
        // A tile click opens its details panel (one at a time); the upgrade button queues the next level.
        $('li.technology[data-lf-details]').on('click', function (e) {
            if ($(e.target).closest('.js_lf_upgrade').length) {
                return;
            }
            var panel = $('#' + $(this).data('lf-details'));
            var open = panel.is(':visible');
            $('.lfdetails').hide();
            if (!open) {
                panel.show();
            }
        });
        $('.js_lf_upgrade').on('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var form = $('#lfUpgradeForm');
            form.find('input[name="object_id"]').val($(this).data('object-id'));
            form.find('input[name="levels"]').val($(this).data('levels') || 1);
            form.submit();
        });
    });
</script>
