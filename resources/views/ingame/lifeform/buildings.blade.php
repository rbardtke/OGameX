@extends('ingame.layouts.main')

@section('content')

    @if (session('error'))
        <div class="alert alert-danger" style="color: #d43635; padding: 5px; text-align: center;">
            {{ session('error') }}
        </div>
    @endif

    <div id="lfbuildingscomponent" class="maincontent">
        <div id="lfbuildings">
            <header style="background-image:url({{ asset('img/headers/resources/' . $headerFilename . '.jpg') }});">
                <h2>{{ __('t_lifeforms.page.buildings') }} - {{ $planet->getPlanetName() }}</h2>
                @include('ingame.lifeform.partials.header-buttons', ['current' => 'buildings'])
            </header>

            @if (!$canHaveLifeform)
                <div id="technologies"><h3>{{ __('t_lifeforms.page.buildings') }}</h3><p class="lfnotice">{{ __('t_lifeforms.error.not_a_planet') }}</p></div>
            @elseif ($species === \OGame\Enums\LifeformSpecies::None)
                <div id="technologies">
                    <h3>{{ __('t_lifeforms.page.buildings') }}</h3>
                    <p class="lfnotice"><a href="{{ route('lifeform.settings') }}">{{ __('t_lifeforms.page.no_species_hint') }}</a></p>
                </div>
            @else
                <div id="lfdetails_wrapper">
                    @foreach ($buildings as $row)
                        @include('ingame.lifeform.partials.details', ['row' => $row, 'kind' => 'building'])
                    @endforeach
                </div>

                <div id="technologies">
                    <h3>{{ __('t_lifeforms.page.buildings') }} ({{ $species->getName() }})</h3>
                    <ul class="icons" id="lifeformBuildings">
                        @foreach ($buildings as $row)
                            @include('ingame.lifeform.partials.tile', ['row' => $row, 'kind' => 'building'])
                        @endforeach
                    </ul>
                </div>

                @include('ingame.lifeform.partials.queue', ['queueTitle' => __('t_lifeforms.page.buildings'), 'queueItems' => $buildingQueue])
            @endif
        </div>
    </div>

    @include('ingame.lifeform.partials.script')

@endsection
