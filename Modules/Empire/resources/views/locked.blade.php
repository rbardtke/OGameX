<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head><meta charset="utf-8"><title>{{ __('empire::t_empire.title') }}</title>
<style>body{margin:0;background:#0b0f14;color:#c9d4df;font:13px Verdana,Arial,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh}
.box{background:#141c26;border:1px solid #2b3a4d;border-radius:6px;padding:24px 32px;text-align:center;max-width:420px}
h1{color:#f0a83c;font-size:18px;margin:0 0 12px}a{color:#6f9fc8}</style>@moduleSlot('ingame.head')</head>
<body><div class="box"><h1>{{ __('empire::t_empire.locked_title') }}</h1><p>{{ __('empire::t_empire.locked_text') }}</p>
<p><a href="{{ route('premium.index', ['openDetail' => 2]) }}">{{ __('empire::t_empire.locked_link') }}</a></p></div></body></html>
