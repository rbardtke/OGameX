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
        .grid { display: grid; gap: 16px; }
        .stats { grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); margin-bottom: 20px; }
        .two { grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); }
        .card { background: var(--panel); border: 1px solid var(--line); border-radius: 8px; }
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
        input, select { background: var(--bg); color: var(--text); border: 1px solid var(--line); border-radius: 5px; padding: 7px 10px; font: inherit; }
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
        <div class="nav-head">{{ $t('nav_classic') }}</div>
        <a class="nav classic" href="{{ route('admin.serversettings.index') }}">{{ $t('nav_server_settings') }}</a>
        <a class="nav classic" href="{{ route('admin.server-administration.index') }}">{{ $t('nav_server_administration') }}</a>
        <a class="nav classic" href="{{ route('admin.developershortcuts.index') }}">{{ $t('nav_developer_shortcuts') }}</a>
        <a class="nav classic" href="{{ route('admin.fleettiming.index') }}">{{ $t('nav_fleet_timing') }}</a>
        <a class="nav classic" href="{{ route('admin.universerewards.index') }}">{{ $t('nav_universe_rewards') }}</a>
        <a class="nav classic" href="{{ route('admin.artefactshop.index') }}">{{ $t('nav_artefact_shop') }}</a>
        <a class="nav classic" href="{{ route('admin.shopcategories.index') }}">{{ $t('nav_shop_categories') }}</a>
        <a class="nav classic" href="{{ route('admin.rules.index') }}">{{ $t('nav_rules') }}</a>
        <a class="nav classic" href="{{ route('admin.modules.index') }}">{{ $t('nav_modules') }}</a>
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
        @if (session('error'))
            <div class="flash bad">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="flash bad">{{ $errors->first() }}</div>
        @endif
        @yield('content')
    </main>
</div>
</body>
</html>
