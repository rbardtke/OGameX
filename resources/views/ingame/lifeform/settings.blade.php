@extends('ingame.layouts.main')

@section('content')

    @if (session('error'))
        <div class="alert alert-danger" style="color: #d43635; padding: 5px; text-align: center;">
            {{ session('error') }}
        </div>
    @endif

    <div id="lfsettingscomponent" class="maincontent">
        <div id="lfsettings">
            <div id="planet" class="shortHeader">
                <h2>{{ __('t_lifeforms.page.lifeforms') }} - {{ $planet->getPlanetName() }}</h2>
            </div>

            <div class="content-box-s" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.page.species') }}: {{ $species->getName() }}</h3></div>
                <div class="content" style="padding: 10px;">
                    <p style="margin-bottom: 6px;">
                        <a href="{{ route('lifeform.index') }}">{{ __('t_lifeforms.page.buildings') }}</a>
                        &middot;
                        <a href="{{ route('lifeform.research') }}">{{ __('t_lifeforms.page.development') }}</a>
                    </p>
                    @if (!$canHaveLifeform)
                        <p>{{ __('t_lifeforms.error.not_a_planet') }}</p>
                    @else
                        <form method="POST" action="{{ route('lifeform.species') }}" id="lifeformSpecies">
                            @csrf
                            <input type="hidden" name="return" value="settings">
                            @foreach ($allSpecies as $option)
                                <button type="submit" name="species" value="{{ $option->value }}" class="btn_blue"
                                        @if ($option === $species) disabled @endif>{{ $option->getName() }}</button>
                            @endforeach
                            <div class="smallFont">{{ __('t_lifeforms.page.switch_hint') }}</div>
                        </form>
                    @endif
                </div>
                <div class="footer"></div>
            </div>

            <div class="content-box-s" style="width: 654px; margin: 0 auto 7px;">
                <div class="header"><h3>{{ __('t_lifeforms.page.experience') }}</h3></div>
                <div class="content" style="padding: 10px;">
                    <table class="list" id="lifeformXp" cellpadding="0" cellspacing="0" style="width: 100%;">
                        @foreach ($xp as $row)
                            <tr>
                                <td>{{ $row['species']->getName() }}</td>
                                <td>{{ __('t_lifeforms.page.level') }} {{ $row['level'] }} / {{ $xpMax }}</td>
                                <td class="textRight">
                                    @if ($isAdmin)
                                        <form method="POST" action="{{ route('lifeform.xp') }}">
                                            @csrf
                                            <input type="hidden" name="return" value="settings">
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
                <div class="footer"></div>
            </div>
        </div>
    </div>

@endsection
