@extends('lobby::layout')

@section('card')
    <section class="card metal">
        <div class="tabs single"><h1>{{ __('t_external.password.reset_title') }}</h1></div>
        <div class="body">
            <form method="post" action="{{ route('password.update') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                @include('lobby::partials.messages', ['bag' => $errors, 'fields' => ['email', 'password', 'token']])
                <label for="resetEmail">{{ rtrim(__('t_external.login.email_label'), ':') }}</label>
                <input type="email" id="resetEmail" name="email" value="{{ old('email', $email) }}" autocomplete="username" required>
                <label for="resetPassword">{{ rtrim(__('t_external.password.new_password'), ':') }}</label>
                <input type="password" id="resetPassword" name="password" autocomplete="new-password" maxlength="128" required autofocus>
                <button type="submit" class="go">{{ __('t_external.password.reset_submit') }}</button>
                <p class="back"><a class="small-link" href="{{ route('login') }}">{{ __('t_external.password.back_to_login') }}</a></p>
            </form>
        </div>
    </section>
@endsection
