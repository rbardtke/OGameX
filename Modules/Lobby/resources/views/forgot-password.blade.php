@extends('lobby::layout')

@section('card')
    <section class="card metal">
        <div class="tabs single"><h1>{{ __('t_external.password.forgot_title') }}</h1></div>
        <div class="body">
            <form method="post" action="{{ route('password.email') }}">
                @csrf
                @include('lobby::partials.messages', ['bag' => $errors, 'fields' => ['email']])
                <p class="intro">{{ __('t_external.password.forgot_intro') }}</p>
                <label for="forgotEmail">{{ rtrim(__('t_external.login.email_label'), ':') }}</label>
                <input type="email" id="forgotEmail" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
                <button type="submit" class="go">{{ __('t_external.password.send_link') }}</button>
                <p class="back"><a class="small-link" href="{{ route('login') }}">{{ __('t_external.password.back_to_login') }}</a></p>
            </form>
        </div>
    </section>
@endsection
