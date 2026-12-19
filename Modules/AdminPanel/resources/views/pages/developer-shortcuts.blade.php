@extends('adminpanel::layouts.panel')
@section('title', __('t_ingame.admin.dev_title'))

@section('content')
    @php /** @var \OGame\Services\PlanetService $currentPlanet */ @endphp
    <style>
        .btn-row { display: flex; flex-wrap: wrap; gap: 6px; }
        .coords { display: flex; gap: 10px; flex-wrap: wrap; }
        .coords label { display: block; color: var(--muted); font-size: 12px; margin-bottom: 3px; }
        .field .coords input[type=text] { width: 80px; }
        .res-rows { display: flex; flex-direction: column; gap: 8px; }
        .res-rows > div { display: flex; gap: 10px; align-items: center; }
        .res-rows label { min-width: 80px; }
        .card + .card, form + form { margin-top: 16px; }
    </style>

    <form action="{{ route('admin.developershortcuts.update') }}" name="form" method="post">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">

        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_update_planet') }}</h2>
            <div class="body btn-row">
                <input type="submit" class="btn" name="set_mines" value="{{ __('t_ingame.admin.dev_set_mines') }}">
                <input type="submit" class="btn" name="set_storages" value="{{ __('t_ingame.admin.dev_set_storages') }}">
                <input type="submit" class="btn" name="set_shipyard" value="{{ __('t_ingame.admin.dev_set_shipyard') }}">
                <input type="submit" class="btn" name="set_research" value="{{ __('t_ingame.admin.dev_set_research') }}">
            </div>
        </div>

        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_add_units') }}</h2>
            <div class="field">
                <label for="amount_of_units">{{ __('t_ingame.admin.dev_units_amount') }}</label>
                <div><input type="text" id="amount_of_units" pattern="^[0-9,.kmb]+$" placeholder="1" size="2" name="amount_of_units"></div>
            </div>
            <div class="body btn-row">
                @php /** @var OGame\GameObjects\Models\UnitObject $unit */ @endphp
                @foreach ($units as $unit)
                    <input type="submit" name="unit_{{ $unit->id }}" class="btn" value="{{ $unit->title }}">
                @endforeach
                <input type="submit" class="btn" value="{{ __('t_ingame.admin.dev_light_fighter') }}">
            </div>
        </div>

        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_set_building') }}</h2>
            <div class="field">
                <label for="building_level">{{ __('t_ingame.admin.dev_level_to_set') }}</label>
                <div><input type="text" id="building_level" pattern="^[0-9]+$" placeholder="0" size="2" name="building_level"></div>
            </div>
            <div class="body btn-row">
                @foreach ($buildings as $building)
                    <input type="submit" name="building_{{ $building->id }}" class="btn" value="{{ $building->title }}">
                @endforeach
            </div>
        </div>

        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_set_research_level') }}</h2>
            <div class="field">
                <label for="research_level">{{ __('t_ingame.admin.dev_level_to_set') }}</label>
                <div><input type="text" id="research_level" pattern="^[0-9]+$" placeholder="0" size="2" name="research_level"></div>
            </div>
            <div class="body btn-row">
                @foreach ($research as $tech)
                    <input type="submit" name="research_{{ $tech->id }}" class="btn" value="{{ $tech->title }}">
                @endforeach
            </div>
        </div>

        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_officers') }}</h2>
            <div class="field">
                <label for="officer_days">{{ __('t_ingame.admin.dev_officer_days') }}</label>
                <div><input type="text" id="officer_days" pattern="^[0-9]+$" placeholder="7" size="3" name="officer_days" value="7"></div>
                <div class="hint">{{ __('t_ingame.admin.dev_officers_desc') }}</div>
            </div>
            <div class="body btn-row">
                @foreach ($officers as $officer)
                    @php $officerUntil = $playerService->getOfficerExpiry($officer); @endphp
                    <input type="submit" name="officer_{{ $officer->value }}" class="btn" value="{{ __('t_ingame.admin.dev_officer_' . $officer->value) }}{{ $playerService->hasOfficer($officer) && $officerUntil !== null ? ' (' . $officerUntil->format('Y-m-d H:i') . ')' : '' }}">
                @endforeach
                <input type="submit" name="officer_all" class="btn" value="{{ __('t_ingame.admin.dev_officer_all') }}">
            </div>
        </div>

        <!-- TODO: refactor this to add/substract DM to any player instead of free changes, this removes unecessary/complex free change logic -->
        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_class_settings') }}</h2>
            <div class="body btn-row">
                @php
                    $freeClassChanges = app(\OGame\Services\SettingsService::class)->get('dev_free_class_changes', false);
                @endphp
                @if($freeClassChanges)
                    <input type="submit" class="btn" name="disable_free_class_changes" value="{{ __('t_ingame.admin.dev_disable_free_class') }}">
                @else
                    <input type="submit" class="btn" name="enable_free_class_changes" value="{{ __('t_ingame.admin.dev_enable_free_class') }}">
                @endif
                <input type="submit" class="btn" name="reset_character_class" value="{{ __('t_ingame.admin.dev_reset_class') }}">
                <a href="{{ route('characterclass.index') }}" class="btn secondary">{{ __('t_ingame.admin.dev_goto_class') }}</a>
            </div>
        </div>

        {{-- Orion module, shown while it is enabled. --}}
        @if ($orionEnabled)
        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_orion') }}</h2>
            <div class="field">
                <label for="orion_mission_level">{{ __('t_ingame.admin.dev_orion_mission_level') }}</label>
                <div class="btn-row">
                    <input type="text" id="orion_mission_level" pattern="^[0-9]+$" placeholder="0" size="4" name="orion_mission_level" value="{{ $orionMissionLevel }}">
                    <input type="submit" class="btn" name="set_orion_mission_level" value="{{ __('t_ingame.admin.dev_orion_set_mission_level') }}">
                </div>
            </div>
            <div class="field">
                <label for="orion_lithium">{{ __('t_ingame.admin.dev_orion_lithium') }}</label>
                <div class="btn-row">
                    <input type="text" id="orion_lithium" pattern="^[0-9,.kmb]+$" placeholder="0" size="8" name="orion_lithium">
                    <input type="submit" class="btn" name="add_orion_lithium" value="{{ __('t_ingame.admin.dev_orion_add_lithium') }}">
                </div>
            </div>
        </div>
        @endif

        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_reset_planet') }}</h2>
            <div class="body btn-row">
                <input type="submit" class="btn danger" name="reset_buildings" value="{{ __('t_ingame.admin.dev_reset_buildings') }}">
                <input type="submit" class="btn danger" name="reset_research" value="{{ __('t_ingame.admin.dev_reset_research') }}">
                <input type="submit" class="btn danger" name="reset_units" value="{{ __('t_ingame.admin.dev_reset_units') }}">
                <input type="submit" class="btn danger" name="reset_resources" value="{{ __('t_ingame.admin.dev_reset_resources') }}">
            </div>
        </div>
    </form>

    <form action="{{ route('admin.developershortcuts.update-resources') }}" name="form" method="post">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_add_resources') }}</h2>
            <div class="field">
                <label>{{ __('t_ingame.admin.dev_coordinates') }}</label>
                <div class="coords">
                    <div>
                        <label for="res_galaxy">{{ __('t_ingame.admin.dev_galaxy') }}</label>
                        <input type="text" id="res_galaxy" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->galaxy }}" min="1" max="{{ $settings->numberOfGalaxies() }}" name="galaxy">
                    </div>
                    <div>
                        <label for="res_system">{{ __('t_ingame.admin.dev_system') }}</label>
                        <input type="text" id="res_system" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->system }}" min="1" max="499" name="system">
                    </div>
                    <div>
                        <label for="res_position">{{ __('t_ingame.admin.dev_position') }}</label>
                        <input type="text" id="res_position" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->position }}" min="1" max="15" name="position">
                    </div>
                </div>
                <div class="hint">{{ __('t_ingame.admin.dev_resources_desc') }}</div>
            </div>
            <div class="field">
                <label>{{ __('t_ingame.admin.dev_resources_label') }}</label>
                <div class="res-rows">
                    @foreach (\OGame\Models\Enums\ResourceType::cases() as $resource)
                        <div>
                            <label for="res_{{ $resource->value }}">{{ $resource->name }}:</label>
                            <input type="text" id="res_{{ $resource->value }}" pattern="^[-+0-9,.kmb]+$"
                                   placeholder="0" name="{{ $resource->value }}">
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="body btn-row">
                <input type="submit" class="btn" name="update_resources_planet" value="{{ __('t_ingame.admin.dev_update_resources_planet') }}">
                <input type="submit" class="btn" name="update_resources_moon" value="{{ __('t_ingame.admin.dev_update_resources_moon') }}">
            </div>
        </div>
    </form>

    <form action="{{ route('admin.developershortcuts.create-at-coords') }}" name="form" method="post">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_create_planet_moon') }}</h2>
            <div class="field">
                <label>{{ __('t_ingame.admin.dev_coordinates') }}</label>
                <div class="coords">
                    <div>
                        <label for="coords_galaxy">{{ __('t_ingame.admin.dev_galaxy') }}</label>
                        <input type="text" id="coords_galaxy" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->galaxy }}" min="1" max="{{ $settings->numberOfGalaxies() }}" name="galaxy">
                    </div>
                    <div>
                        <label for="coords_system">{{ __('t_ingame.admin.dev_system') }}</label>
                        <input type="text" id="coords_system" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->system }}" min="1" max="499" name="system">
                    </div>
                    <div>
                        <label for="coords_position">{{ __('t_ingame.admin.dev_position') }}</label>
                        <input type="text" id="coords_position" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->position }}" min="1" max="15" name="position">
                    </div>
                </div>
            </div>
            <div class="field">
                <label>{{ __('t_ingame.admin.dev_moon_size') }}</label>
                <div class="coords">
                    <div>
                        <label for="moon_debris">{{ __('t_ingame.admin.dev_debris_amount') }}</label>
                        <input type="text" id="moon_debris" pattern="^[-+0-9,.kmb]+$"
                               style="width: 160px;" value="2000000" placeholder="2000000" name="moon_debris" title="Total debris (metal+crystal+deuterium) that determines moon size">
                        <div class="muted" style="font-size: 12px; margin-top: 3px;">Examples: 100k, 500k, 1M, 2M</div>
                    </div>
                    <div>
                        <label for="moon_factor">{{ __('t_ingame.admin.dev_x_factor') }}</label>
                        <input type="text" id="moon_factor" pattern="^[0-9]+$"
                               style="width: 160px;" value="" placeholder="Random" name="moon_factor" min="10" max="20" title="X factor in formula (10-20). Leave blank for random.">
                        <div class="muted" style="font-size: 12px; margin-top: 3px;">Leave blank = random</div>
                    </div>
                </div>
                <div class="hint"><em>Formula: diameter = floor((x + 3*debris/100000)^0.5 * 1000)</em></div>
            </div>
            <div class="body btn-row">
                <input type="submit" class="btn" name="create_planet" value="{{ __('t_ingame.admin.dev_create_planet') }}">
                <input type="submit" class="btn" name="create_moon" value="{{ __('t_ingame.admin.dev_create_moon') }}">
                <input type="submit" class="btn danger" name="delete_planet" value="{{ __('t_ingame.admin.dev_delete_planet') }}">
                <input type="submit" class="btn danger" name="delete_moon" value="{{ __('t_ingame.admin.dev_delete_moon') }}">
            </div>
        </div>
    </form>

    <form action="{{ route('admin.developershortcuts.create-debris') }}" name="form" method="post">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_create_debris') }}</h2>
            <div class="field">
                <label>{{ __('t_ingame.admin.dev_coordinates') }}</label>
                <div class="coords">
                    <div>
                        <label for="debris_galaxy">{{ __('t_ingame.admin.dev_galaxy') }}</label>
                        <input type="text" id="debris_galaxy" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->galaxy }}" min="1" max="{{ $settings->numberOfGalaxies() }}" name="galaxy">
                    </div>
                    <div>
                        <label for="debris_system">{{ __('t_ingame.admin.dev_system') }}</label>
                        <input type="text" id="debris_system" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->system }}" min="1" max="499" name="system">
                    </div>
                    <div>
                        <label for="debris_position">{{ __('t_ingame.admin.dev_position') }} (1-16)</label>
                        <input type="text" id="debris_position" pattern="^[-+0-9,.kmb]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->position }}" min="1" max="16" name="position">
                    </div>
                </div>
            </div>
            <div class="field">
                <label>{{ __('t_ingame.admin.dev_debris_resources_label') }}</label>
                <div class="res-rows">
                    @foreach (\OGame\Models\Enums\ResourceType::cases() as $resource)
                        <div>
                            <label for="debris_{{ $resource->value }}">{{ $resource->name }}:</label>
                            <input type="text" id="debris_{{ $resource->value }}" pattern="^[-+0-9,.kmb]+$"
                                   placeholder="0" name="{{ $resource->value }}">
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="body btn-row">
                <input type="submit" class="btn" name="create_debris" value="{{ __('t_ingame.admin.dev_create_debris_btn') }}">
                <input type="submit" class="btn danger" name="delete_debris" value="{{ __('t_ingame.admin.dev_delete_debris_btn') }}">
            </div>
            <div class="field">
                <label>{{ __('t_ingame.admin.dev_quick_shortcut_desc') }}</label>
                <div>
                    <button type="submit" class="secondary" data-expedition-debris>
                        {{ __('t_ingame.admin.dev_create_expedition_debris') }}
                    </button>
                </div>
            </div>
        </div>
    </form>

    <form action="{{ route('admin.developershortcuts.update-dark-matter') }}" name="form" method="post">
        @csrf
        <input type="hidden" name="{{ $panelField }}" value="{{ $panelPage }}">
        <div class="card">
            <h2>{{ __('t_ingame.admin.dev_add_dm') }}</h2>
            <div class="field">
                <label>{{ __('t_ingame.admin.dev_coordinates') }}</label>
                <div class="coords">
                    <div>
                        <label for="dm_galaxy">{{ __('t_ingame.admin.dev_galaxy') }}</label>
                        <input type="text" id="dm_galaxy" pattern="^[0-9]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->galaxy }}" min="1" max="{{ $settings->numberOfGalaxies() }}" name="galaxy">
                    </div>
                    <div>
                        <label for="dm_system">{{ __('t_ingame.admin.dev_system') }}</label>
                        <input type="text" id="dm_system" pattern="^[0-9]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->system }}" min="1" max="499" name="system">
                    </div>
                    <div>
                        <label for="dm_position">{{ __('t_ingame.admin.dev_position') }}</label>
                        <input type="text" id="dm_position" pattern="^[0-9]+$"
                               value="{{ $currentPlanet->getPlanetCoordinates()->position }}" min="1" max="15" name="position">
                    </div>
                </div>
                <div class="hint">{{ __('t_ingame.admin.dev_dm_desc') }}</div>
            </div>
            <div class="field">
                <label for="dark_matter">{{ __('t_ingame.admin.dev_dm_amount') }}</label>
                <div>
                    <input type="text" id="dark_matter" pattern="^[-+0-9,.kmb]+$"
                           placeholder="0" name="dark_matter">
                </div>
            </div>
            <div class="body btn-row">
                <input type="submit" class="btn" name="update_dark_matter" value="{{ __('t_ingame.admin.dev_update_dm') }}">
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    // Quick shortcut: fill the debris form with an expedition debris field (position 16) before it submits.
    document.querySelectorAll('[data-expedition-debris]').forEach(function (button) {
        button.addEventListener('click', function () {
            var form = button.form;
            form.elements.position.value = '16';
            form.elements.metal.value = '100000';
            form.elements.crystal.value = '50000';
            form.elements.deuterium.value = '25000';
        });
    });
</script>
@endpush
