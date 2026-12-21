/* MobileLayout part: 10-frame. Uses window.OGXMobile (00-core.js); act only while OGXMobile.isMobile(). */
/*
 * The phone frame: a fixed top bar (menu, current planet, fleet events), the left menu and the planet list as
 * drawers. The game's own blocks (menu, officers, player links, admin bar, planet list) are moved into the drawers
 * while the phone layout is active and put back where they were when it ends (rotation, resize).
 */
(function (window, document) {
    'use strict';

    var OGX = window.OGXMobile;
    if (!OGX) {
        return;
    }

    var html = document.documentElement;
    var $id = function (id) { return document.getElementById(id); };

    // "Mobile view" button: only in "Desktop view" on a small screen, where the phone layout is switched off.
    (function () {
        var btn = $id('ogx-mobile-view-btn');
        if (!btn || !html.classList.contains('ogx-desktop-view') || !window.screen || window.screen.width >= 900) {
            return;
        }
        // The desktop page (1024 px or wider) is zoomed out to the screen: scale the button so it stays readable.
        var scale = Math.max(1, Math.max(1024, window.innerWidth) / window.screen.width);
        btn.style.fontSize = Math.round(13 * scale) + 'px';
        btn.style.left = Math.round(10 * scale) + 'px';
        btn.style.bottom = Math.round(30 * scale) + 'px';
        btn.textContent = OGX.text('mobile_view');
        btn.hidden = false;
        btn.addEventListener('click', function () { OGX.setDesktopView(false); });
    })();

    var topbar = $id('ogx-topbar');
    var menuDrawer = $id('ogx-menu-drawer');
    var planetDrawer = $id('ogx-planet-drawer');
    if (!topbar || !menuDrawer || !planetDrawer) {
        return;
    }

    // Blocks moved into the drawers, in drawer order. Each keeps a placeholder at its original place.
    var moves = [
        { id: 'ipimenucomponent', into: 'ogx-menu-slots' },
        { id: 'toolbarcomponent', into: 'ogx-menu-slots' },
        { id: 'commandercomponent', into: 'ogx-menu-slots' },
        { id: 'headerbarcomponent', into: 'ogx-menu-slots' },
        { id: 'advicebarcomponent', into: 'ogx-menu-slots' },
        { id: 'adminbar', into: 'ogx-menu-slots' },
        { id: 'planetbarcomponent', into: 'ogx-planet-slots' }
    ];
    var moved = false;

    function moveIn() {
        if (moved) {
            return;
        }
        moves.forEach(function (m) {
            var el = $id(m.id);
            var target = $id(m.into);
            if (!el || !target) {
                return;
            }
            if (!m.placeholder) {
                m.placeholder = document.createComment('ogx:' + m.id);
            }
            el.parentNode.insertBefore(m.placeholder, el);
            target.appendChild(el);
            m.el = el;
        });
        moved = true;
    }

    function moveOut() {
        if (!moved) {
            return;
        }
        moves.forEach(function (m) {
            if (m.el && m.placeholder && m.placeholder.parentNode) {
                m.placeholder.parentNode.insertBefore(m.el, m.placeholder);
                m.placeholder.parentNode.removeChild(m.placeholder);
            }
        });
        moved = false;
    }

    // Drawers.
    var menuBtn = $id('ogx-menu-btn');
    var planetBtn = $id('ogx-planet-btn');
    var eventsBtn = $id('ogx-events-btn');

    function setOpen(drawer, button, open) {
        drawer.classList.toggle('ogx-open', open);
        drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function closeDrawers() {
        setOpen(menuDrawer, menuBtn, false);
        setOpen(planetDrawer, planetBtn, false);
        html.classList.remove('ogx-drawer-open');
    }

    function openDrawer(drawer, button) {
        var wasOpen = drawer.classList.contains('ogx-open');
        closeDrawers();
        if (wasOpen || !OGX.isMobile()) {
            return;
        }
        setOpen(drawer, button, true);
        html.classList.add('ogx-drawer-open');
        if (drawer === planetDrawer) {
            var current = planetDrawer.querySelector('.ogx-current');
            if (current) {
                // Centre the current planet in the drawer (not scrollIntoView: that may scroll the page too).
                var r = current.getBoundingClientRect();
                var d = planetDrawer.getBoundingClientRect();
                planetDrawer.scrollTop += r.top - d.top - (d.height - r.height) / 2;
            }
        }
    }

    menuBtn.addEventListener('click', function () { openDrawer(menuDrawer, menuBtn); });
    planetBtn.addEventListener('click', function () { openDrawer(planetDrawer, planetBtn); });
    $id('ogx-backdrop').addEventListener('click', closeDrawers);
    document.querySelectorAll('.ogx-drawer-close').forEach(function (b) { b.addEventListener('click', closeDrawers); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && html.classList.contains('ogx-drawer-open')) {
            closeDrawers();
        }
    });
    // Links that open a dialog (notes, search, server settings, ...) close the drawer so the dialog is in view.
    menuDrawer.addEventListener('click', function (e) {
        var link = e.target.closest ? e.target.closest('a.overlay') : null;
        if (link) {
            closeDrawers();
        }
    });

    var desktopLink = $id('ogx-desktop-view-link');
    if (desktopLink) {
        desktopLink.textContent = OGX.text('desktop_view');
        desktopLink.addEventListener('click', function (e) {
            e.preventDefault();
            OGX.setDesktopView(true);
        });
    }

    // Planet button: picture, name and coordinates of the current planet or moon.
    function meta(name) {
        var el = document.querySelector('meta[name="' + name + '"]');
        return el ? el.getAttribute('content') : '';
    }

    function fillPlanetButton() {
        var id = meta('ogame-planet-id');
        var pattern = new RegExp('[?&]cp=' + id + '(&|$)');
        var link = null;
        document.querySelectorAll('#planetList a.planetlink, #planetList a.moonlink').forEach(function (a) {
            if (!link && id && pattern.test(a.getAttribute('href') || '')) {
                link = a;
            }
        });
        if (!link) {
            link = document.querySelector('#planetList a.planetlink');
        }
        var name = meta('ogame-planet-name');
        var coords = meta('ogame-planet-coordinates');
        if (link) {
            var img = link.querySelector('img');
            if (img) {
                $id('ogx-planet-pic').src = img.getAttribute('src');
                planetBtn.classList.toggle('ogx-moon', link.classList.contains('moonlink'));
            }
            var row = link.closest('.smallplanet');
            if (row) {
                row.classList.add('ogx-current');
            }
            if (!name) {
                var n = link.querySelector('.planet-name');
                name = n ? n.textContent : '';
            }
        }
        $id('ogx-planet-name').textContent = (name || '').trim();
        $id('ogx-planet-coords').textContent = coords ? '[' + coords + ']' : '';
    }

    // Fleet events button: opens the game's own event list under the top bar; mirrors the mission count.
    function eventsOpen() {
        var box = $id('eventboxContent');
        return !!(box && box.style.display !== 'none' && box.offsetParent !== null);
    }

    eventsBtn.addEventListener('click', function () {
        closeDrawers();
        if (typeof window.toggleEvents !== 'function') {
            return;
        }
        var open = eventsOpen();
        window.toggleEvents();
        eventsBtn.setAttribute('aria-expanded', open ? 'false' : 'true');
        if (!open) {
            var box = $id('eventlistcomponent') || $id('eventboxContent');
            if (box) {
                var top = box.getBoundingClientRect().top + window.pageYOffset - topbar.offsetHeight - 4;
                window.scrollTo(0, Math.max(0, top));
            }
        }
    });

    function syncEventCount() {
        var count = $id('ogx-events-count');
        var filled = $id('eventboxFilled');
        var list = filled ? filled.querySelector('.event_list') : null;
        var n = 0;
        if (list && filled.style.display !== 'none') {
            // "3 missions: ..." (the galaxy page shows the next event's countdown instead: no count there).
            var match = /^\s*(\d+)\s/.exec(list.textContent || '');
            n = match ? parseInt(match[1], 10) : 0;
        }
        count.textContent = n > 0 ? String(n) : '';
        count.hidden = n <= 0;
        var alert = $id('attack_alert');
        eventsBtn.classList.toggle('ogx-hostile', !!(alert && alert.classList.contains('soon')));
    }

    var observer = null;

    function watchEvents() {
        var box = $id('messages_collapsed');
        if (!box || observer || !window.MutationObserver) {
            return;
        }
        observer = new MutationObserver(syncEventCount);
        observer.observe(box, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class'] });
    }

    OGX.onChange(function (mobile) {
        if (mobile) {
            moveIn();
            fillPlanetButton();
            syncEventCount();
            watchEvents();
        } else {
            closeDrawers();
            moveOut();
        }
    });
})(window, document);
