@extends('ingame.layouts.main')

@section('content')

    <div id="lfsettingscomponent" class="maincontent">
        <div id="netz">
            @include('lifeform::partials.settings-header')
            <div id="warning" class="lifeformMoon">
                <h3>{{ __('t_lifeforms.page.management_not_possible') }}</h3>
                <p><span class="icon icon_warning"></span> {{ __('t_lifeforms.species.none') }}</p>
            </div>
        </div>
    </div>

@endsection
