/* Orion module: phone layout of its pages, loaded by the MobileLayout module when both are enabled. Uses window.OGXMobile (MobileLayout 00-core.js); acts only while OGXMobile.isMobile(). */
/*
 * Interstellar Anomaly Scanner page (/orion): scales the pixel scenes and marks the tables that orion.css
 * turns into stacked cells (each cell labelled with its column name, taken from the table's header row).
 */
(function (window, document) {
    'use strict';

    if (!window.OGXMobile || !document.getElementById('orioncomponent')) {
        return;
    }
    var OGXMobile = window.OGXMobile;

    var STACK_TABLES = [
        '#orioncomponent .orionCard table.orionTable',
        '#orionConversionEditor table.orionTable',
        '#orionConversionOverview table.orionTable'
    ].join(',');

    function stackTable(table) {
        var rows = table.rows;
        var head = null;
        for (var i = 0; i < rows.length; i++) {
            var cells = rows[i].cells;
            if (cells.length && Array.prototype.every.call(cells, function (c) { return c.tagName === 'TH'; })) {
                head = rows[i];
                break;
            }
        }
        if (!head) {
            return;
        }
        var labels = [];
        Array.prototype.forEach.call(head.cells, function (th) {
            for (var n = 0; n < (th.colSpan || 1); n++) {
                labels.push(th.textContent.trim());
            }
        });
        Array.prototype.forEach.call(rows, function (row) {
            if (row === head) {
                return;
            }
            var col = 0;
            Array.prototype.forEach.call(row.cells, function (td) {
                if ((td.colSpan || 1) === 1 && !td.hasAttribute('data-ogx-label')) {
                    td.setAttribute('data-ogx-label', labels[col] || '');
                }
                col += td.colSpan || 1;
            });
        });
        head.classList.add('ogx-orion-head');
        table.classList.add('ogx-orion-stack');
    }

    function apply(root) {
        if (!OGXMobile.isMobile()) {
            return;
        }
        (root || document).querySelectorAll(STACK_TABLES).forEach(stackTable);
    }

    function undo() {
        document.querySelectorAll('#orioncomponent table.ogx-orion-stack').forEach(function (table) {
            table.classList.remove('ogx-orion-stack');
        });
    }

    // Journey strip: 410 px wide on phones (640 px from 700 px up, where it fits as it is).
    OGXMobile.fit('#orioncomponent .orionJourney', { width: 410 });
    // Control Centre header picture. Its building details panel is reflowed by the generic panel rules
    // of MobileLayout 21-buildings-research-shipyard, so it is not scaled here.
    OGXMobile.fit('#orioncomponent .ccHeader', { width: 654 });
    // Mission details tables (rewards, fleets, waves) scroll sideways if a row is still too wide.
    OGXMobile.wrapScroll('#orioncomponent .orionMissionDetails > table.orionTable');

    OGXMobile.onContent(apply);
    OGXMobile.onChange(function (mobile) {
        if (mobile) {
            apply(document);
        } else {
            undo();
        }
    });
})(window, document);
