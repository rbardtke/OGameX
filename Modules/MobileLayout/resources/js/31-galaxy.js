/* MobileLayout part: 31-galaxy. Uses window.OGXMobile (00-core.js); act only while OGXMobile.isMobile(). */
/*
 * Galaxy page. On desktop a click on another player's planet or moon image sends espionage probes at once
 * (onclick="sendShips(6, ...)"), while hovering shows its tooltip. On a phone the tap that opens the tooltip
 * would also send the probes, so the image's onclick is parked while the phone layout is active.
 * Espionage stays available through the eye icon in the action column and the "Espionage" link in the tooltip.
 */
(function (window, document) {
    'use strict';

    if (!window.OGXMobile || !document.getElementById('galaxyContent')) {
        return;
    }

    var SELECTOR = '#galaxyContent .cellPlanet > a, #galaxyContent .cellMoon > a';

    function park(root) {
        (root || document).querySelectorAll(SELECTOR).forEach(function (a) {
            var handler = a.getAttribute('onclick');
            if (handler && handler.trim() !== '') {
                a.setAttribute('data-ogx-onclick', handler);
                a.removeAttribute('onclick');
            }
        });
    }

    function restore() {
        document.querySelectorAll('#galaxyContent [data-ogx-onclick]').forEach(function (a) {
            a.setAttribute('onclick', a.getAttribute('data-ogx-onclick'));
            a.removeAttribute('data-ogx-onclick');
        });
    }

    window.OGXMobile.onChange(function (mobile) {
        if (mobile) {
            park(document);
        } else {
            restore();
        }
    });

    window.OGXMobile.onContent(function () {
        if (window.OGXMobile.isMobile()) {
            park(document);
        }
    });
})(window, document);
