/* MobileLayout part: 21-buildings-research-shipyard. Uses window.OGXMobile (00-core.js); act only while OGXMobile.isMobile(). */
(function (window, document) {
    'use strict';

    if (!window.OGXMobile || !window.jQuery) {
        return;
    }

    /*
     * Technology details panel: on phones it opens in the page flow above the tile grid, so bring it into view
     * after a tile was tapped. The panel's own script focuses the amount field, which would pop up the keyboard
     * on every tap; drop that focus (tapping the field still opens it).
     */
    window.jQuery(document).on('ajaxShowElement', function () {
        if (!window.OGXMobile.isMobile()) {
            return;
        }
        var amount = document.getElementById('build_amount');
        if (amount && document.activeElement === amount) {
            amount.blur();
        }
        var wrapper = document.getElementById('technologydetails_wrapper');
        if (!wrapper || !wrapper.getBoundingClientRect) {
            return;
        }
        var top = wrapper.getBoundingClientRect().top;
        if (top < 0 || top > window.innerHeight * 0.5) {
            wrapper.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    });
})(window, document);
