@extends('ingame.layouts.main')

@section('content')

    @if (session('error'))
        <div class="alert alert-danger" style="color: #d43635; padding: 5px; text-align: center;">
            {{ session('error') }}
        </div>
    @endif

    <div id="lfresearchcomponent" class="maincontent">
        <div id="lfresearch">
            <header style="background-image:url({{ asset('img/headers/research/research.jpg') }});">
                <h2>{{ __('t_lifeforms.page.research') }} - {{ $planet->getPlanetName() }}</h2>
                @include('ingame.lifeform.partials.header-buttons', ['current' => 'research'])
            </header>

            @if (!$canHaveLifeform)
                <div id="additionalinformation"><p>{{ __('t_lifeforms.error.not_a_planet') }}</p></div>
            @elseif ($species === \OGame\Enums\LifeformSpecies::None)
                <div id="additionalinformation"><p><a href="{{ route('lifeform.settings') }}">{{ __('t_lifeforms.page.no_species_hint') }}</a></p></div>
            @else
                <div id="additionalinformation">
                    <p>{{ __('t_lifeforms.page.research_slot_hint') }}</p>
                </div>

                <div id="lfdetails_wrapper">
                    @foreach ($tiers as $tierSlots)
                        @foreach ($tierSlots as $row)
                            @include('ingame.lifeform.partials.details', ['row' => $row, 'kind' => 'research'])
                        @endforeach
                    @endforeach
                </div>

                <div id="technologies">
                    @foreach ($tiers as $tier => $tierSlots)
                        <div class="tier{{ $tier }}Container">
                            <h3>{{ __('t_lifeforms.page.tier_research', ['tier' => $tier]) }}</h3>
                            <div class="populationSubHeading">&nbsp;</div>
                            <ul class="icons" id="lifeformResearchTier{{ $tier }}">
                                @foreach ($tierSlots as $row)
                                    @include('ingame.lifeform.partials.tile', ['row' => $row, 'kind' => 'research'])
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>

                @include('ingame.lifeform.partials.queue', ['queueTitle' => __('t_lifeforms.page.research'), 'queueItems' => $researchQueue, 'returnTo' => 'research'])
            @endif
        </div>
    </div>

    @include('ingame.lifeform.partials.script', ['returnTo' => 'research'])

@endsection
