/* MobileLayout part: 30-fleet. Uses window.OGXMobile (00-core.js); act only while OGXMobile.isMobile(). */
(function (window, document) {
    'use strict';

    var OGXMobile = window.OGXMobile;
    if (!OGXMobile || !document.querySelector('#fleetdispatchcomponent, #movementcomponent')) {
        return;
    }

    // Fleet movement: the route track of an opened row (410 px of pictures) is scaled to the card width.
    OGXMobile.fit('#movementcomponent .fleetDetails .starStreak', { width: 412 });

    // The speed bar (PercentageBar) sizes its coloured fill in pixels from its own width. Step 2 is hidden
    // when the bar is built and the phone layout gives it a fluid width, so redraw the fill once step 2 is
    // shown, after each AJAX update and after a rotation.
    function redrawSpeedBar() {
        var bar = document.getElementById('speedPercentage');
        if (!bar || !window.jQuery || bar.offsetWidth === 0) {
            return;
        }
        var instance = window.jQuery(bar).data('percentageBarInstance');
        if (instance && typeof instance.updateBar === 'function') {
            instance.updateBar();
        }
    }

    var timer;
    function redrawSoon() {
        clearTimeout(timer);
        timer = setTimeout(redrawSpeedBar, 60);
    }

    var wasMobile = false;
    OGXMobile.onChange(function (mobile) {
        if (mobile || wasMobile) {
            redrawSoon();
        }
        wasMobile = mobile;
    });
    OGXMobile.onContent(function () {
        if (OGXMobile.isMobile()) {
            redrawSoon();
        }
    });
    window.addEventListener('resize', function () {
        if (OGXMobile.isMobile()) {
            redrawSoon();
        }
    });
    document.addEventListener('click', function (e) {
        if (OGXMobile.isMobile() && e.target.closest && e.target.closest('#continueToFleet2')) {
            setTimeout(redrawSpeedBar, 300);
        }
    }, true);
})(window, document);
