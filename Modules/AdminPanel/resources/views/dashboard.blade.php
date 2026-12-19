@extends('adminpanel::layouts.panel')
@php($t = fn (string $key, array $replace = []) => __('adminpanel::t_adminpanel.' . $key, $replace))
@section('title', $t('nav_dashboard'))

@section('content')
    <div class="grid stats">
        <div class="card stat"><div class="label">{{ $t('stat_players') }}</div><div class="value">{{ number_format($stats['players']) }}</div>
            <div class="sub">{{ $t('stat_active_day') }}: {{ number_format($stats['active_day']) }} · {{ $t('stat_active_week') }}: {{ number_format($stats['active_week']) }}</div></div>
        <div class="card stat"><div class="label">{{ $t('stat_banned') }}</div><div class="value">{{ number_format($stats['banned']) }}</div></div>
        <div class="card stat"><div class="label">{{ $t('stat_planets') }}</div><div class="value">{{ number_format($stats['planets']) }}</div>
            <div class="sub">{{ $t('stat_moons') }}: {{ number_format($stats['moons']) }}</div></div>
        <div class="card stat"><div class="label">{{ $t('stat_fleets') }}</div><div class="value">{{ number_format($stats['fleets']) }}</div></div>
        <div class="card stat"><div class="label">{{ $t('stat_queues') }}</div><div class="value">{{ number_format($stats['building_queue'] + $stats['research_queue'] + $stats['unit_queue']) }}</div>
            <div class="sub">{{ $t('stat_queues_sub', ['buildings' => number_format($stats['building_queue']), 'research' => number_format($stats['research_queue']), 'units' => number_format($stats['unit_queue'])]) }}</div></div>
        <div class="card stat"><div class="label">{{ $t('stat_dark_matter') }}</div><div class="value">{{ number_format($stats['dark_matter']) }}</div>
            <div class="sub">{{ $t('stat_dark_matter_sub', ['amount' => number_format($stats['dark_matter_spent_day'])]) }}</div></div>
        <div class="card stat"><div class="label">{{ $t('stat_modules') }}</div><div class="value">{{ $stats['modules'] }}</div>
            <div class="sub"><a href="{{ route('adminpanel.page', ['page' => 'modules']) }}">{{ $t('nav_modules') }} &rarr;</a></div></div>
    </div>

    <div class="grid two">
        <div class="card">
            <h2>{{ $t('universe') }}</h2>
            <table class="kv">
                <tr><td>{{ $t('universe_name') }}</td><td>{{ $universe['name'] }}</td></tr>
                <tr><td>{{ $t('economy_speed') }}</td><td>×{{ $universe['economy_speed'] }}</td></tr>
                <tr><td>{{ $t('research_speed') }}</td><td>×{{ $universe['research_speed'] }}</td></tr>
                <tr><td>{{ $t('fleet_speed_war') }}</td><td>×{{ $universe['fleet_speed_war'] }}</td></tr>
                <tr><td>{{ $t('galaxies') }}</td><td>{{ $universe['galaxies'] }}</td></tr>
            </table>
        </div>
        <div class="card">
            <h2>{{ $t('top_players') }}</h2>
            <table>
                <thead><tr><th>{{ $t('rank') }}</th><th>{{ $t('name') }}</th><th class="num">{{ $t('points') }}</th></tr></thead>
                <tbody>
                @foreach ($top as $row)
                    <tr><td>{{ $row->general_rank }}</td>
                        <td><a href="{{ route('adminpanel.players.show', $row->player_id) }}">{{ $row->player?->username }}</a></td>
                        <td class="num">{{ number_format($row->general) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card">
            <h2>{{ $t('newest_players') }}</h2>
            <table>
                <thead><tr><th>{{ $t('id') }}</th><th>{{ $t('name') }}</th><th>{{ $t('registered') }}</th></tr></thead>
                <tbody>
                @foreach ($newest as $user)
                    <tr><td>{{ $user->id }}</td>
                        <td><a href="{{ route('adminpanel.players.show', $user->id) }}">{{ $user->username }}</a></td>
                        <td class="muted">{{ $user->created_at?->format('d.m.Y H:i') }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
