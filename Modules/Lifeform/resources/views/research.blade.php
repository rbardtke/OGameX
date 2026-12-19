@extends('ingame.layouts.main')

@section('content')

    @if (session('error'))
        <div class="alert alert-danger" style="color: #d43635; padding: 5px; text-align: center;">
            {{ session('error') }}
        </div>
    @endif

    <div id="lfresearchcomponent" class="maincontent">
        <div id="lfresearch">
            <header data-anchor="technologyDetails" style="background-image:url({{ asset('img/headers/research/research.jpg') }});">
                <h2>{{ __('t_lifeforms.page.research') }} - {{ $planet->getPlanetName() }}</h2>
                @include('lifeform::partials.header-buttons', ['current' => 'research'])
                <div id="slot01" class="slot" style="position: absolute; right: 8px; bottom: 6px; padding: 3px 8px; background: rgba(13, 16, 20, 0.85); border: 1px solid #2c3640; color: #6f9fc8;">
                    {{ __('t_lifeforms.page.artefacts_collected', ['amount' => \OGame\Facades\AppUtil::formatNumber($artefacts), 'cap' => \OGame\Facades\AppUtil::formatNumber($artefactCap)]) }}
                </div>
            </header>
            <div id="technologydetails_wrapper">
                <div id="technologydetails_content"></div>
            </div>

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
                            @if ($row['empty'])
                                @include('lifeform::partials.slot-choice', ['row' => $row])
                            @endif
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
                                    @if ($row['empty'])
                                        <li class="technology tooltip js_hideTipOnMobile" data-lf-details="lfslot{{ $row['slot'] }}" title="{{ __('t_lifeforms.page.select_technology', ['slot' => $row['slot']]) }}" style="cursor: pointer;">
                                            <span class="icon sprite_medium medium" style="background: #0d1014 none !important; display: flex; box-sizing: border-box; align-items: center; justify-content: center; font-size: 30px; color: #6f9fc8; border: 1px dashed #4a5a6a;">+</span>
                                        </li>
                                    @else
                                        @include('lifeform::partials.tile', ['row' => $row, 'kind' => 'research'])
                                    @endif
                                @endforeach
                            </ul>
                            @php $resettable = collect($tierSlots)->contains(fn ($r) => !$r['empty']); @endphp
                            <form method="POST" action="{{ route('lifeform.resettier') }}" style="text-align: center; margin-bottom: 8px;">
                                @csrf
                                <input type="hidden" name="return" value="research">
                                <input type="hidden" name="tier" value="{{ $tier }}">
                                @php $cooldown = $freeResetIn[$tier] ?? 0; @endphp
                                @if ($cooldown > 0)
                                    <button type="submit" name="paid" value="1" class="btn_blue tooltip"
                                            @if (!$resettable || $resetPrice <= 0 || $darkMatter < $resetPrice) disabled @endif
                                            title="{{ !$resettable ? __('t_lifeforms.page.no_tech_to_reset') : ($resetPrice > 0 && $darkMatter < $resetPrice ? __('t_lifeforms.error.reset_dark_matter') : __('t_lifeforms.page.free_reset_in', ['time' => \OGame\Facades\AppUtil::formatTimeDuration($cooldown)])) }}"
                                            onclick="return confirm(@json(__('t_lifeforms.page.reset_tier_confirm')));">{{ $resetPrice > 0 ? __('t_lifeforms.page.reset_tier_paid', ['tier' => $tier, 'price' => \OGame\Facades\AppUtil::formatNumber($resetPrice)]) : __('t_lifeforms.page.reset_tier', ['tier' => $tier]) }}</button>
                                    <div class="smallFont" style="margin-top: 4px;">{{ __('t_lifeforms.page.free_reset_in', ['time' => \OGame\Facades\AppUtil::formatTimeDuration($cooldown)]) }}</div>
                                @else
                                    <button type="submit" class="btn_blue tooltip"
                                            title="{{ $resettable ? __('t_lifeforms.page.reset_cooldown_hint', ['hours' => \Modules\Lifeform\Services\LifeformService::RESET_COOLDOWN_PER_TECH[$tier] / 3600]) : __('t_lifeforms.page.no_tech_to_reset') }}"
                                            @unless ($resettable) disabled @endunless
                                            onclick="return confirm(@json(__('t_lifeforms.page.reset_tier_confirm')));">{{ __('t_lifeforms.page.reset_tier', ['tier' => $tier]) }}</button>
                                @endif
                                @if ($canRestore[$tier] ?? false)
                                    <button type="submit" name="restore" value="1" class="btn_blue">{{ __('t_lifeforms.page.restore_tier') }}</button>
                                @endif
                            </form>
                        </div>
                    @endforeach
                </div>

                @include('lifeform::partials.queue-box', ['kind' => 'research', 'queueItems' => $researchQueue, 'returnTo' => 'research'])
            @endif
        </div>
    </div>

    @include('lifeform::partials.script', ['returnTo' => 'research'])
    @include('lifeform::partials.details-component')

@endsection
