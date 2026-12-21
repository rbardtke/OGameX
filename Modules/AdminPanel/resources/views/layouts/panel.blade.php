@php($t = fn (string $key, array $replace = []) => __('adminpanel::t_adminpanel.' . $key, $replace))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ $t('title') }}</title>
    <style>
        :root {
            --bg: #0e1319; --panel: #161d26; --panel-2: #1c2531; --line: #263243; --text: #d6dee8;
            --muted: #8193a8; --accent: #f0a83c; --accent-2: #6f9fc8; --ok: #7fbf4d; --bad: #e0574f;
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        a { color: var(--accent-2); text-decoration: none; }
        a:hover { color: #9fc1e3; }
        .app { display: grid; grid-template-columns: 230px 1fr; min-height: 100vh; }
        .side { background: var(--panel); border-right: 1px solid var(--line); padding: 18px 0; position: sticky; top: 0; height: 100vh; overflow-y: auto; }
        .brand { padding: 0 20px 18px; font-weight: 700; font-size: 17px; color: var(--accent); letter-spacing: .3px; }
        .brand small { display: block; color: var(--muted); font-weight: 400; font-size: 12px; margin-top: 2px; }
        .nav-head { padding: 14px 20px 6px; font-size: 11px; text-transform: uppercase; letter-spacing: .8px; color: var(--muted); }
        .side a.nav { display: block; padding: 7px 20px; color: var(--text); border-left: 3px solid transparent; }
        .side a.nav:hover { background: var(--panel-2); }
        .side a.nav.active { background: var(--panel-2); border-left-color: var(--accent); color: #fff; }
        .side a.nav.classic { color: var(--muted); font-size: 13px; padding-top: 5px; padding-bottom: 5px; }
        .main { padding: 24px 32px 48px; min-width: 0; }
        .top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; }
        .top h1 { margin: 0; font-size: 22px; font-weight: 600; }
        .top .who { color: var(--muted); font-size: 13px; }
        .grid { display: grid; gap: 16px; align-items: start; }
        .grid > * { min-width: 0; }
        .stats { grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); margin-bottom: 20px; }
        .two { grid-template-columns: repeat(auto-fit, minmax(min(380px, 100%), 1fr)); }
        /* Cards are size containers (narrow cards stack their form rows) and scroll wide tables
           sideways instead of letting them spill out. */
        .card { background: var(--panel); border: 1px solid var(--line); border-radius: 8px; min-width: 0; overflow-x: auto; container-type: inline-size; }
        .card > h2 { margin: 0; padding: 12px 16px; font-size: 14px; font-weight: 600; border-bottom: 1px solid var(--line); }
        .card .body { padding: 14px 16px; }
        .stat { padding: 14px 16px; }
        .stat .label { color: var(--muted); font-size: 12px; text-transform: uppercase; letter-spacing: .5px; }
        .stat .value { font-size: 24px; font-weight: 600; margin-top: 4px; }
        .stat .sub { color: var(--muted); font-size: 12px; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 8px 12px; border-bottom: 1px solid var(--line); vertical-align: middle; }
        th { color: var(--muted); font-weight: 500; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; }
        tr:last-child td { border-bottom: 0; }
        tbody tr:hover td { background: var(--panel-2); }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; }
        .kv td:first-child { color: var(--muted); width: 45%; }
        .badge { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 11px; background: var(--panel-2); color: var(--muted); border: 1px solid var(--line); margin-right: 4px; }
        .badge.bad { color: var(--bad); border-color: #5c2b28; }
        .badge.ok { color: var(--ok); border-color: #3a5428; }
        .badge.warn { color: var(--accent); border-color: #5c4421; }
        .pos { color: var(--ok); } .neg { color: var(--bad); }
        form.inline { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        input, select { max-width: 100%; background: var(--bg); color: var(--text); border: 1px solid var(--line); border-radius: 5px; padding: 7px 10px; font: inherit; }
        input:focus, select:focus { outline: none; border-color: var(--accent-2); }
        button, .btn { background: var(--accent-2); color: #0b1016; border: 0; border-radius: 5px; padding: 7px 14px; font: inherit; font-weight: 600; cursor: pointer; display: inline-block; }
        button.secondary, .btn.secondary { background: var(--panel-2); color: var(--text); border: 1px solid var(--line); }
        .flash { padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; }
        .flash.ok { background: #1d2c17; border: 1px solid #3a5428; }
        .flash.bad { background: #2c1817; border: 1px solid #5c2b28; }
        .muted { color: var(--muted); }
        .pager { display: flex; gap: 6px; margin-top: 14px; align-items: center; }
        .pager span, .pager a { padding: 4px 10px; border: 1px solid var(--line); border-radius: 5px; }
        .pager .current { background: var(--panel-2); }
        .mt { margin-top: 16px; }
        textarea { width: 100%; min-height: 220px; background: var(--bg); color: var(--text); border: 1px solid var(--line); border-radius: 5px; padding: 10px; font: 13px/1.5 ui-monospace, SFMono-Regular, Menlo, monospace; resize: vertical; }
        textarea:focus { outline: none; border-color: var(--accent-2); }
        /* Form rows: label left, control right, hint below. */
        .field { display: grid; grid-template-columns: minmax(140px, 280px) minmax(0, 1fr); gap: 6px 16px; align-items: center; padding: 9px 16px; border-bottom: 1px solid var(--line); }
        .field:last-child { border-bottom: 0; }
        .field > label { color: var(--text); }
        .field .hint { grid-column: 2; color: var(--muted); font-size: 12px; }
        .field input[type=text], .field input[type=number], .field select { width: 220px; }
        @container (max-width: 560px) {
            .field { grid-template-columns: minmax(0, 1fr); }
            .field .hint { grid-column: 1; }
        }
        .actions-bar { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
        .danger { background: var(--bad); color: #fff; }
        /* Tabs: <div data-tabs><nav class="tabs"><a data-tab="x">..</a></nav><section data-tab-panel="x">..</section></div> */
        nav.tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--line); margin-bottom: 16px; flex-wrap: wrap; }
        nav.tabs a { padding: 8px 14px; color: var(--muted); border-bottom: 2px solid transparent; cursor: pointer; }
        nav.tabs a.active { color: #fff; border-bottom-color: var(--accent); }
        [data-tab-panel] { display: none; }
        [data-tab-panel].active { display: block; }
        /* Searchable pickers (partials/item-picker); the list opens in one popup attached to the page. */
        .picker { position: relative; display: inline-flex; align-items: center; width: 340px; max-width: 100%; vertical-align: middle; }
        .picker input[data-picker] { width: 100%; padding-right: 28px; }
        .picker .picker-clear { position: absolute; right: 3px; background: none; color: var(--muted); padding: 0 7px; font-size: 16px; font-weight: 400; line-height: 1; }
        .picker .picker-clear:hover { color: var(--text); }
        .picker-pop { position: fixed; z-index: 1000; display: none; max-height: 340px; overflow-y: auto; background: var(--panel-2); border: 1px solid var(--line); border-radius: 6px; box-shadow: 0 10px 28px rgba(0, 0, 0, .55); }
        .picker-opt { display: flex; gap: 10px; align-items: center; padding: 5px 10px; cursor: pointer; }
        .picker-opt.hi { background: var(--line); }
        .picker-opt .pic { width: 26px; height: 26px; flex: none; border-radius: 3px; background: var(--bg) center / cover no-repeat; }
        .picker-opt .l { flex: 1; min-width: 0; }
        .picker-opt .c { color: var(--muted); font-size: 12px; white-space: nowrap; }
        .picker-opt mark { background: none; color: var(--accent); }
        .picker-note { padding: 7px 10px; color: var(--muted); font-size: 12px; }
    </style>
</head>
<body>
<div class="app">
    <nav class="side">
        <div class="brand">OGameX<small>{{ $t('title') }}</small></div>
        <div class="nav-head">{{ $t('nav_overview') }}</div>
        <a class="nav {{ request()->routeIs('adminpanel.dashboard') ? 'active' : '' }}" href="{{ route('adminpanel.dashboard') }}">{{ $t('nav_dashboard') }}</a>
        <a class="nav {{ request()->routeIs('adminpanel.players*') ? 'active' : '' }}" href="{{ route('adminpanel.players') }}">{{ $t('nav_players') }}</a>
        <a class="nav {{ request()->routeIs('adminpanel.darkmatter') ? 'active' : '' }}" href="{{ route('adminpanel.darkmatter') }}">{{ $t('nav_dark_matter') }}</a>
        <div class="nav-head">{{ $t('nav_settings') }}</div>
        @foreach (\Modules\AdminPanel\Support\ClassicPages::available() as $pageKey => $pageDefinition)
            <a class="nav {{ request()->routeIs('adminpanel.page') && request()->route('page') === $pageKey ? 'active' : '' }}" href="{{ route('adminpanel.page', ['page' => $pageKey]) }}">{{ $t($pageDefinition['label']) }}</a>
        @endforeach
        <div class="nav-head"></div>
        <a class="nav" href="{{ route('overview.index') }}">&larr; {{ $t('back_to_game') }}</a>
    </nav>
    <main class="main">
        <div class="top">
            <h1>@yield('title')</h1>
            <div class="who">{{ $t('signed_in_as', ['name' => auth()->user()?->username]) }}</div>
        </div>
        @if (session('status'))
            <div class="flash ok">{{ session('status') }}</div>
        @endif
        @if (session('success'))
            <div class="flash ok">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="flash bad">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="flash bad">{{ $errors->first() }}</div>
        @endif
        @yield('content')
    </main>
</div>
<script>
    // Tabs (see the CSS above) remember the open tab in the URL hash.
    document.querySelectorAll('[data-tabs]').forEach(function (root) {
        var links = root.querySelectorAll('nav.tabs a[data-tab]');
        function open(name) {
            links.forEach(function (a) { a.classList.toggle('active', a.dataset.tab === name); });
            root.querySelectorAll('[data-tab-panel]').forEach(function (p) { p.classList.toggle('active', p.dataset.tabPanel === name); });
        }
        links.forEach(function (a) { a.addEventListener('click', function () { open(a.dataset.tab); history.replaceState(null, '', '#' + a.dataset.tab); }); });
        var wanted = location.hash.slice(1);
        open(root.querySelector('nav.tabs a[data-tab="' + wanted + '"]') ? wanted : (links[0] ? links[0].dataset.tab : ''));
    });
    // Searchable pickers: type to filter the page's option list by name or category, pick with the mouse or the
    // arrow keys and Enter. The choice goes into the hidden input before the text field.
    (function () {
        var LIMIT = 80, lists = {}, pop = null, active = null, shown = [], hi = -1;
        var t = { more: @json(__('adminpanel::t_adminpanel.picker_more')), none: @json(__('adminpanel::t_adminpanel.picker_none')) };
        function esc(text) { return String(text).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
        function list(id) {
            if (!lists[id]) {
                var el = document.getElementById('picker-' + id);
                lists[id] = el ? JSON.parse(el.textContent) : [];
                lists[id].forEach(function (o) { o.s = (o.l + ' ' + o.c).toLowerCase(); });
            }
            return lists[id];
        }
        function mark(text, words) {
            // Marks the first place each word appears.
            var lower = text.toLowerCase(), on = new Array(text.length).fill(false), html = '';
            words.forEach(function (w) {
                var i = lower.indexOf(w);
                for (var k = i; i !== -1 && k < i + w.length; k++) { on[k] = true; }
            });
            for (var k = 0; k < text.length; k++) {
                if (on[k] && (k === 0 || !on[k - 1])) { html += '<mark>'; }
                html += esc(text[k]);
                if (on[k] && (k === text.length - 1 || !on[k + 1])) { html += '</mark>'; }
            }
            return html;
        }
        function popup() {
            if (!pop) {
                pop = document.createElement('div');
                pop.className = 'picker-pop';
                document.body.appendChild(pop);
                pop.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    var row = e.target.closest('[data-i]');
                    if (row) { choose(shown[+row.dataset.i]); }
                });
            }
            return pop;
        }
        function place() {
            var r = active.getBoundingClientRect(), below = window.innerHeight - r.bottom;
            pop.style.left = Math.max(4, Math.min(r.left, window.innerWidth - Math.max(r.width, 380) - 4)) + 'px';
            pop.style.width = Math.max(r.width, 380) + 'px';
            if (below < 240 && r.top > below) {
                pop.style.top = ''; pop.style.bottom = (window.innerHeight - r.top + 2) + 'px'; pop.style.maxHeight = Math.min(340, r.top - 8) + 'px';
            } else {
                pop.style.bottom = ''; pop.style.top = (r.bottom + 2) + 'px'; pop.style.maxHeight = Math.min(340, below - 8) + 'px';
            }
        }
        function highlight(i) {
            hi = i;
            pop.querySelectorAll('[data-i]').forEach(function (row) { row.classList.toggle('hi', +row.dataset.i === hi); });
            var row = pop.querySelector('[data-i="' + hi + '"]');
            if (row) { row.scrollIntoView({ block: 'nearest' }); }
        }
        function render() {
            // An unchanged field (just focused) lists everything; typed words must all appear in name or category.
            var words = active.value === active.dataset.label ? [] : active.value.toLowerCase().split(/\s+/).filter(Boolean);
            var matches = list(active.dataset.picker).filter(function (o) {
                return words.every(function (w) { return o.s.indexOf(w) !== -1; });
            });
            shown = matches.slice(0, LIMIT);
            var html = shown.map(function (o, i) {
                return '<div class="picker-opt" data-i="' + i + '">' + (o.i ? '<span class="pic" style="background-image: url(\'' + esc(o.i) + '\')"></span>' : '')
                    + '<span class="l">' + mark(o.l, words) + '</span><span class="c">' + mark(o.c, words) + '</span></div>';
            }).join('');
            if (matches.length === 0) { html = '<div class="picker-note">' + esc(t.none) + '</div>'; }
            if (matches.length > LIMIT) { html += '<div class="picker-note">' + esc(t.more.replace(':count', matches.length - LIMIT)) + '</div>'; }
            pop.innerHTML = html;
            highlight(shown.length && words.length ? 0 : -1);
        }
        function setValue(input, value, label) {
            input.previousElementSibling.value = value;
            input.value = label;
            input.dataset.label = label;
            input.title = label;
        }
        function settle(input) {
            // Leaving the field keeps the last choice; an emptied field means no choice.
            if (input.value.trim() === '') { setValue(input, '', ''); } else { input.value = input.dataset.label; }
        }
        function isPicker(el) { return el instanceof HTMLInputElement && el.matches('input[data-picker]'); }
        function open(input) {
            active = input;
            popup();
            render();
            pop.style.display = 'block';
            place();
        }
        function close() {
            if (pop) { pop.style.display = 'none'; }
            if (active) { settle(active); }
            active = null;
        }
        function choose(o) {
            var input = active;
            if (o) { setValue(input, o.v, o.l); }
            close();
            // Typing again replaces the choice instead of adding to it.
            if (document.activeElement === input) { input.select(); }
        }
        // After a pick the field keeps the focus with the list closed: typing, clicking or the arrow keys open it again.
        document.addEventListener('focusin', function (e) {
            if (isPicker(e.target)) { open(e.target); e.target.select(); }
        });
        document.addEventListener('focusout', function (e) {
            if (e.target === active) { close(); } else if (isPicker(e.target)) { settle(e.target); }
        });
        document.addEventListener('input', function (e) {
            if (!isPicker(e.target)) { return; }
            if (e.target !== active) { open(e.target); } else { render(); place(); }
        });
        document.addEventListener('mousedown', function (e) {
            if (isPicker(e.target) && e.target !== active && document.activeElement === e.target) { open(e.target); }
        });
        document.addEventListener('keydown', function (e) {
            if (!isPicker(e.target)) { return; }
            if (e.target !== active) {
                // Enter in a closed picker must not submit the form.
                if (e.key === 'Enter') { e.preventDefault(); }
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); open(e.target); }
                return;
            }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (shown.length) { highlight(e.key === 'ArrowDown' ? (hi + 1) % shown.length : (hi <= 0 ? shown.length - 1 : hi - 1)); }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (hi !== -1) { choose(shown[hi]); }
            } else if (e.key === 'Escape') {
                e.target.blur();
            }
        });
        document.addEventListener('click', function (e) {
            var button = e.target.closest('.picker-clear');
            if (button) { setValue(button.parentElement.querySelector('input[data-picker]'), '', ''); }
        });
        window.addEventListener('scroll', function () { if (active) { place(); } }, true);
        window.addEventListener('resize', function () { if (active) { place(); } });
    })();
    // Forms with data-confirm ask before they submit.
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) { if (!confirm(form.dataset.confirm)) { e.preventDefault(); } });
    });
</script>
@stack('scripts')
</body>
</html>
