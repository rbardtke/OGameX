@extends('outgame.layouts.main')

@section('content')
<div id="menu">
    <br class="clearfloat" />
    <div id="tabContentContainer">
        <div class="tabContent">
            <div id="ajaxContent">
                <div class="inner-box clearfix">
                    <h2>{{ __('t_external.password.forgot_title') }}</h2>

                    @if (session('status'))
                        <span class="help-block" style="color: #6f9fc8;"><strong>{{ session('status') }}</strong></span>
                    @endif
                    @if ($errors->has('email'))
                        <span class="help-block" style="color: #e74c3c;"><strong>{{ $errors->first('email') }}</strong></span>
                    @endif

                    <p>{{ __('t_external.password.forgot_intro') }}</p>
                    <form method="post" action="{{ route('password.email') }}">
                        @csrf
                        <p>
                            <label for="forgotEmail">{{ __('t_external.login.email_label') }}</label><br/>
                            <input type="email" id="forgotEmail" name="email" value="{{ old('email') }}" required autofocus/>
                        </p>
                        <p>
                            <input type="submit" class="button" value="{{ __('t_external.password.send_link') }}"/>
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
