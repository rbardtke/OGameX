@php
    // Live's reward sprite: metal (default), crystal (resource-1), deuterium (resource-2), dark matter (resource-4);
    // a ship reward shows the ship's picture.
    $resourceClass = ['metal' => '', 'crystal' => 'resource-1', 'deuterium' => 'resource-2', 'dark_matter' => 'resource-4'];
@endphp
@php $moduleReward = resolve(\OGame\Services\DirectiveRegistry::class)->rewardType($type); @endphp
@if ($moduleReward !== null)
    {{-- A module's reward (e.g. Orion's Lithium, no picture in OGameX yet): the amount with its name. --}}
    @php $rewardName = ($moduleReward['name'])(); @endphp
    <li><span class="technologyReward" title="{{ $rewardName }}">{{ $rewardName }}<br>{{ \OGame\Facades\AppUtil::formatNumber($amount) }}</span></li>
@elseif (array_key_exists($type, $resourceClass))
    <li><span class="resourceReward {{ $resourceClass[$type] }}" title="{{ __('t_directives.reward_' . $type) }}">{{ \OGame\Facades\AppUtil::formatNumber($amount) }}</span></li>
@else
    @php $ship = \OGame\Services\ObjectService::getUnitObjectByMachineName($type); @endphp
    <li><span class="technologyReward" title="{{ $ship->title }}"><img src="{{ asset('img/objects/units/' . $ship->assets->imgSmall) }}" alt="{{ $ship->title }}">{{ \OGame\Facades\AppUtil::formatNumber($amount) }}</span></li>
@endif
