@extends('ingame.layouts.main')

@section('content')

    @if (session('error'))
        <div class="alert alert-danger" style="color: #d43635; padding: 5px; text-align: center;">
            {{ session('error') }}
        </div>
    @endif

    <div id="inhalt">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_lifeforms.page.title') }} - {{ $planet->getPlanetName() }}</h2>
        </div>

        <div class="content-box-s" style="width: 100%;">
            <div class="content" style="padding: 10px;">

                @if (!$canHaveLifeform)
                    <p>{{ __('t_lifeforms.error.not_a_planet') }}</p>
                @else
                    {{-- Species --}}
                    <h3>{{ __('t_lifeforms.page.species') }}: {{ $species->getName() }}</h3>
                    <form method="POST" action="{{ route('lifeform.species') }}" style="margin: 5px 0 15px 0;">
                        @csrf
                        @foreach ($allSpecies as $option)
                            <button type="submit" name="species" value="{{ $option->value }}" class="btn_blue"
                                    @if ($option === $species) disabled @endif>{{ $option->getName() }}</button>
                        @endforeach
                        <div class="smallFont">{{ __('t_lifeforms.page.switch_hint') }}</div>
                    </form>

                    @if ($species === \OGame\Enums\LifeformSpecies::None)
                        <p>{{ __('t_lifeforms.page.no_species_hint') }}</p>
                    @else
                        {{-- Queues --}}
                        @foreach ([[__('t_lifeforms.page.buildings'), $buildingQueue], [__('t_lifeforms.page.research'), $researchQueue]] as [$queueTitle, $queueItems])
                            <h3>{{ $queueTitle }} - {{ __('t_lifeforms.page.queue') }}</h3>
                            @if (count($queueItems) === 0)
                                <p class="smallFont">{{ __('t_lifeforms.page.queue_empty') }}</p>
                            @else
                                <table class="list" cellpadding="0" cellspacing="0" style="width: 100%; margin-bottom: 10px;">
                                    @foreach ($queueItems as $item)
                                        <tr>
                                            <td>{{ $item['title'] }} ({{ __('t_lifeforms.page.level') }} {{ $item['level'] }})</td>
                                            <td>
                                                @if ($item['in_progress'])
                                                    {{ \OGame\Facades\AppUtil::formatTimeDuration($item['remaining']) }}
                                                @else
                                                    {{ __('t_lifeforms.page.waiting') }}
                                                @endif
                                            </td>
                                            <td class="textRight">
                                                <form method="POST" action="{{ route('lifeform.cancelbuildrequest') }}">
                                                    @csrf
                                                    <input type="hidden" name="queue_id" value="{{ $item['id'] }}">
                                                    <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.cancel') }}</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif
                        @endforeach

                        {{-- Buildings --}}
                        <h3>{{ __('t_lifeforms.page.buildings') }}</h3>
                        <table class="list" id="lifeformBuildings" cellpadding="0" cellspacing="0" style="width: 100%; margin-bottom: 15px;">
                            <tr>
                                <th>{{ __('t_lifeforms.page.name') }}</th>
                                <th>{{ __('t_lifeforms.page.level') }}</th>
                                <th>{{ __('t_lifeforms.page.costs_next') }}</th>
                                <th>{{ __('t_lifeforms.page.duration') }}</th>
                                <th>{{ __('t_lifeforms.page.energy') }}</th>
                                <th></th>
                            </tr>
                            @foreach ($buildings as $row)
                                <tr>
                                    <td>{{ $row['object']->title }}</td>
                                    <td>{{ $row['level'] }}</td>
                                    <td class="smallFont">
                                        {{ __('t_lifeforms.page.level') }} {{ $row['next_level'] }}:
                                        {{ \OGame\Facades\AppUtil::formatNumber($row['price']->metal->get()) }} /
                                        {{ \OGame\Facades\AppUtil::formatNumber($row['price']->crystal->get()) }} /
                                        {{ \OGame\Facades\AppUtil::formatNumber($row['price']->deuterium->get()) }}
                                    </td>
                                    <td class="smallFont">{{ \OGame\Facades\AppUtil::formatTimeDuration($row['duration']) }}</td>
                                    <td class="smallFont">{{ $row['energy'] === null ? '?' : \OGame\Facades\AppUtil::formatNumber($row['energy']) }}</td>
                                    <td class="textRight">
                                        <form method="POST" action="{{ route('lifeform.addbuildrequest') }}">
                                            @csrf
                                            <input type="hidden" name="object_id" value="{{ $row['object']->id }}">
                                            <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.improve') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </table>

                        {{-- Research slots --}}
                        <h3>{{ __('t_lifeforms.page.research') }}</h3>
                        <table class="list" id="lifeformResearch" cellpadding="0" cellspacing="0" style="width: 100%; margin-bottom: 15px;">
                            <tr>
                                <th>{{ __('t_lifeforms.page.slot') }}</th>
                                <th>{{ __('t_lifeforms.page.name') }}</th>
                                <th>{{ __('t_lifeforms.page.level') }}</th>
                                <th>{{ __('t_lifeforms.page.costs_next') }}</th>
                                <th>{{ __('t_lifeforms.page.duration') }}</th>
                                <th></th>
                            </tr>
                            @foreach ($slots as $row)
                                <tr>
                                    <td>{{ $row['slot'] }} ({{ __('t_lifeforms.page.tier') }} {{ $row['tier'] }})</td>
                                    <td>
                                        <form method="POST" action="{{ route('lifeform.pickresearch') }}">
                                            @csrf
                                            <input type="hidden" name="slot" value="{{ $row['slot'] }}">
                                            <select name="object_id" onchange="this.form.submit()">
                                                @foreach ($row['options'] as $option)
                                                    <option value="{{ $option['object']->id }}" @if ($option['object']->id === $row['object']->id) selected @endif>
                                                        {{ $option['object']->title }} ({{ $option['object']->species->getName() }}, {{ $option['level'] }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </form>
                                    </td>
                                    <td>{{ $row['level'] }}</td>
                                    <td class="smallFont">
                                        {{ __('t_lifeforms.page.level') }} {{ $row['next_level'] }}:
                                        {{ \OGame\Facades\AppUtil::formatNumber($row['price']->metal->get()) }} /
                                        {{ \OGame\Facades\AppUtil::formatNumber($row['price']->crystal->get()) }} /
                                        {{ \OGame\Facades\AppUtil::formatNumber($row['price']->deuterium->get()) }}
                                    </td>
                                    <td class="smallFont">{{ \OGame\Facades\AppUtil::formatTimeDuration($row['duration']) }}</td>
                                    <td class="textRight">
                                        <form method="POST" action="{{ route('lifeform.addbuildrequest') }}">
                                            @csrf
                                            <input type="hidden" name="object_id" value="{{ $row['object']->id }}">
                                            <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.research_button') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    @endif
                @endif

                {{-- Experience --}}
                <h3>{{ __('t_lifeforms.page.experience') }}</h3>
                <table class="list" id="lifeformXp" cellpadding="0" cellspacing="0" style="width: 100%;">
                    @foreach ($xp as $row)
                        <tr>
                            <td>{{ $row['species']->getName() }}</td>
                            <td>{{ __('t_lifeforms.page.level') }} {{ $row['level'] }} / {{ $xpMax }}</td>
                            <td class="textRight">
                                @if ($isAdmin)
                                    <form method="POST" action="{{ route('lifeform.xp') }}">
                                        @csrf
                                        <input type="hidden" name="species" value="{{ $row['species']->value }}">
                                        <input type="number" name="level" min="0" max="{{ $xpMax }}" value="{{ $row['level'] }}" style="width: 50px;">
                                        <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.set') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </div>

@endsection
