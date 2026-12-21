/* MobileLayout part: 41-dialogs. Uses window.OGXMobile (00-core.js); act only while OGXMobile.isMobile(). */
/*
 * Window shells (jQuery UI dialogs) are placed by 41-dialogs.css. This script only:
 * - switches dragging off while the phone layout is on (the window is pinned to the top; a drag would only
 *   blank its content until the mouse is released) and back on afterwards;
 * - lets jQuery UI place open windows again when the layout switches back to desktop (rotation, resize);
 * - scrolls a window back to its top when new content is loaded into it (directive chapters, note lists).
 */
(function (window, document) {
    'use strict';

    var OGXMobile = window.OGXMobile;
    var $ = window.jQuery;
    if (!OGXMobile || !$ || !$.ui || !$.ui.dialog) {
        return;
    }

    function openDialogs() {
        return $('.ui-dialog-content').filter(function () {
            return !!$(this).data('uiDialog') && $(this).dialog('isOpen');
        });
    }

    function pin($content) {
        if ($content.dialog('option', 'draggable')) {
            $content.data('ogxDraggable', true).dialog('option', 'draggable', false);
        }
    }

    function unpin($content) {
        if ($content.data('ogxDraggable')) {
            $content.removeData('ogxDraggable').dialog('option', 'draggable', true);
        }
        // Back to the desktop layout: let jQuery UI place the window for the wider screen.
        $content.dialog('option', 'position', $content.dialog('option', 'position'));
    }

    // Every window opened from now on.
    $(document).on('dialogopen.ogxDialogs', function (e) {
        if (OGXMobile.isMobile()) {
            pin($(e.target));
        }
    });

    // Content replaced in an open window (not just added to): start reading at its top.
    $(document).ajaxComplete(function () {
        if (!OGXMobile.isMobile()) {
            return;
        }
        setTimeout(function () {
            openDialogs().each(function () {
                var $wrapper = $(this).closest('.ui-dialog');
                var first = this.firstElementChild;
                var seen = $wrapper.data('ogxFirstChild');
                if (seen !== first) {
                    if (seen && !this.contains(seen)) {
                        $wrapper.scrollTop(0);
                    }
                    $wrapper.data('ogxFirstChild', first);
                }
            });
        }, 60);
    });

    var wasMobile = null;
    OGXMobile.onChange(function (mobile) {
        if (wasMobile === mobile) {
            return;
        }
        var first = wasMobile === null;
        wasMobile = mobile;
        openDialogs().each(function () {
            var $content = $(this);
            if (mobile) {
                pin($content);
            } else if (!first) {
                unpin($content);
            }
        });
    });
})(window, document);
