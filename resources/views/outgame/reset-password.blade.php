@extends('outgame.layouts.main')

@section('content')
<div id="menu">
    <br class="clearfloat" />
    <div id="tabContentContainer">
        <div class="tabContent">
            <div id="ajaxContent">
                <div class="inner-box clearfix">
                    <h2>{{ __('t_external.password.reset_title') }}</h2>

                    @foreach (['email', 'password', 'token'] as $field)
                        @if ($errors->has($field))
                            <span class="help-block" style="color: #e74c3c;"><strong>{{ $errors->first($field) }}</strong></span>
                        @endif
                    @endforeach

                    <form method="post" action="{{ route('password.update') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}"/>
                        <p>
                            <label for="resetEmail">{{ __('t_external.login.email_label') }}</label><br/>
                            <input type="email" id="resetEmail" name="email" value="{{ old('email', $email) }}" required/>
                        </p>
                        <p>
                            <label for="resetPassword">{{ __('t_external.password.new_password') }}</label><br/>
                            <input type="password" id="resetPassword" name="password" autocomplete="new-password" maxlength="128" required autofocus/>
                        </p>
                        <p>
                            <input type="submit" class="button" value="{{ __('t_external.password.reset_submit') }}"/>
                            <a href="{{ route('login') }}">{{ __('t_external.password.back_to_login') }}</a>
                        </p>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <div id="contentFooter"></div>
</div>
@endsection
