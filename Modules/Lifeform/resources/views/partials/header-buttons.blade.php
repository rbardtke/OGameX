{{-- Links to the other lifeform pages, in the header's link slots. --}}
@php
    $lifeformLinks = [
        'buildings' => [route('lifeform.index'), __('t_lifeforms.page.buildings')],
        'research' => [route('lifeform.research'), __('t_lifeforms.page.development')],
        'settings' => [route('lifeform.settings'), __('t_lifeforms.page.lifeforms')],
    ];
    unset($lifeformLinks[$current]);
    $slotNumber = 1;
@endphp
@foreach ($lifeformLinks as [$url, $label])
    <div id="slot0{{ $slotNumber++ }}" class="slot">
        <a href="{{ $url }}">{{ $label }}</a>
    </div>
@endforeach
