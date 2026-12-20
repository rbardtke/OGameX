@extends('ingame.layouts.main')

@section('content')

    @if (session('error'))
        <div class="alert alert-danger" style="color: #d43635; padding: 5px; text-align: center;">
            {{ session('error') }}
        </div>
    @endif

    <style>
        #lfsettingscomponent a.select-button.deactivate { background: linear-gradient(#f0613b, #c42a17); border-radius: 3px; text-shadow: -1px 1px 5px #6a0505; }
        #lfsettingscomponent a.select-button.deactivate:hover { background: linear-gradient(#ff7550, #d63520); }
        #lfsettingscomponent .lifeform-item-text > h3 { font-size: 14px; font-weight: bold; color: #fff; margin: 0; padding: 9px 15px 10px; }
        #lfsettingscomponent .lifeform-item-wrapper p { margin-bottom: 12px; }
        #lfsettingscomponent .lifeform-item-wrapper p.lifeformLevel { margin-bottom: 0; }
        #lfsettingscomponent .levelinformation { left: 0; top: 80px; }
        #lfsettingscomponent .lifeformSelectedIcon { position: absolute; left: 70px; top: 2px; color: #6fd12f; font-size: 15px; font-weight: bold; }
        #lfsettingscomponent .lifeformTechnologyRows { display: none; width: 625px; }
        #lfsettingscomponent .lifeformTechnology.open .lifeformTechnologyRows { display: block; }
        #lfsettingscomponent .lifeformTechnology.open > h1 span::before { border-top-color: transparent; border-bottom-color: #2dad40; top: 4px; }
        #lfsettingscomponent .lifeformXpForm { display: inline; margin-left: 6px; }
        #lfsettingscomponent .lifeformXpForm input { width: 40px; }
    </style>

    <div id="lfsettingscomponent" class="maincontent">
        <div id="netz">
            @include('lifeform::partials.settings-header')

            <div id="lfsettings">
                <div id="technologies">
                    <div class="lfsettingsContentWrapper informationalContent">
                        <p><span class="icon icon_warning"></span>{{ __('t_lifeforms.settings.notice') }}</p>
                        <ul>
                            @foreach (__('t_lifeforms.settings.notice_list') as $line)
                                <li>{{ $line }}</li>
                            @endforeach
                        </ul>
                    </div>

                    <div id="lifeformSpecies">
                    @foreach ($rows as $row)
                        @php($active = $row['species'] === $species)
                        <div class="lfsettingsContentWrapper" data-species="{{ $row['species']->value }}">
                            <div class="lfsettingsContent">
                                <h3>{{ $row['species']->getName() }}</h3>
                                <div class="lifeform-item lifeformclaimed">
                                    <div class="lifeform-item-icon lifeform{{ $row['species']->value }}"></div>
                                    @if ($active)
                                        <span class="lifeformSelectedIcon">&#10004;</span>
                                    @endif
                                    @php($ratio = $row['xpNext'] > 0 ? min(1, $row['xp'] / $row['xpNext']) : 1)
                                    <div class="levelinformation">
                                        <div class="xpbar">
                                            <svg width="88" height="88" style="position: absolute;">
                                                <circle stroke="#1b2028" stroke-width="6" fill="transparent" r="39" cx="44" cy="44"></circle>
                                                <circle stroke="#c5e021" stroke-width="6" fill="transparent" r="39" cx="44" cy="44"
                                                        style="stroke-dasharray: {{ round(2 * M_PI * 39, 2) }} {{ round(2 * M_PI * 39, 2) }}; stroke-dashoffset: {{ round(2 * M_PI * 39 * (1 - $ratio), 2) }}; transform: rotate(-90deg); transform-origin: 50% 50%;"></circle>
                                            </svg>
                                            <div class="outer">
                                                <div class="inner">
                                                    <span class="currentlevel">{{ __('t_lifeforms.page.level') }}</span>
                                                    <span class="currentlevel">{{ $row['level'] }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="lifeform-item-text">
                                        <h3>{{ __('t_lifeforms.settings.description') }}</h3>
                                        <div class="lifeform-item-wrapper">
                                            <p>{{ __('t_lifeforms.settings.species_text.' . $row['key'] . '.description') }}</p>
                                            <p>{{ __('t_lifeforms.settings.usage') }}<br>{{ __('t_lifeforms.settings.species_text.' . $row['key'] . '.usage') }}</p>
                                            <p class="lifeformLevel">
                                                @if ($row['xpNext'] > 0)
                                                    {{ __('t_lifeforms.settings.level_xp', ['level' => $row['level'], 'xp' => $row['xp'], 'next' => $row['xpNext']]) }}
                                                @else
                                                    {{ __('t_lifeforms.settings.level_max', ['level' => $row['level']]) }}
                                                @endif
                                                @if ($isAdmin)
                                                    <form method="POST" action="{{ route('lifeform.xp') }}" class="lifeformXpForm">
                                                        @csrf
                                                        <input type="hidden" name="return" value="settings">
                                                        <input type="hidden" name="species" value="{{ $row['species']->value }}">
                                                        <input type="number" name="level" min="0" max="{{ $xpMax }}" value="{{ $row['level'] }}">
                                                        <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.set') }}</button>
                                                    </form>
                                                @endif
                                                <br>{{ __('t_lifeforms.settings.tech_bonus', ['bonus' => number_format($row['bonus'], 1)]) }}
                                            </p>
                                        </div>
                                        <div class="lifeform-item-bottom"></div>
                                    </div>
                                    @if ($active)
                                        <form method="POST" action="{{ route('lifeform.deactivate') }}" class="lifeformSelectForm">
                                            @csrf
                                            <input type="hidden" name="return" value="settings">
                                            <a class="select-button deactivate" href="javascript:void(0);" data-question="{{ __('t_lifeforms.settings.deactivate_question') }}">{{ __('t_lifeforms.settings.deactivate') }}</a>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('lifeform.species') }}" class="lifeformSelectForm">
                                            @csrf
                                            <input type="hidden" name="return" value="settings">
                                            <input type="hidden" name="species" value="{{ $row['species']->value }}">
                                            <a class="select-button" href="javascript:void(0);" data-question="{{ __('t_lifeforms.settings.select_question', ['species' => $row['species']->getName()]) }}">{{ __('t_lifeforms.settings.select') }}</a>
                                        </form>
                                    @endif
                                </div>

                                @foreach (['buildings' => __('t_lifeforms.page.buildings'), 'research' => __('t_lifeforms.page.research')] as $listKey => $listTitle)
                                    <div class="lifeformTechnology">
                                        <h1>{{ $listTitle }}<span></span></h1>
                                        <div class="lifeformTechnologyRows">
                                            @foreach ($row[$listKey] as $object)
                                                <div class="technologyRow">
                                                    <div class="technologyInfo"><span class="technologyName">{{ $object->title }}</span></div>
                                                    <div class="technologyShort">{{ $object->description }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function ($) {
            $('#lfsettingscomponent').on('click', '.lifeformTechnology > h1', function () {
                $(this).parent().toggleClass('open');
            });
            $('#lfsettingscomponent').on('click', 'a.select-button', function () {
                var form = $(this).closest('form');
                errorBoxDecision(@json(__('t_lifeforms.page.lifeforms')), $(this).data('question'), @json(__('t_ingame.shared.yes')), @json(__('t_ingame.shared.no')), function () {
                    form.trigger('submit');
                });
            });
        })(jQuery);
    </script>

@endsection
