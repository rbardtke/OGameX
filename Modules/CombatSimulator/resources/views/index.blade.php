<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="color-scheme" content="dark light">
    <title>{{ __('combatsimulator::t_combatsimulator.title') }}</title>
    <script>
        // The theme before the first paint (same rules as the page's theme.ts).
        try {
            var mode = localStorage.getItem('ogamex.combatsimulator.theme');
            var theme = mode === 'light' || mode === 'dark' ? mode : (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
            document.documentElement.dataset.theme = theme;
            document.documentElement.style.colorScheme = theme;
        } catch (e) {}
    </script>
    @foreach ($styleUrls as $styleUrl)
        <link rel="stylesheet" href="{{ $styleUrl }}">
    @endforeach
</head>
<body>
<div id="app"></div>
<script type="application/json" id="combatsimulator-data">@json($simulatorData)</script>
<script type="module" src="{{ $scriptUrl }}"></script>
</body>
</html>
