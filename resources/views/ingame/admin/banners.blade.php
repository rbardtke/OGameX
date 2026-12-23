@extends('ingame.layouts.main')

@section('content')

    @foreach (['success' => '#99cc00', 'error' => '#d43635'] as $key => $colour)
        @if (session($key))
            <div class="alert" style="color: {{ $colour }}; padding: 5px; text-align: center;">{{ session($key) }}</div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="alert" style="color: #d43635; padding: 5px; text-align: center;">{{ $errors->first() }}</div>
    @endif

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_banners.title') }}</h2>
        </div>

        <div id="buttonz">
            <div class="header"><h2>{{ __('t_banners.title') }}</h2></div>
            <div class="content">
                <form action="{{ route('admin.banners.update') }}" method="post" enctype="multipart/form-data">
                    {{ csrf_field() }}
                    @include('ingame.admin.partials.banner-setup')
                    <div style="padding: 8px; text-align: center;">
                        <input type="submit" class="btn_blue" value="{{ __('t_banners.save') }}">
                        <button type="submit" class="btn_blue" name="reset" value="1" formnovalidate onclick="return confirm(@js(__('t_banners.reset_confirm')));">{{ __('t_banners.reset') }}</button>
                    </div>
                </form>
            </div>
            <div class="footer"></div>
        </div>
    </div>
@endsection
