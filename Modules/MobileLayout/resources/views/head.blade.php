{{-- MobileLayout: phones get their real width; "Desktop view" (saved per browser) keeps the 1000 px desktop page. --}}
<meta name="viewport" id="ogx-viewport" content="width=device-width, initial-scale=1">
<script>
    (function () {
        try {
            if (localStorage.getItem('ogx-desktop-view') === '1') {
                document.getElementById('ogx-viewport').setAttribute('content', 'width=1024');
                document.documentElement.className += ' ogx-desktop-view';
            }
        } catch (e) {}
    })();
</script>
<link rel="stylesheet" href="{{ \Modules\MobileLayout\Services\MobileAssets::url($area, 'css') }}">
