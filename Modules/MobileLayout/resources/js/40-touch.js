/* MobileLayout part: 40-touch. Uses window.OGXMobile (00-core.js); act only while OGXMobile.isMobile(). */
(function (window, document) {
    'use strict';

    var OGXMobile = window.OGXMobile;
    if (!OGXMobile || !window.matchMedia) {
        return;
    }

    var coarse = window.matchMedia('(pointer: coarse)');
    var body = document.body;
    // The in-game layout hard-codes body.no-touch. Only swap it on pages that start out that way.
    var swaps = !!(body && body.classList.contains('no-touch'));
    var tippedPadding = null;

    function touchMode() {
        return OGXMobile.isMobile() && coarse.matches;
    }

    // Touch phone layout: body.touch instead of body.no-touch, so OGame's .no-touch :hover effects stay off
    // and do not stick after a tap. Desktop view or a mouse gets no-touch back.
    function applyTouchClass() {
        if (!swaps) {
            return;
        }
        var on = touchMode();
        body.classList.toggle('touch', on);
        body.classList.toggle('no-touch', !on);
    }

    // Tipped keeps tooltips inside the viewport with a 5 px margin. The phone layout uses 8 px.
    // The containment object is shared by every tooltip, so this also applies to tooltips that already exist.
    function applyTooltipMargin() {
        var Tipped = window.Tipped;
        var base = Tipped && Tipped.Skins && Tipped.Skins.base;
        if (!base || !base.containment) {
            return;
        }
        if (tippedPadding === null) {
            tippedPadding = base.containment.padding;
        }
        base.containment.padding = OGXMobile.isMobile() ? 8 : tippedPadding;
    }

    // Some views put the tooltip text in data-tooltip-title (artefact shop, merchant item boxes, wreck field
    // ships), which initTooltips() never reads, so those boxes show nothing. In the phone layout, where a tap is
    // the only way to read an item, copy the text to the title attribute that initTooltips() reads on the first
    // touch. Copies are marked and removed again when the page switches back to the desktop layout.
    var TOOLTIP_CLASSES = ['tooltip', 'tooltipHTML', 'tooltipRight', 'tooltipLeft', 'tooltipBottom', 'tooltipClose',
        'tooltipCustom', 'tooltipPremium'];
    var dataTitleSelector = TOOLTIP_CLASSES.map(function (c) {
        return '.' + c + '[data-tooltip-title]';
    }).join(', ');

    function copyDataTitles(root) {
        if (!OGXMobile.isMobile()) {
            return;
        }
        (root || document).querySelectorAll(dataTitleSelector).forEach(function (el) {
            var text = el.getAttribute('data-tooltip-title');
            var copied = el.getAttribute('data-ogx-title');
            // Tipped empties the title once it has built the tooltip, so the copy is remembered separately.
            if (!text || copied === text) {
                return;
            }
            if (copied === null && (el.getAttribute('title') || '').trim() !== '') {
                return;
            }
            if (copied !== null && typeof window.removeTooltip === 'function') {
                // The box was refilled with another item: drop the tooltip built from the old text.
                window.removeTooltip(el);
            }
            el.setAttribute('title', text);
            el.setAttribute('data-ogx-title', text);
            if (window.jQuery) {
                // Lets initTooltips() build the tooltip if it already gave up on the empty title.
                window.jQuery(el).removeData('tooltipLoaded');
            }
        });
    }

    function removeDataTitles() {
        document.querySelectorAll('[data-ogx-title]').forEach(function (el) {
            var title = el.getAttribute('title');
            if (title === '' || title === el.getAttribute('data-ogx-title')) {
                el.removeAttribute('title');
            }
            el.removeAttribute('data-ogx-title');
        });
    }

    function apply() {
        applyTouchClass();
        applyTooltipMargin();
        if (OGXMobile.isMobile()) {
            copyDataTitles(document);
        } else {
            removeDataTitles();
        }
    }

    OGXMobile.onContent(copyDataTitles);
    OGXMobile.onChange(apply);
    if (coarse.addEventListener) {
        coarse.addEventListener('change', apply);
    } else if (coarse.addListener) {
        coarse.addListener(apply);
    }
})(window, document);
