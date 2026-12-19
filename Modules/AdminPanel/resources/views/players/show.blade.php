@extends('adminpanel::layouts.panel')
@php($t = fn (string $key, array $replace = []) => __('adminpanel::t_adminpanel.' . $key, $replace))
@section('title', $account->username)

@section('content')
    @if ($ban)
        <div class="flash bad">{{ $ban->banned_until ? $t('banned_until', ['date' => $ban->banned_until->format('d.m.Y H:i'), 'reason' => $ban->reason]) : $t('banned_permanent', ['reason' => $ban->reason]) }}</div>
    @endif
    <div class="grid two">
        <div class="card">
            <h2>{{ $t('account') }}</h2>
            <table class="kv">
                <tr><td>{{ $t('id') }}</td><td>{{ $account->id }}</td></tr>
                <tr><td>{{ $t('email') }}</td><td>{{ $account->email }}</td></tr>
                <tr><td>{{ $t('class') }}</td><td>{{ $account->getCharacterClassEnum()?->getName() ?? $t('no_class') }}</td></tr>
                <tr><td>{{ $t('rank') }}</td><td>{{ $highscore?->general_rank ?: '–' }} ({{ $highscore ? number_format($highscore->general) : 0 }} {{ $t('points') }})</td></tr>
                <tr><td>{{ $t('dark_matter') }}</td><td>{{ number_format((int)$account->dark_matter) }}</td></tr>
                <tr><td>{{ $t('last_active') }}</td><td>{{ $account->time ? \Illuminate\Support\Facades\Date::createFromTimestamp((int)$account->time)->format('d.m.Y H:i') : $t('never') }}</td></tr>
                <tr><td>{{ $t('registered') }}</td><td>{{ $account->created_at?->format('d.m.Y H:i') }}</td></tr>
                <tr><td>{{ $t('register_ip') }}</td><td>{{ $account->register_ip ?? '–' }}</td></tr>
            </table>
        </div>
        <div class="card">
            <h2>{{ $t('actions') }}</h2>
            <div class="body">
                <form class="inline" method="post" action="{{ route('adminpanel.players.darkmatter', $account->id) }}">
                    @csrf
                    <strong style="width: 100%;">{{ $t('adjust_dark_matter') }}</strong>
                    <input type="number" name="amount" placeholder="{{ $t('amount_hint') }}" style="width: 200px;" required>
                    <input type="text" name="reason" placeholder="{{ $t('reason') }}" style="width: 180px;">
                    <button type="submit">{{ $t('apply') }}</button>
                </form>
                <form class="inline mt" method="post" action="{{ route('adminpanel.players.officers', $account->id) }}">
                    @csrf
                    <strong style="width: 100%;">{{ $t('set_officers') }}</strong>
                    <select name="officer">
                        <option value="all">{{ $t('all_officers') }}</option>
                        @foreach (array_keys($officers) as $officer)
                            <option value="{{ $officer }}">{{ __('t_rewards.officer_' . $officer) }}</option>
                        @endforeach
                    </select>
                    <input type="number" name="days" min="0" max="3650" value="7" style="width: 90px;" title="{{ $t('days') }}">
                    <button type="submit">{{ $t('apply') }}</button>
                </form>
                @if (!$account->hasRole('admin'))
                    <form class="inline mt" method="post" action="{{ route('admin.developershortcuts.impersonate') }}">
                        @csrf
                        <input type="hidden" name="username" value="{{ $account->username }}">
                        <button type="submit" class="secondary">{{ $t('impersonate') }}</button>
                    </form>
                @endif
                <p class="muted mt">{{ $t('ban_hint') }} <a href="{{ route('adminpanel.page', ['page' => 'server-administration']) }}">{{ $t('nav_server_administration') }} &rarr;</a></p>
            </div>
        </div>
        <div class="card">
            <h2>{{ $t('officers') }}</h2>
            <table class="kv">
                @foreach ($officers as $officer => $until)
                    <tr><td>{{ __('t_rewards.officer_' . $officer) }}</td>
                        <td>@if ($until)<span class="badge ok">{{ $t('officer_until', ['date' => $until->format('d.m.Y H:i')]) }}</span>@else<span class="muted">{{ $t('officer_none') }}</span>@endif</td></tr>
                @endforeach
            </table>
        </div>
        <div class="card">
            <h2>{{ $t('recent_transactions') }}</h2>
            <table>
                <tbody>
                @forelse ($transactions as $transaction)
                    <tr><td class="muted">{{ $transaction->created_at?->format('d.m.y H:i') }}</td>
                        <td>{{ $transaction->type }}</td>
                        <td class="num {{ $transaction->amount >= 0 ? 'pos' : 'neg' }}">{{ ($transaction->amount >= 0 ? '+' : '') . number_format($transaction->amount) }}</td></tr>
                @empty
                    <tr><td class="muted">{{ $t('no_transactions') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt">
        <h2>{{ $t('planets') }} ({{ $planets->count() }})</h2>
        <table>
            <thead><tr><th>{{ $t('coordinates') }}</th><th>{{ $t('name') }}</th><th>{{ $t('type') }}</th>
                <th class="num">{{ $t('metal') }}</th><th class="num">{{ $t('crystal') }}</th><th class="num">{{ $t('deuterium') }}</th></tr></thead>
            <tbody>
            @foreach ($planets as $planet)
                <tr><td>[{{ $planet->galaxy }}:{{ $planet->system }}:{{ $planet->planet }}]</td>
                    <td>{{ $planet->name }}</td>
                    <td>{{ (int)$planet->planet_type === 3 ? $t('moon') : $t('planet') }}</td>
                    <td class="num">{{ number_format((float)$planet->metal) }}</td>
                    <td class="num">{{ number_format((float)$planet->crystal) }}</td>
                    <td class="num">{{ number_format((float)$planet->deuterium) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
