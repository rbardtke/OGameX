@php
    $lobbyLocale = app()->getLocale();
    $lobbyLanguages = ['en' => 'EN', 'it' => 'IT', 'nl' => 'NL', 'fr' => 'FR', 'zh-TW' => '繁體中文'];
@endphp
<!DOCTYPE html>
<html lang="{{ $lobbyLocale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="index,follow">
    <title>{{ __('lobby::t_lobby.title', ['universe' => app(\OGame\Services\SettingsService::class)->universeName()]) }}</title>
    <link rel="apple-touch-icon" href="/img/outgame/20da7e6c416e6cd5f8544a73f588e5.png">
    <link rel="stylesheet" href="{{ \Modules\Lobby\Services\LobbyAssets::url('lobby.css') }}">
    <link rel="preload" as="image" href="{{ \Modules\Lobby\Services\LobbyAssets::url('sky.webp') }}">
    <link rel="preload" as="script" href="{{ \Modules\Lobby\Services\LobbyAssets::url('space.js') }}">
</head>
<body>
{{-- layers: the sky picture and sun (at once), the 3D objects (space.js), a vignette over both --}}
<div id="sky" aria-hidden="true" style="--sky-image: url('{{ \Modules\Lobby\Services\LobbyAssets::url('sky.webp') }}')"></div>
<canvas id="space" aria-hidden="true" data-src="{{ \Modules\Lobby\Services\LobbyAssets::url('space.js') }}"></canvas>
<div id="vignette" aria-hidden="true"></div>
<header class="bar">
    <a class="wordmark" href="{{ route('login') }}">OGame<b>X</b></a>
    <button type="button" class="menu" aria-label="{{ __('lobby::t_lobby.menu') }}" aria-controls="lobbyNav" aria-expanded="false"></button>
    <nav id="lobbyNav">
        <a href="#universes">{{ __('lobby::t_lobby.universes') }}</a>
        <a href="{{ route('rules.ajax') }}" data-lobby-dialog>{{ __('t_external.footer.rules') }}</a>
        <span class="lang" aria-label="{{ __('lobby::t_lobby.language') }}">
            @foreach ($lobbyLanguages as $code => $label)
                <a href="{{ route('language.switch', ['lang' => $code]) }}" @class(['on' => $lobbyLocale === $code])>{{ $label }}</a>
            @endforeach
        </span>
    </nav>
</header>

<main class="stage">
    <aside class="side left metal">
        <h3>{{ __('lobby::t_lobby.pitch_title') }}</h3>
        <div class="inner">{{ __('lobby::t_lobby.pitch_text') }}</div>
    </aside>

    @yield('card')

    <aside class="side right metal" id="universes">
        <h3>{{ __('lobby::t_lobby.universes') }}</h3>
        <div class="inner">
            @foreach ($universes as $universe)
                <div class="uni-item">
                    <b>{{ $universe['name'] }}</b>
                    @if ($universe['economy'] !== null)
                        <span>{{ __('lobby::t_lobby.universe_speeds', ['economy' => $universe['economy'], 'fleet' => $universe['fleet'] ?? 1]) }}</span>
                    @endif
                    @if ($universe['players'] !== null)
                        <span>{{ __('lobby::t_lobby.players', ['players' => number_format($universe['players'])]) }}</span>
                    @endif
                    @unless ($universe['open'])
                        <span class="closed">{{ __('lobby::t_lobby.universe_closed') }}</span>
                    @endunless
                </div>
            @endforeach
        </div>
        <h3>{{ __('lobby::t_lobby.links') }}</h3>
        <div class="inner">
            <ul>
                <li><a href="{{ route('rules.ajax') }}" data-lobby-dialog>{{ __('t_external.footer.rules') }}</a></li>
                <li><a href="https://github.com/lanedirt/OGameX" target="_blank" rel="noopener">{{ __('lobby::t_lobby.source_code') }}</a></li>
            </ul>
        </div>
    </aside>
</main>

<footer>
    <a href="{{ route('legal.ajax') }}" data-lobby-dialog>{{ __('t_external.footer.legal') }}</a>·<a href="{{ route('privacypolicy.ajax') }}" data-lobby-dialog>{{ __('t_external.footer.privacy_policy') }}</a>·<a href="{{ route('terms.ajax') }}" data-lobby-dialog>{{ __('t_external.footer.terms') }}</a>·<a href="{{ route('contact.ajax') }}" data-lobby-dialog>{{ __('t_external.footer.contact') }}</a>
    <div class="copy">{{ __('t_external.footer.copyright') }} {{ \OGame\Facades\GitInfoUtil::getAppVersion() }}</div>
</footer>

<dialog id="lobbyDialog">
    <form method="dialog"><button class="close" aria-label="{{ __('lobby::t_lobby.close') }}">×</button></form>
    <div class="content"></div>
</dialog>

<script src="{{ \Modules\Lobby\Services\LobbyAssets::url('lobby.js') }}" defer></script>
</body>
</html>
