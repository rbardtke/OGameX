@extends('lobby::layout')

@php
    $openUniverses = array_values(array_filter($universes, static fn (array $u): bool => $u['open']));
@endphp

@section('card')
    <section class="card metal" data-tab="{{ $tab }}">
        <div class="tabs" role="tablist">
            <a href="{{ route('login') }}" id="tabLogin" role="tab" aria-controls="paneLogin" aria-selected="{{ $tab === 'login' ? 'true' : 'false' }}" @class(['on' => $tab === 'login'])>{{ __('lobby::t_lobby.tab_login') }}</a>
            <a href="{{ route('register') }}" id="tabRegister" role="tab" aria-controls="paneRegister" aria-selected="{{ $tab === 'register' ? 'true' : 'false' }}" @class(['on' => $tab === 'register'])>{{ __('lobby::t_lobby.tab_register') }}</a>
        </div>
        <div class="body">
            <form class="pane" id="paneLogin" role="tabpanel" method="post" action="{{ route('login') }}" @if ($tab !== 'login') hidden @endif>
                @csrf
                @include('lobby::partials.messages', ['bag' => $errors, 'fields' => ['email', 'password']])
                <label for="loginEmail">{{ rtrim(__('t_external.login.email_label'), ':') }}</label>
                <input type="email" id="loginEmail" name="email" value="{{ old('email') }}" autocomplete="username" required>
                <label for="loginPassword">{{ rtrim(__('t_external.login.password_label'), ':') }}</label>
                <input type="password" id="loginPassword" name="password" autocomplete="current-password" maxlength="128" required>
                <label for="loginUniverse">{{ rtrim(__('t_external.login.universe_label'), ':') }}</label>
                @include('lobby::partials.universe-select', ['id' => 'loginUniverse', 'options' => $universes])
                <div class="row">
                    <label class="check"><input type="checkbox" name="remember" value="1">{{ __('lobby::t_lobby.remember') }}</label>
                    <a class="small-link" href="{{ route('password.request') }}">{{ __('t_external.login.forgot_password') }}</a>
                </div>
                <button type="submit" class="go">{{ __('t_external.login.submit') }}</button>
            </form>

            <form class="pane" id="paneRegister" role="tabpanel" method="post" action="{{ route('register') }}" autocomplete="off" @if ($tab !== 'register') hidden @endif>
                @csrf
                @include('lobby::partials.messages', ['bag' => $errors->register, 'fields' => ['email', 'password']])
                <label for="registerEmail">{{ rtrim(__('t_external.register.email_label'), ':') }}</label>
                <input type="email" id="registerEmail" name="email" value="{{ $errors->register->any() ? old('email') : '' }}" autocomplete="email" required>
                <label for="registerPassword">{{ rtrim(__('t_external.register.password_label'), ':') }}</label>
                <input type="password" id="registerPassword" name="password" autocomplete="new-password" maxlength="128" required>
                @if ($openUniverses === [])
                    <p class="msg err">{{ __('lobby::t_lobby.no_open_universe') }}</p>
                @else
                    <label for="registerUniverse">{{ rtrim(__('t_external.register.universe_label'), ':') }}</label>
                    @include('lobby::partials.universe-select', ['id' => 'registerUniverse', 'options' => $openUniverses])
                @endif
                <p class="small">{!! __('lobby::t_lobby.terms_html', ['terms' => e(route('terms.ajax')), 'privacy' => e(route('privacypolicy.ajax'))]) !!}</p>
                <button type="submit" class="go" @disabled($openUniverses === [])>{{ __('t_external.register.submit') }}</button>
            </form>
        </div>
    </section>
@endsection
