/* MobileLayout part: 42-shop-merchant. Uses window.OGXMobile (00-core.js); act only while OGXMobile.isMobile(). */
(function (window, document) {
    'use strict';

    var OGXMobile = window.OGXMobile;
    if (!OGXMobile) {
        return;
    }

    // Shop and inventory item sliders are not scaled: 42-shop-merchant.css lists their items 3 per row on phones.

    // Merchant header (overview quadrants and the merchant pictures): a 654 px sprite scene.
    OGXMobile.fit('#traderOverviewcomponent #planet', { width: 654 });

    // The scrap merchant's ships / defence slider is not scaled either: a plain grid on phones (CSS).

    // Resource market trade overlay (6-column table): scrolls sideways inside the dialog if it doesn't fit.
    OGXMobile.wrapScroll('#merchanttable');

    // The merchants are switched in place: their content arrives after the header animation, later than the
    // AJAX hook of 00-core. Re-run the fits (via the core's resize handler) once the new content is in.
    function watchTraderContent() {
        var box = document.getElementById('js_traderContent');
        if (!box || !window.MutationObserver) {
            return;
        }
        new MutationObserver(function () {
            if (OGXMobile.isMobile()) {
                window.dispatchEvent(new Event('resize'));
            }
        }).observe(box, { childList: true });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', watchTraderContent);
    } else {
        watchTraderContent();
    }

    // The item details open in the header picture, far above the tapped tile on a phone: bring them into view.
    document.addEventListener('click', function (e) {
        if (!OGXMobile.isMobile() || document.body.id !== 'shop' || !e.target.closest || !e.target.closest('.js_itemTile')) {
            return;
        }
        window.setTimeout(function () {
            var detail = document.getElementById('detail');
            if (detail && detail.offsetParent !== null) {
                detail.scrollIntoView({ block: 'start', behavior: 'smooth' });
            }
        }, 0);
    });
})(window, document);
