{{-- The banner beside the planet list, see BannerService. With several banners the browser switches between them. --}}
@inject('bannerService', 'OGame\Services\BannerService')
@php($currentBanners = $bannerService->current())
@if ($currentBanners !== [])
    <div id="bannerSkyscrapercomponent" class="">
        <div id="banner_skyscraper" class="desktop" name="banner_skyscraper">
            <div style="position: relative;">
                @foreach ($currentBanners as $banner)
                    <a class="js_eventBanner {{ $banner['title'] !== '' ? 'tooltipLeft' : '' }}" title="{{ $banner['title'] }}"
                       @if ($banner['url'] !== null) href="{{ $banner['url'] }}" @endif
                       @if (preg_match('~^https?://~i', (string)$banner['url'])) target="_blank" rel="noopener noreferrer" @endif
                       @if (!$loop->first) style="display: none;" @endif>
                        <img src="{{ $banner['image'] }}" alt="{{ $banner['title'] }}" style="max-width: 160px;">
                    </a>
                @endforeach
            </div>
        </div>
    </div>
    @if (count($currentBanners) > 1)
        <script type="text/javascript">
            (function () {
                var banners = document.querySelectorAll('#banner_skyscraper .js_eventBanner');
                var seconds = {{ $bannerService->seconds() }};
                function show(index) {
                    banners.forEach(function (banner, i) { banner.style.display = i === index ? '' : 'none'; });
                }
                if (seconds === 0) {
                    show(Math.floor(Math.random() * banners.length));
                    return;
                }
                // The clock decides whose turn it is, so changing pages does not start over at the first banner.
                function turn() { show(Math.floor(Date.now() / 1000 / seconds) % banners.length); }
                turn();
                setInterval(turn, 1000);
            })();
        </script>
    @endif
@endif
