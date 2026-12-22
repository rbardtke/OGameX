/*
 * MobileLayout core: window.OGXMobile, shared by every part of the module.
 * Files in resources/js are joined in name order (00 core, 10 frame, 20 economy, 30 fleet/galaxy/messages,
 * 40 touch and dialogs), then enabled modules' own resources/mobile/*.js. Each part keeps to its own file.
 *
 *   OGXMobile.isMobile()            true while the phone layout is active (below 900 px, not "Desktop view")
 *   OGXMobile.onChange(fn)          fn(isMobile) now and whenever the layout switches (rotation, resize)
 *   OGXMobile.onContent(fn)         fn(root) after page load and after every AJAX request that may have
 *                                   added markup (tabs, overlays, tooltips, event list)
 *   OGXMobile.fit(selector, opts)   scale matching elements down to their parent's width with CSS zoom
 *                                   (opts.width: natural width in px; default: the element's own width)
 *   OGXMobile.wrapScroll(selector)  wrap matching tables in a sideways-scrolling box
 *   OGXMobile.setDesktopView(bool)  switch this browser to the desktop page or back (reloads)
 *   OGXMobile.text(key)             a translated text from window.OGXMobileText
 *   OGXMobile.refresh(root)         re-run fits and content handlers now (for content inserted outside AJAX
 *                                   callbacks, e.g. after an animation)
 */
(function (window, document) {
    'use strict';

    var query = window.matchMedia('(max-width: 899px)');
    var changeHandlers = [];
    var contentHandlers = [];
    var fits = [];
    var scrollSelectors = [];

    function isMobile() {
        return query.matches && !document.documentElement.classList.contains('ogx-desktop-view');
    }

    function applyFit(el, opts) {
        var natural = opts.width || el.dataset.ogxNaturalWidth || 0;
        if (!natural) {
            el.style.zoom = '';
            natural = el.scrollWidth || el.offsetWidth;
            el.dataset.ogxNaturalWidth = natural;
        }
        natural = Number(natural);
        if (!isMobile()) {
            el.style.zoom = '';
            el.classList.remove('ogx-fit');
            return;
        }
        var parent = el.parentElement;
        var available = parent ? parent.clientWidth : window.innerWidth;
        var styles = parent ? window.getComputedStyle(parent) : null;
        if (styles) {
            available -= parseFloat(styles.paddingLeft) + parseFloat(styles.paddingRight);
        }
        available = Math.min(available, window.innerWidth);
        el.classList.add('ogx-fit');
        el.style.zoom = natural > available && available > 0 ? String(available / natural) : '';
    }

    function runFits(root) {
        fits.forEach(function (entry) {
            (root || document).querySelectorAll(entry.selector).forEach(function (el) {
                applyFit(el, entry.opts);
            });
        });
    }

    function wrapScroll(selector, root) {
        (root || document).querySelectorAll(selector).forEach(function (el) {
            if (!isMobile() || (el.parentElement && el.parentElement.classList.contains('ogx-scroll-x'))) {
                return;
            }
            var box = document.createElement('div');
            box.className = 'ogx-scroll-x';
            el.parentNode.insertBefore(box, el);
            box.appendChild(el);
        });
    }

    function contentChanged(root) {
        runFits(root);
        contentHandlers.forEach(function (fn) {
            try { fn(root || document); } catch (e) { if (window.console) { console.error(e); } }
        });
    }

    var OGXMobile = {
        isMobile: isMobile,
        onChange: function (fn) {
            changeHandlers.push(fn);
            fn(isMobile());
        },
        onContent: function (fn) {
            contentHandlers.push(fn);
            if (document.readyState !== 'loading') {
                fn(document);
            }
        },
        fit: function (selector, opts) {
            var entry = { selector: selector, opts: opts || {} };
            fits.push(entry);
            if (document.readyState !== 'loading') {
                document.querySelectorAll(selector).forEach(function (el) { applyFit(el, entry.opts); });
            }
        },
        wrapScroll: function (selector) {
            scrollSelectors.push(selector);
            OGXMobile.onContent(function (root) { wrapScroll(selector, root); });
        },
        setDesktopView: function (on) {
            try {
                if (on) { localStorage.setItem('ogx-desktop-view', '1'); } else { localStorage.removeItem('ogx-desktop-view'); }
            } catch (e) {}
            window.location.reload();
        },
        text: function (key) {
            return (window.OGXMobileText && window.OGXMobileText[key]) || key;
        },
        refresh: function (root) {
            contentChanged(root || document);
        }
    };
    window.OGXMobile = OGXMobile;

    var notify = function () {
        var mobile = isMobile();
        document.documentElement.classList.toggle('ogx-mobile', mobile);
        changeHandlers.forEach(function (fn) { fn(mobile); });
        runFits();
        if (mobile) {
            scrollSelectors.forEach(function (selector) { wrapScroll(selector, document); });
        }
    };
    if (query.addEventListener) { query.addEventListener('change', notify); } else { query.addListener(notify); }

    var resizeTimer;
    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () { runFits(); }, 150);
    });

    document.documentElement.classList.toggle('ogx-mobile', isMobile());

    var ready = function () {
        contentChanged(document);
        if (window.jQuery) {
            var timer;
            window.jQuery(document).ajaxComplete(function () {
                clearTimeout(timer);
                timer = setTimeout(function () { contentChanged(document); }, 50);
            });
        }
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ready);
    } else {
        ready();
    }
})(window, document);
