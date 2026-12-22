/* Lifeform module: phone layout of its pages, loaded by the MobileLayout module when both are enabled. Uses window.OGXMobile (MobileLayout 00-core.js); acts only while OGXMobile.isMobile(). */
(function (window, document) {
    'use strict';

    if (!window.OGXMobile) {
        return;
    }

    // Lifeform research: the choice panel of an empty research slot opens above the tier boxes, out of sight on a
    // phone once the tiers are stacked. Bring it into view after the page's own handler has shown it.
    document.addEventListener('click', function (e) {
        if (!window.OGXMobile.isMobile()) {
            return;
        }
        var tile = e.target.closest ? e.target.closest('#lfresearch li.technology[data-lf-details]') : null;
        if (!tile) {
            return;
        }
        var panel = document.getElementById(tile.getAttribute('data-lf-details'));
        if (panel && panel.offsetParent !== null) {
            panel.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    });
})(window, document);
