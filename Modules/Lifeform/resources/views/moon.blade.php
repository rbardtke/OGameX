@extends('ingame.layouts.main')

@section('content')

    <div id="lfsettingscomponent" class="maincontent">
        <div id="lfsettings" style="width: 654px; margin: 0 auto;">
            <div style="position: relative; height: 40px; background: #0d1014 url({{ asset('img/headers/research/research.jpg') }}) center 40% no-repeat; border: 1px solid #1f2a33;">
                <h2 style="position: absolute; left: 150px; top: 10px; margin: 0; font-size: 16px; font-weight: bold; color: #fff;">{{ __('t_lifeforms.page.lifeforms') }}</h2>
            </div>
            <div id="lifeformMoon" style="background: #0d1014; border: 1px solid #1f2a33; border-top: 0;">
                <div style="padding: 5px; text-align: center; color: #d43635; font-weight: bold; background: #13181d; border-bottom: 1px solid #1f2a33;">
                    {{ __('t_lifeforms.page.management_not_possible') }}
                </div>
                <div style="min-height: 110px; padding-top: 16px; text-align: center;">
                    <span class="icon icon_warning"></span>
                    <span style="color: #d43635; font-weight: bold;">{{ __('t_lifeforms.species.none') }}</span>
                </div>
            </div>
        </div>
    </div>

@endsection
