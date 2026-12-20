@php
    $t = fn (string $key, array $params = []) => __('combatsimulator::t_combatsimulator.' . $key, $params);
    $classes = ['' => $t('no_class')];
    foreach (\OGame\Enums\CharacterClass::cases() as $characterClass) {
        $classes[(string)$characterClass->value] = __('t_items.' . strtolower($characterClass->getName()) . '.title');
    }
    $allianceClasses = ['' => $t('no_class')];
    foreach (\OGame\Enums\AllianceClass::cases() as $allianceClass) {
        $allianceClasses[(string)$allianceClass->value] = $allianceClass->getName();
    }
    $speedStep = $simulatorData['own']['detailed_speed'] ? 0.5 : 1.0;
    $abbr = $t('abbr');
    $own = $simulatorData['own'];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $t('title') }}</title>
    <style>
        :root {
            --bg: #0a0e16; --panel: #121a2b; --panel-2: #1b2539; --line: #2b3752;
            --ink: #f1f4fa; --muted: #aab5ca; --faint: #8794ad;
            --atk: #ff8a70; --atk-soft: #ff8a7026; --def: #6cb6ff; --def-soft: #6cb6ff26;
            --ok: #4ade9b; --warn: #fbc65a; --bad: #ff6b7d;
            --metal: #c9d2e3; --crystal: #7fcbff; --deut: #4fe6cb; --accent: #9d90ff; --accent-fill: #6252e6;
            --mono: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body { background: var(--bg); color: var(--ink); font: 14px/1.4 Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; font-feature-settings: "tnum" 1; -webkit-font-smoothing: antialiased; }
        button, input, select { font: inherit; color: inherit; }
        button, select, label, summary { cursor: pointer; }
        a { color: inherit; text-decoration: none; }
        .app { max-width: 1800px; margin: 0 auto; padding: 16px; display: flex; flex-direction: column; gap: 12px; }

        .top { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
        .brand { display: flex; align-items: baseline; gap: 8px; }
        .brand b { font-size: 20px; font-weight: 900; letter-spacing: -.02em; }
        .brand b span { color: var(--accent); }
        .brand small { color: var(--muted); font-size: 12px; }
        .ml-auto { margin-left: auto; }
        .nav { display: flex; gap: 4px; }

        .panel { border: 1px solid var(--line); background: var(--panel); border-radius: 12px; }
        .chip { display: inline-flex; align-items: center; border: 1px solid var(--line); border-radius: 999px; padding: 1px 8px; font-size: 12px; color: var(--muted); white-space: nowrap; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid var(--line); background: var(--panel-2); border-radius: 6px; padding: 5px 12px; font-size: 13px; font-weight: 500; color: var(--ink); transition: .15s; }
        .btn:hover { border-color: #9d90ff99; background: #9d90ff1a; }
        .btn:disabled { opacity: .4; cursor: default; }
        .btn-primary { border-color: var(--accent-fill); background: var(--accent-fill); color: #fff; }
        .btn-primary:hover { background: #6252e6d9; }
        .btn-ghost { border-color: transparent; background: transparent; }
        .btn-ghost:hover { background: var(--panel-2); border-color: transparent; }
        .btn-sm { padding: 2px 8px; font-size: 12px; }
        .field { width: 100%; border: 1px solid var(--line); background: var(--panel-2); border-radius: 6px; padding: 3px 8px; text-align: right; font-family: var(--mono); font-size: 13px; color: var(--ink); outline: none; transition: .15s; }
        .field:focus { border-color: var(--accent); box-shadow: 0 0 0 2px #9d90ff4d; }
        .field-left { text-align: left; font-family: inherit; }
        select.field { text-align: left; font-family: inherit; padding: 2px 4px; width: auto; }
        .label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin: 8px 0 4px; }
        .muted { color: var(--muted); } .faint { color: var(--faint); }
        .mono { font-family: var(--mono); }
        .error { color: var(--bad); } .ok { color: var(--ok); }

        .simbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 8px 12px; }
        .simbar .status { font-size: 12px; color: var(--muted); }
        .simbar .status.error { color: var(--bad); }
        .simbar input.field { width: 70px; }

        .grid { display: grid; gap: 12px; align-items: start; grid-template-columns: 1fr; }
        @media (min-width: 1024px) { .grid { grid-template-columns: 1fr 1fr; } .outcome { grid-column: span 2; } }
        @media (min-width: 1536px) { .grid { grid-template-columns: 1fr 1fr 1.1fr; } .outcome { grid-column: auto; } }

        .fleet { min-width: 0; overflow: hidden; }
        .side-head { display: flex; align-items: center; gap: 8px; padding: 10px 12px; border-bottom: 1px solid var(--line); }
        .side-head h2 { margin: 0; font-size: 14px; font-weight: 600; }
        .dot { width: 10px; height: 10px; border-radius: 50%; }
        .atk-c { color: var(--atk); } .def-c { color: var(--def); }
        .dot.atk { background: var(--atk); } .dot.def { background: var(--def); }
        .importbar { padding: 8px 12px; border-bottom: 1px solid var(--line); display: flex; flex-direction: column; gap: 6px; }
        .importbar .row { display: flex; gap: 6px; }
        .importbar .status { font-size: 12px; color: var(--muted); min-height: 16px; }
        .importbar .status.error { color: var(--bad); }

        details.sect { border-bottom: 1px solid var(--line); }
        details.sect:last-child { border-bottom: 0; }
        details.sect > summary { list-style: none; display: flex; align-items: center; gap: 8px; padding: 9px 12px; font-size: 13px; font-weight: 600; }
        details.sect > summary::-webkit-details-marker { display: none; }
        details.sect > summary::after { content: "\2303"; margin-left: 6px; color: var(--faint); transform: rotate(180deg); }
        details.sect[open] > summary::after { transform: none; }
        details.sect > summary .sum { margin-left: auto; font-size: 12px; font-weight: 400; color: var(--muted); }
        .sect-body { padding: 0 12px 12px; }

        .pills { display: inline-flex; border: 1px solid var(--line); border-radius: 6px; overflow: hidden; }
        .pills label { padding: 3px 9px; font-size: 12px; color: var(--muted); border-right: 1px solid var(--line); }
        .pills label:last-child { border-right: 0; }
        .pills input { display: none; }
        .pills label:has(input:checked) { background: var(--accent-fill); color: #fff; }

        .research { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 12px; }
        .research label { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--muted); }
        .research label span { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .research .field { width: 46px; }

        .units { display: grid; grid-template-columns: 34px 1fr 110px 64px; align-items: center; gap: 2px 8px; }
        .badge { font-family: var(--mono); font-size: 9px; font-weight: 700; text-align: center; border-radius: 4px; padding: 1px 0; }
        .atk .badge, .badge.atk { background: var(--atk-soft); color: var(--atk); }
        .def .badge, .badge.def { background: var(--def-soft); color: var(--def); }
        .units .name { font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .units .surv { font-family: var(--mono); font-size: 12px; text-align: right; }
        .sect-foot { display: flex; gap: 4px; margin-top: 8px; }
        .lf { display: grid; grid-template-columns: 34px 1fr 64px 64px 64px; align-items: center; gap: 2px 6px; }
        .lf .name { font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .lf .lf-head { font-size: 10px; color: var(--muted); text-align: right; text-transform: uppercase; }
        .lf .field { padding: 2px 4px; font-size: 12px; }
        sup.ok { font-weight: 600; }

        .kv { display: grid; grid-template-columns: auto 1fr auto 1fr; gap: 6px 10px; align-items: center; font-size: 12px; }
        .kv .k { color: var(--muted); }
        .kv .metal { color: var(--metal); } .kv .crystal { color: var(--crystal); } .kv .deut { color: var(--deut); }
        .coords { display: flex; gap: 4px; align-items: center; }
        .coords .field { width: 52px; }
        .checks { display: flex; flex-wrap: wrap; gap: 4px 14px; font-size: 12px; margin-top: 6px; }
        .checks input { accent-color: var(--accent-fill); }

        .tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 8px; }
        .tile { background: var(--panel-2); border-radius: 8px; padding: 6px 10px; }
        .tile .label { margin: 0 0 2px; font-size: 10px; }
        .tile b { font-family: var(--mono); font-size: 15px; }

        .outcome { min-width: 0; }
        .outcome .head { display: flex; align-items: center; gap: 8px; padding: 10px 12px; border-bottom: 1px solid var(--line); }
        .outcome .head h2 { margin: 0; font-size: 14px; font-weight: 600; }
        .outcome .head .meta { margin-left: auto; font-size: 12px; color: var(--muted); }
        .outcome .body { padding: 12px; display: flex; flex-direction: column; gap: 12px; }
        .empty { padding: 40px 12px; text-align: center; color: var(--muted); font-size: 13px; }
        .bar { display: flex; height: 10px; border-radius: 5px; overflow: hidden; background: var(--panel-2); }
        .bar .a { background: var(--atk); } .bar .d { background: var(--warn); } .bar .v { background: var(--def); }
        .legend { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; font-size: 12px; margin-top: 6px; }
        .legend i { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 4px; }
        .table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .table th { font-weight: 600; text-align: right; color: var(--muted); padding: 3px 6px; }
        .table th:first-child, .table td:first-child { text-align: left; }
        .table td { padding: 3px 6px; text-align: right; font-family: var(--mono); }
        .table td:first-child { font-family: inherit; }
        .table tr + tr td { border-top: 1px solid #2b375266; }
        .pos { color: var(--ok); } .neg { color: var(--bad); }
        .cargo-chips { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: 12px; }
        .note { font-size: 12px; color: var(--faint); text-align: center; padding-bottom: 8px; }
    </style>
</head>
<body>
<div id="combatsimulator" class="app">
    <header class="top">
        <a class="brand" href="{{ route('combatsimulator.index') }}">
            <b>OGame<span>X</span></b>
            <small>{{ $t('title') }}</small>
        </a>
        <span class="chip">{{ $own['planet']['name'] }} [{{ $own['planet']['galaxy'] }}:{{ $own['planet']['system'] }}:{{ $own['planet']['position'] }}]</span>
        <nav class="nav ml-auto">
            <button type="button" class="btn btn-ghost" id="sim-new">+ {{ $t('new') }}</button>
            <a class="btn btn-ghost" href="{{ route('overview.index') }}">{{ $t('back_to_game') }}</a>
        </nav>
    </header>

    <div class="panel simbar">
        <span class="chip" id="sim-units-total">0</span>
        <span class="chip" id="sim-workers"></span>
        <span class="status" id="sim-run-status"></span>
        <span class="ml-auto"></span>
        <label class="muted" style="font-size:12px">{{ $t('simulations') }}
            <input type="text" name="simulations" class="field" value="{{ $simulatorData['settings']['default_simulations'] }}" inputmode="numeric">
        </label>
        <button type="button" id="sim-run" class="btn btn-primary">&#9655; {{ $t('simulate') }}</button>
    </div>

    <main class="grid">
        @foreach (['attacker', 'defender'] as $side)
            @php($short = $side === 'attacker' ? 'atk' : 'def')
            <section class="panel fleet {{ $short }}" data-panel="{{ $side }}">
                <header class="side-head">
                    <span class="dot {{ $short }}"></span>
                    <h2 class="{{ $short }}-c">{{ $t($side === 'attacker' ? 'attackers' : 'defenders') }}</h2>
                    <span class="chip" data-units-chip="{{ $side }}">0</span>
                    <span class="chip" data-points-chip="{{ $side }}">0 {{ $t('points') }}</span>
                    @if ($side === 'attacker')
                        <button type="button" id="sim-own" class="btn btn-ghost btn-sm ml-auto">{{ $t('own_fleet') }}</button>
                    @endif
                </header>

                @if ($side === 'attacker' && count($simulatorData['waves']) > 0)
                    <div class="importbar">
                        <select name="anomaly_wave" class="field">
                            <option value="">{{ $t('choose_wave') }}</option>
                            @foreach ($simulatorData['waves'] as $index => $wave)
                                <option value="{{ $index }}">{{ $wave['label'] }}</option>
                            @endforeach
                        </select>
                        <div id="sim-wave-status" class="status"></div>
                    </div>
                @endif

                @if ($side === 'defender')
                    <div class="importbar">
                        <div class="row">
                            <input type="text" name="api_key" class="field field-left mono" placeholder="sr- {{ $t('api_key') }}" autocomplete="off" spellcheck="false">
                            <button type="button" id="sim-load" class="btn btn-sm">{{ $t('load') }}</button>
                        </div>
                        @if (count($simulatorData['reports']) > 0)
                            <select name="report" class="field">
                                <option value="">{{ $t('choose_report') }}</option>
                                @foreach ($simulatorData['reports'] as $report)
                                    <option value="{{ $report['key'] }}">{{ $report['label'] }}</option>
                                @endforeach
                            </select>
                        @endif
                        <div id="sim-import-status" class="status"></div>
                    </div>
                @endif

                <details class="sect" open>
                    <summary>{{ $t('player') }} <span class="sum" data-player-sum="{{ $side }}"></span></summary>
                    <div class="sect-body">
                        <div class="label">{{ $t('class') }}</div>
                        <div class="pills">
                            @foreach ($classes as $value => $label)
                                <label><input type="radio" name="{{ $side }}_class" value="{{ $value }}" @checked($value === '')>{{ $label }}</label>
                            @endforeach
                        </div>
                        <div class="label">{{ $t('alliance_class') }}</div>
                        <div class="pills">
                            @foreach ($allianceClasses as $value => $label)
                                <label><input type="radio" name="{{ $side }}_alliance" value="{{ $value }}" @checked($value === '')>{{ $label }}</label>
                            @endforeach
                        </div>
                        <div class="label">{{ $t('research') }}</div>
                        <div class="research">
                            <label><span>{{ $t('weapons') }} <sup class="ok" data-bonus-levels="{{ $side }}"></sup></span><input type="text" name="{{ $side }}_weapon" class="field" inputmode="numeric"></label>
                            <label><span>{{ $t('shielding') }} <sup class="ok" data-bonus-levels="{{ $side }}"></sup></span><input type="text" name="{{ $side }}_shield" class="field" inputmode="numeric"></label>
                            <label><span>{{ $t('armour') }} <sup class="ok" data-bonus-levels="{{ $side }}"></sup></span><input type="text" name="{{ $side }}_armour" class="field" inputmode="numeric"></label>
                            <label title="{{ $t('class_booster_hint') }}"><span>{{ $t('class_booster') }}</span><input type="text" name="{{ $side }}_booster" class="field" inputmode="decimal" data-percent></label>
                        </div>
                    </div>
                </details>

                <details class="sect">
                    <summary>{{ $t('lifeform') }} <span class="sum" data-lifeform-sum="{{ $side }}"></span></summary>
                    <div class="sect-body">
                        <div class="lf">
                            <span></span><span></span>
                            <span class="lf-head">{{ $t('weapons') }} %</span><span class="lf-head">{{ $t('shielding') }} %</span><span class="lf-head">{{ $t('armour') }} %</span>
                            @foreach ($simulatorData['units'] as $unit)
                                @if (($unit['type'] === 'ship' && ($side === 'defender' || $unit['mobile'])) || ($unit['type'] === 'defense' && $side === 'defender'))
                                    <span class="badge">{{ $abbr[$unit['machine_name']] ?? '' }}</span>
                                    <span class="name" title="{{ $unit['title'] }}">{{ $unit['title'] }}</span>
                                    @foreach (['weapon', 'shield', 'armour'] as $stat)
                                        <input type="text" class="field" data-lf-side="{{ $side }}" data-unit="{{ $unit['machine_name'] }}" data-stat="{{ $stat }}" inputmode="decimal" data-percent>
                                    @endforeach
                                @endif
                            @endforeach
                        </div>
                        <div class="sect-foot">
                            <button type="button" class="btn btn-ghost btn-sm" data-own-lifeform="{{ $side }}">{{ $t('own_bonuses') }}</button>
                            <button type="button" class="btn btn-ghost btn-sm" data-clear-lifeform="{{ $side }}">&#10005; {{ $t('clear') }}</button>
                        </div>
                    </div>
                </details>

                @foreach (['ship' => 'ships', 'defense' => 'defence'] as $type => $title)
                    @if ($type === 'ship' || $side === 'defender')
                        <details class="sect" open>
                            <summary>{{ $t($title) }} <span class="sum" data-section-sum="{{ $side }}-{{ $type }}"></span></summary>
                            <div class="sect-body">
                                <div class="units">
                                    @foreach ($simulatorData['units'] as $unit)
                                        @if ($unit['type'] === $type && ($side === 'defender' || $unit['mobile']))
                                            <span class="badge">{{ $abbr[$unit['machine_name']] ?? '' }}</span>
                                            <span class="name" title="{{ $unit['title'] }}">{{ $unit['title'] }}</span>
                                            <input type="text" class="field" data-side="{{ $side }}" data-unit="{{ $unit['machine_name'] }}" data-type="{{ $type }}" inputmode="numeric">
                                            <span class="surv" data-surv="{{ $side }}" data-unit="{{ $unit['machine_name'] }}"></span>
                                        @endif
                                    @endforeach
                                </div>
                                <div class="sect-foot">
                                    <button type="button" class="btn btn-ghost btn-sm" data-clear="{{ $side }}" data-clear-type="{{ $type }}">&#10005; {{ $t('clear') }}</button>
                                </div>
                            </div>
                        </details>
                    @endif
                @endforeach

                @if ($side === 'attacker')
                    <details class="sect" open>
                        <summary>{{ $t('flight') }}</summary>
                        <div class="sect-body">
                            <div class="kv" style="grid-template-columns:auto auto 1fr">
                                <span class="k">{{ $t('origin') }}</span>
                                <span class="chip mono">{{ $own['planet']['galaxy'] }}:{{ $own['planet']['system'] }}:{{ $own['planet']['position'] }}</span>
                                <select name="speed" class="field">
                                    @for ($speed = 10.0; $speed >= $speedStep; $speed -= $speedStep)
                                        <option value="{{ $speed }}">{{ (int)round($speed * 10) }}%</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="tiles" style="margin-top:8px">
                                <div class="tile"><div class="label">{{ $t('flight_time') }}</div><b id="sim-flight-time">-</b></div>
                                <div class="tile"><div class="label">{{ $t('deuterium') }}</div><b id="sim-flight-fuel" style="color:var(--deut)">-</b></div>
                                <div class="tile"><div class="label">{{ $t('cargo') }}</div><b id="sim-flight-cargo">0</b></div>
                            </div>
                        </div>
                    </details>
                @else
                    <details class="sect" open>
                        <summary>{{ $t('planet') }}</summary>
                        <div class="sect-body">
                            <div class="kv" style="grid-template-columns:auto 1fr">
                                <span class="k">{{ $t('target') }}</span>
                                <span class="coords">
                                    <input type="text" name="target_galaxy" class="field" inputmode="numeric">:<input type="text" name="target_system" class="field" inputmode="numeric">:<input type="text" name="target_position" class="field" inputmode="numeric">
                                </span>
                            </div>
                            <div class="checks">
                                <label><input type="checkbox" name="target_moon"> {{ $t('target_moon') }}</label>
                                <label><input type="checkbox" name="moon_exists"> {{ $t('moon_exists') }}</label>
                            </div>
                            <div class="label">{{ $t('resources') }}</div>
                            <div class="kv">
                                <span class="k metal">{{ $t('metal') }}</span><input type="text" name="defender_metal" class="field" inputmode="numeric">
                                <span class="k crystal">{{ $t('crystal') }}</span><input type="text" name="defender_crystal" class="field" inputmode="numeric">
                                <span class="k deut">{{ $t('deuterium') }}</span><input type="text" name="defender_deuterium" class="field" inputmode="numeric">
                            </div>
                            <div class="kv" style="grid-template-columns:auto auto 70px; margin-top:8px">
                                <span class="k">{{ $t('plunder') }}</span>
                                <span class="pills">
                                    @foreach ([50, 75, 100] as $percent)
                                        <label><input type="radio" name="plunder_preset" value="{{ $percent }}" @checked($percent === 50)>{{ $percent }}%</label>
                                    @endforeach
                                </span>
                                <input type="text" name="plunder" class="field" value="50" inputmode="numeric">
                            </div>
                            <div class="label">{{ $t('officers') }}</div>
                            <div class="checks">
                                <label title="{{ $t('engineer_hint') }}"><input type="checkbox" name="defender_engineer"> {{ $t('engineer') }}</label>
                            </div>
                        </div>
                    </details>
                @endif
            </section>
        @endforeach

        <section class="panel outcome">
            <div class="head">
                <h2>{{ $t('outcome') }}</h2>
                <span class="meta" id="sim-meta"></span>
            </div>
            <div class="body" id="sim-result">
                <div class="empty">{{ $t('empty_outcome') }}</div>
            </div>
        </section>
    </main>

    <p class="note">{{ $t('not_simulated') }}</p>
</div>

<script type="application/json" id="combatsimulator-data">@json($simulatorData)</script>
<script type="application/json" id="combatsimulator-i18n">@json(__('combatsimulator::t_combatsimulator'))</script>
<script src="{{ $scriptUrl }}"></script>
</body>
</html>
