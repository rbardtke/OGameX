{{-- Hover tooltip of an anomaly wave, in the Fleet movement layout: its ships, and for combat its weapons,
     shielding and armour levels (a delivery wave's Large Cargos otherwise). --}}
<div style="display:none;" id="{{ $tooltipId }}">
    <div class="htmlTooltip">
        <h1>{{ __('t_orion.wave_name', ['wave' => $wave->wave]) }}:</h1>
        <div class="splitLine"></div>
        <table cellpadding="0" cellspacing="0" class="fleetinfo">
            <tr><th colspan="2">{{ __('t_ingame.fleet.ships') }}:</th></tr>
            @if ($wave->npc_fleet !== null)
                @foreach ($wave->npc_fleet['units'] as $machineName => $amount)
                    <tr><td>{{ \OGame\Services\ObjectService::getUnitObjectByMachineName($machineName)->title }}:</td><td class="value">{{ number_format($amount) }}</td></tr>
                @endforeach
                <tr><td colspan="2">&nbsp;</td></tr>
                <tr><td colspan="2">{{ __('t_orion.wave_techs', ['weapon' => $wave->npc_fleet['weapon'], 'shield' => $wave->npc_fleet['shield'], 'armor' => $wave->npc_fleet['armor']]) }}</td></tr>
            @else
                <tr><td>{{ \OGame\Services\ObjectService::getUnitObjectByMachineName('large_cargo')->title }}:</td><td class="value">{{ number_format($wave->convoy_large_cargo) }}</td></tr>
            @endif
        </table>
    </div>
</div>
