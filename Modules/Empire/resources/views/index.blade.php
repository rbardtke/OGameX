@php($t = fn (string $key) => __('empire::t_empire.' . $key))
{{-- Amounts in the game's short form ("223.685Mn", "35.622Bn"), as the resource bar shows them; average levels with one decimal. --}}
@php($fmt = fn ($v, string $kind = 'sum') => $kind === 'avg' ? number_format((float)$v, 1) : (((float)$v < 0 ? '-' : '') . \OGame\Facades\AppUtil::formatNumberResourceBar(abs((float)$v))))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $t('title') }}</title>
    <style>
        body { margin: 0; background: #06090d url('/img/bg/background-large.jpg') center top; color: #b9c6d3; font: 11px Verdana, Arial, sans-serif; }
        .wrap { padding: 12px; }
        .head { display: flex; align-items: center; gap: 14px; margin-bottom: 8px; }
        .head h1 { margin: 0; font-size: 16px; color: #fff; background: linear-gradient(#2c3c50, #18222f); padding: 6px 14px; border: 1px solid #344558; border-radius: 3px; }
        .switch a { display: inline-block; padding: 5px 12px; margin-right: 4px; background: #18222f; border: 1px solid #344558; border-radius: 3px; color: #8fa6bd; text-decoration: none; }
        .switch a.on { color: #fff; border-color: #6f9fc8; }
        .head .back { margin-left: auto; color: #6f9fc8; text-decoration: none; }
        .scroll { overflow: auto; max-height: calc(100vh - 70px); border: 1px solid #1f2b39; }
        table { border-collapse: separate; border-spacing: 0; background: rgba(13, 19, 26, .92); }
        th, td { padding: 3px 6px; border-bottom: 1px solid #18222d; white-space: nowrap; }
        td.v { text-align: center; min-width: 74px; border-left: 1px solid #141c26; }
        td.v.zero { color: #4b5b6b; }
        td.v.neg { color: #d43635; }
        td.label, th.label { position: sticky; left: 0; background: #0f161f; text-align: left; min-width: 150px; max-width: 150px; overflow: hidden; text-overflow: ellipsis; z-index: 1; }
        td.total, th.total { position: sticky; right: 0; background: #0f161f; text-align: right; min-width: 92px; color: #fff; font-weight: bold; border-left: 1px solid #2b3a4d; }
        thead th { position: sticky; top: 0; background: #0f161f; z-index: 2; vertical-align: top; text-align: center; font-weight: normal; border-bottom: 1px solid #2b3a4d; }
        thead th.label, thead th.total { z-index: 3; }
        .planet .name { color: #f0a83c; font-size: 10px; margin-bottom: 2px; }
        .planet img { width: 64px; height: 64px; display: block; margin: 0 auto 2px; }
        .planet .sub { color: #8193a8; font-size: 9px; line-height: 12px; }
        tr.section td { background: #1a2532; color: #6f9fc8; font-weight: bold; cursor: pointer; border-bottom: 1px solid #2b3a4d; }
        tr.section td.label::before { content: '\25BC'; font-size: 8px; margin-right: 6px; }
        tr.section.closed td.label::before { content: '\25B6'; }
        tr.section td.label { background: #1a2532; }
        tr.row.hidden { display: none; }
        .items { display: flex; flex-wrap: wrap; gap: 2px; max-width: 74px; justify-content: center; }
        .items img { width: 22px; height: 22px; border: 1px solid #2b3a4d; }
        tbody tr.row:hover td { background: #16202c; }
    </style>
@moduleSlot('ingame.head')
</head>
<body>
<div class="wrap">
    <div class="head">
        <h1>{{ $t('title') }}</h1>
        <div class="switch">
            <a href="{{ route('empire.index') }}" class="{{ $moons ? '' : 'on' }}">{{ $t('planets') }}</a>
            @if ($hasMoons)
                <a href="{{ route('empire.index', ['view' => 'moons']) }}" class="{{ $moons ? 'on' : '' }}">{{ $t('moons') }}</a>
            @endif
        </div>
        <a class="back" href="{{ route('overview.index') }}">&larr; {{ $t('back') }}</a>
    </div>
    <div class="scroll">
        <table>
            <thead>
            <tr>
                <th class="label"></th>
                @foreach ($columns as $column)
                    <th class="planet">
                        <div class="name">{{ $column['name'] }}</div>
                        <img src="{{ $column['image'] }}" alt="">
                        <div class="sub">{{ $column['coordinates'] }}</div>
                        <div class="sub">{{ $column['fields'] }}</div>
                        <div class="sub">{{ $column['temperature'] }}</div>
                    </th>
                @endforeach
                <th class="total">{{ $t('total') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($sections as $section)
                <tr class="section {{ $section['collapsed'] ? 'closed' : '' }}" data-section="{{ $section['key'] }}">
                    <td class="label">{{ $section['title'] }}</td>
                    <td colspan="{{ count($columns) + 1 }}"></td>
                </tr>
                @foreach ($section['rows'] as $row)
                    <tr class="row {{ $section['collapsed'] ? 'hidden' : '' }}" data-in="{{ $section['key'] }}">
                        <td class="label" title="{{ $row['label'] }}">{{ $row['label'] }}</td>
                        @foreach ($row['values'] as $value)
                            @if ($row['type'] === 'items')
                                <td class="v"><div class="items">@foreach ($value as $item)<img src="{{ $item['image'] }}" title="{{ $item['title'] }}" alt="">@endforeach</div></td>
                            @else
                                <td class="v {{ $value == 0 ? 'zero' : ($value < 0 ? 'neg' : '') }}">{{ $fmt($value) }}</td>
                            @endif
                        @endforeach
                        <td class="total">
                            @if ($row['total'] !== null)
                                {{ ($row['total_kind'] ?? '') === 'avg' ? 'ø ' : '' }}{{ $fmt($row['total'], $row['total_kind'] ?? 'sum') }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    </div>
</div>
<script>
    document.querySelectorAll('tr.section').forEach(function (head) {
        head.addEventListener('click', function () {
            var closed = head.classList.toggle('closed');
            document.querySelectorAll('tr.row[data-in="' + head.dataset.section + '"]').forEach(function (row) {
                row.classList.toggle('hidden', closed);
            });
        });
    });
</script>
</body>
</html>
