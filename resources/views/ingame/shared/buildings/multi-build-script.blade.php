{{-- "+5" on building and research tiles: queues five levels at once through the page's build request URL. --}}
<script type="text/javascript">
    $(document).on('click', '.technology .icon button.buildmulti', function (event) {
        event.preventDefault();
        event.stopPropagation();
        if (typeof scheduleBuildListEntryUrl === 'undefined') {
            return;
        }
        $.ajax({
            url: scheduleBuildListEntryUrl,
            type: 'POST',
            dataType: 'json',
            data: {technologyId: $(this).data('technology'), levels: $(this).data('levels'), _token: token},
            success: function (json) {
                if (json.status === 'success') {
                    window.location.reload();
                } else if (json.message) {
                    fadeBox(json.message, true);
                }
            }
        });
    });
</script>
