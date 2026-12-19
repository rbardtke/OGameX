@extends('adminpanel::layouts.panel')
@php($t = fn (string $key, array $replace = []) => __('adminpanel::t_adminpanel.' . $key, $replace))
@section('title', $t('nav_dark_matter'))

@section('content')
    <form class="inline" method="get" action="{{ route('adminpanel.darkmatter') }}" style="margin-bottom: 16px;">
        <select name="type">
            <option value="">{{ $t('all_types') }}</option>
            @foreach ($types as $value)
                <option value="{{ $value }}" @selected($type === $value)>{{ $value }}</option>
            @endforeach
        </select>
        <input type="text" name="player" value="{{ $player }}" placeholder="{{ $t('player') }}">
        <button type="submit">{{ $t('filter') }}</button>
    </form>
    <div class="card">
        <table>
            <thead><tr><th>{{ $t('time') }}</th><th>{{ $t('player') }}</th><th>{{ $t('type') }}</th><th class="num">{{ $t('amount') }}</th>
                <th class="num">{{ $t('balance') }}</th><th>{{ $t('description') }}</th></tr></thead>
            <tbody>
            @forelse ($transactions as $transaction)
                <tr><td class="muted">{{ $transaction->created_at?->format('d.m.Y H:i') }}</td>
                    <td>@if ($transaction->user)<a href="{{ route('adminpanel.players.show', $transaction->user_id) }}">{{ $transaction->user->username }}</a>@else #{{ $transaction->user_id }}@endif</td>
                    <td><span class="badge">{{ $transaction->type }}</span></td>
                    <td class="num {{ $transaction->amount >= 0 ? 'pos' : 'neg' }}">{{ ($transaction->amount >= 0 ? '+' : '') . number_format($transaction->amount) }}</td>
                    <td class="num">{{ number_format($transaction->balance_after) }}</td>
                    <td class="muted">{{ $transaction->description }}</td></tr>
            @empty
                <tr><td colspan="6" class="muted">{{ $t('no_transactions') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('adminpanel::partials.pager', ['paginator' => $transactions])
@endsection
