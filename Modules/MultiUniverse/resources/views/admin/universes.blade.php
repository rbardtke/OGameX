@extends('ingame.layouts.main')

@section('content')

    @foreach (['success' => '#99cc00', 'error' => '#d43635'] as $key => $colour)
        @if (session($key))
            <div class="alert" style="color: {{ $colour }}; padding: 5px; text-align: center;">{{ session($key) }}</div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="alert" style="color: #d43635; padding: 5px; text-align: center;">{{ $errors->first() }}</div>
    @endif

    <style>
        #universesAdmin .block { border-bottom: 1px solid #1e2328; padding: 6px 8px; }
        #universesAdmin table { border-collapse: collapse; width: 100%; }
        #universesAdmin th { color: #6f9fc8; font-weight: normal; text-align: left; padding: 2px 3px; font-size: 11px; }
        #universesAdmin td { padding: 2px 3px; vertical-align: middle; }
        #universesAdmin input.textInput { width: 130px; }
        #universesAdmin input.num { width: 40px; text-align: center; }
        #universesAdmin .sub { color: #848484; font-size: 10px; margin: 4px 0 2px; }
        #universesAdmin .current { color: #99cc00; }
    </style>

    <div id="resourcesettingscomponent" class="maincontent">
        <div id="planet" class="shortHeader">
            <h2>{{ __('multiuniverse::t_multiuniverse.title') }}</h2>
        </div>

        <div id="buttonz">
            <div class="header"><h2>{{ __('multiuniverse::t_multiuniverse.title') }}</h2></div>
            <div class="content" id="universesAdmin">
                @if (!$ready)
                    <div class="block">
                        <p>{{ __('multiuniverse::t_multiuniverse.not_installed') }}</p>
                        <p class="sub">php artisan ogamex:universe:install</p>
                    </div>
                @else
                    <div class="block">
                        <p class="sub">{{ __('multiuniverse::t_multiuniverse.lobby', ['database' => $lobbyDatabase]) }}</p>
                        <table>
                            <tr>
                                <th>{{ __('multiuniverse::t_multiuniverse.col_id') }}</th>
                                <th>{{ __('multiuniverse::t_multiuniverse.col_name') }}</th>
                                <th>{{ __('multiuniverse::t_multiuniverse.col_database') }}</th>
                                <th>{{ __('multiuniverse::t_multiuniverse.col_players') }}</th>
                                <th>{{ __('multiuniverse::t_multiuniverse.col_host') }}</th>
                                <th>{{ __('multiuniverse::t_multiuniverse.col_open') }}</th>
                                <th>{{ __('multiuniverse::t_multiuniverse.col_sort') }}</th>
                                <th></th>
                            </tr>
                            @foreach ($universes as $row)
                                @php $universe = $row['model']; @endphp
                                <tr>
                                    <form action="{{ route('multiuniverse.admin.update', ['universe' => $universe->id]) }}" method="post">
                                        @csrf
                                        <td class="{{ $current && $current->id === $universe->id ? 'current' : '' }}">{{ $universe->slug }}</td>
                                        <td>{{ $row['name'] }}</td>
                                        <td>{{ $universe->database }}</td>
                                        <td>{{ number_format($row['players'], 0, ',', '.') }}</td>
                                        <td><input type="text" class="textInput" name="host" value="{{ $universe->host }}" placeholder="{{ __('multiuniverse::t_multiuniverse.host_placeholder') }}"></td>
                                        <td><input type="checkbox" name="is_open" value="1" @checked($universe->is_open)></td>
                                        <td><input type="text" class="textInput num" name="sort" value="{{ $universe->sort }}"></td>
                                        <td><input type="submit" class="btn_blue" value="{{ __('multiuniverse::t_multiuniverse.save') }}"></td>
                                    </form>
                                </tr>
                            @endforeach
                        </table>
                        <p class="sub">{{ __('multiuniverse::t_multiuniverse.settings_hint') }}</p>
                    </div>

                    <div class="block">
                        <h3>{{ __('multiuniverse::t_multiuniverse.new_universe') }}</h3>
                        <form action="{{ route('multiuniverse.admin.store') }}" method="post">
                            @csrf
                            <table>
                                <tr>
                                    <th>{{ __('multiuniverse::t_multiuniverse.col_id') }}</th>
                                    <th>{{ __('multiuniverse::t_multiuniverse.col_name') }}</th>
                                    <th>{{ __('multiuniverse::t_multiuniverse.col_host') }}</th>
                                    <th></th>
                                </tr>
                                <tr>
                                    <td><input type="text" class="textInput" name="slug" maxlength="20" placeholder="s{{ count($universes) + 1 }}" value="{{ old('slug') }}"></td>
                                    <td><input type="text" class="textInput" name="name" maxlength="20" value="{{ old('name') }}"></td>
                                    <td><input type="text" class="textInput" name="host" value="{{ old('host') }}" placeholder="{{ __('multiuniverse::t_multiuniverse.host_placeholder') }}"></td>
                                    <td><input type="submit" class="btn_blue" value="{{ __('multiuniverse::t_multiuniverse.create') }}" onclick="this.value='{{ __('multiuniverse::t_multiuniverse.creating') }}';"></td>
                                </tr>
                            </table>
                            <p class="sub">{{ __('multiuniverse::t_multiuniverse.create_hint') }}</p>
                        </form>
                    </div>
                @endif
            </div>
            <div class="footer"></div>
        </div>
    </div>
@endsection
