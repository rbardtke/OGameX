<select id="{{ $id }}" name="uni">
    @foreach ($options as $universe)
        <option value="{{ $universe['slug'] }}" @selected($universe['slug'] === $selectedUniverse)>
            @if ($universe['economy'] !== null && $universe['players'] !== null)
                {{ __('lobby::t_lobby.universe_option', ['name' => $universe['name'], 'economy' => $universe['economy'], 'players' => number_format($universe['players'])]) }}
            @else
                {{ $universe['name'] }}
            @endif
            @unless ($universe['open'])
                ({{ __('lobby::t_lobby.universe_closed') }})
            @endunless
        </option>
    @endforeach
</select>
