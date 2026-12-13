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
                    @if ($populationRequired)
                        <p><span class="icon icon-warning"></span>{{ __('t_lifeforms.page.population_warning') }}</p>
                    @endif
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
                            <div class="populationSubHeading">{{ __('t_lifeforms.page.tier_population') }}: {{ \OGame\Facades\AppUtil::formatNumber($tierPopulations[$tier]) }}</div>
                            <ul class="icons" id="lifeformResearchTier{{ $tier }}">
                                @foreach ($tierSlots as $row)
                                    @include('ingame.lifeform.partials.tile', ['row' => $row, 'kind' => 'research'])
                                @endforeach
                            </ul>
                            <form method="POST" action="{{ route('lifeform.resettier') }}" style="text-align: center; margin-bottom: 8px;">
                                @csrf
                                <input type="hidden" name="return" value="research">
                                <input type="hidden" name="tier" value="{{ $tier }}">
                                <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.reset_tier', ['tier' => $tier]) }}</button>
                            </form>
                        </div>
                    @endforeach
                </div>

                @include('ingame.lifeform.partials.queue', ['queueTitle' => __('t_lifeforms.page.research'), 'queueItems' => $researchQueue, 'returnTo' => 'research'])
            @endif
        </div>
    </div>

    @include('ingame.lifeform.partials.script', ['returnTo' => 'research'])

@endsection
