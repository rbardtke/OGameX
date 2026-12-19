@extends('adminpanel::layouts.panel')
@php($t = fn (string $key, array $replace = []) => __('adminpanel::t_adminpanel.' . $key, $replace))
@section('title', $t('nav_players'))

@section('content')
    <form class="inline" method="get" action="{{ route('adminpanel.players') }}" style="margin-bottom: 16px;">
        <input type="text" name="q" value="{{ $search }}" placeholder="{{ $t('search_placeholder') }}" style="width: 280px;">
        <button type="submit">{{ $t('search') }}</button>
    </form>
    <div class="card">
        <table>
            <thead><tr>
                <th>{{ $t('id') }}</th><th>{{ $t('name') }}</th><th>{{ $t('class') }}</th><th class="num">{{ $t('rank') }}</th>
                <th class="num">{{ $t('points') }}</th><th class="num">{{ $t('planets') }}</th><th class="num">{{ $t('dark_matter') }}</th>
                <th>{{ $t('last_active') }}</th><th>{{ $t('status') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($players as $player)
                @php($score = $highscores[$player->id] ?? null)
                @php($lastActive = $player->time ? (int)$player->time : null)
                <tr>
                    <td class="muted">{{ $player->id }}</td>
                    <td><a href="{{ route('adminpanel.players.show', $player->id) }}">{{ $player->username }}</a></td>
                    <td>{{ $player->getCharacterClassEnum()?->getName() ?? $t('no_class') }}</td>
                    <td class="num">{{ $score?->general_rank ?: '–' }}</td>
                    <td class="num">{{ $score ? number_format($score->general) : '–' }}</td>
                    <td class="num">{{ $planetCounts[$player->id] ?? 0 }}</td>
                    <td class="num">{{ number_format((int)$player->dark_matter) }}</td>
                    <td class="muted">{{ $lastActive ? \Illuminate\Support\Facades\Date::createFromTimestamp($lastActive)->diffForHumans() : $t('never') }}</td>
                    <td>
                        @if ($player->hasRole('admin'))<span class="badge warn">{{ $t('status_admin') }}</span>@endif
                        @if ($player->isBanned())<span class="badge bad">{{ $t('status_banned') }}</span>@endif
                        @if ($player->vacation_mode)<span class="badge">{{ $t('status_vacation') }}</span>@endif
                        @if ($lastActive !== null && $lastActive < now()->subDays(7)->timestamp)<span class="badge">{{ $t('status_inactive') }}</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">{{ $t('no_results') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('adminpanel::partials.pager', ['paginator' => $players])
@endsection
