/* MobileLayout part: 32-messages-social. Uses window.OGXMobile (00-core.js); act only while OGXMobile.isMobile(). */
(function (window, document) {
    'use strict';

    var OGXMobile = window.OGXMobile;
    if (!OGXMobile) {
        return;
    }

    var PAGES = ['messages', 'alliance', 'highscore', 'buddies', 'preferences', 'characterclassselection', 'premium', 'chat'];
    var page = document.body ? document.body.id : '';
    var onPage = PAGES.indexOf(page) !== -1;

    // Tab rows that scroll sideways (class only; the CSS rule sits inside the mobile media query).
    var TABROWS = [
        '#messages ul.tabs_btn',
        '#messages ul.subtabs',
        '#highscore #typeButtons',
        '#alliance #tab-ally',
        '#alliance #tabs_text',
        '#preferences #content ul.tabsbelow'
    ].join(', ');

    // Wide tables: sideways scroll box instead of a wider page.
    var SCROLL_TABLES = [
        '#alliance #middle table:not(#broadcastTable):not(#broadcastTable table):not(.settings_table)',
        '#highscore #middle table',
        '#buddies #middle table',
        '#chat #middle table'
    ].join(', ');

    function markTabRows(root) {
        (root || document).querySelectorAll(TABROWS).forEach(function (el) {
            el.classList.add('ogx-tabrow');
        });
    }

    // Same box as OGXMobile.wrapScroll, but also run when the layout switches to mobile (rotation).
    function wrapTables(root) {
        (root || document).querySelectorAll(SCROLL_TABLES).forEach(function (el) {
            if (el.parentElement && el.parentElement.classList.contains('ogx-scroll-x')) {
                return;
            }
            var box = document.createElement('div');
            box.className = 'ogx-scroll-x';
            el.parentNode.insertBefore(box, el);
            box.appendChild(el);
        });
    }

    function scrollActiveTabsIntoView(root) {
        (root || document).querySelectorAll('.ogx-tabrow').forEach(function (row) {
            if (row.dataset.ogxScrolled) {
                return;
            }
            var active = row.querySelector('.ui-tabs-active, .aktiv, .active, .selected');
            if (!active || row.scrollWidth <= row.clientWidth) {
                return;
            }
            row.dataset.ogxScrolled = '1';
            var offset = active.getBoundingClientRect().left - row.getBoundingClientRect().left + row.scrollLeft;
            row.scrollLeft = Math.max(0, offset - (row.clientWidth - active.offsetWidth) / 2);
        });
    }

    if (onPage) {
        OGXMobile.onContent(function (root) {
            if (!OGXMobile.isMobile()) {
                return;
            }
            markTabRows(root);
            wrapTables(root);
            scrollActiveTabsIntoView(root);
        });
        OGXMobile.onChange(function (mobile) {
            if (mobile && document.readyState !== 'loading') {
                markTabRows(document);
                wrapTables(document);
            }
        });
    }

    // Message detail (espionage and other reports): the custom scroll box catches touch drags, so the
    // dialog would not scroll under the finger. On phones it is removed and the dialog scrolls instead;
    // it comes back when the layout switches to desktop.
    function releaseDetailScroll(root) {
        var $ = window.jQuery;
        if (!$ || !$.fn || !$.fn.mCustomScrollbar) {
            return;
        }
        (root || document).querySelectorAll('.detail_msg .detail_msg_ctn.mCustomScrollbar').forEach(function (el) {
            $(el).mCustomScrollbar('destroy');
            el.dataset.ogxScrollReleased = '1';
        });
    }

    function restoreDetailScroll() {
        var $ = window.jQuery;
        if (!$ || !$.fn || !$.fn.mCustomScrollbar) {
            return;
        }
        document.querySelectorAll('.detail_msg .detail_msg_ctn[data-ogx-scroll-released]').forEach(function (el) {
            delete el.dataset.ogxScrollReleased;
            $(el).css('height', $(window).height() - 200).mCustomScrollbar({ theme: 'ogame' });
        });
    }

    OGXMobile.onContent(function (root) {
        if (OGXMobile.isMobile()) {
            releaseDetailScroll(root);
        }
    });
    OGXMobile.onChange(function (mobile) {
        if (document.readyState === 'loading') {
            return;
        }
        if (mobile) {
            releaseDetailScroll(document);
        } else {
            restoreDetailScroll();
        }
    });

    // Combat reports keep their pixel layout and are scaled to the dialog / page width.
    // On screens narrower than one 326 px column they are scaled down instead of overflowing.
    OGXMobile.fit('.detail_msg .detailReport .resourcedisplay, .detail_msg .detailReport .combat_participant', { width: 326 });
})(window, document);
