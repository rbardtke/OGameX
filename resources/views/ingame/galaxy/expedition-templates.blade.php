{{-- Expedition fleet templates (Admiral), opened from the galaxy's "Expedition Fleet" button: the player's templates
     (use / edit / delete) and the form to add or change one, driven by the game's own script
     (saveExpeditionFleetTemplate(), deleteExpeditionFleetTemplate(), setExpeditionFleetTemplateShips(),
     selectShipsPerFleet()). --}}
<div id="expeditionFleetTemplates" data-title="{{ __('t_ingame.galaxy.expedition_templates') }}">
    @if (!$hasAdmiral)
        <p style="padding: 10px;">{{ __('t_ingame.galaxy.admiral_needed') }}</p>
    @else
        <table class="list" cellpadding="0" cellspacing="0" style="width: 100%; margin-bottom: 8px;">
            <tr>
                <th>{{ __('t_ingame.galaxy.expedition_template_name') }}</th>
                <th>{{ __('t_ingame.galaxy.expedition_template_ships') }}</th>
                <th>{{ __('t_ingame.galaxy.expedition_template_speed') }}</th>
                <th>{{ __('t_ingame.galaxy.expedition_template_time') }}</th>
                <th></th>
            </tr>
            @forelse ($templates as $template)
                <tr>
                    <td>{{ $template['name'] }}</td>
                    <td>
                        @foreach ($template['ships'] as $shipId => $amount)
                            {{ \OGame\Services\ObjectService::getObjectById((int)$shipId)->title }}: {{ \OGame\Facades\AppUtil::formatNumber($amount) }}@if (!$loop->last), @endif
                        @endforeach
                    </td>
                    <td>{{ $template['fleetSpeed'] }}%</td>
                    <td>{{ __('t_ingame.galaxy.expedition_template_hours', ['hours' => $template['expeditionTime']]) }}</td>
                    <td class="textRight" style="white-space: nowrap;">
                        <a href="javascript:void(0);" class="btn_blue" onclick="selectShipsPerFleet({{ $template['id'] }});">{{ __('t_ingame.galaxy.expedition_template_use') }}</a>
                        <a href="javascript:void(0);" class="btn_blue" onclick='setExpeditionFleetTemplateShips(@json((object)$template['ships']), @json($template['name']), {{ $template['id'] }}, {{ $template['expeditionTime'] }}, {{ $template['fleetSpeed'] }});'>{{ __('t_ingame.galaxy.expedition_template_edit') }}</a>
                        <a href="javascript:void(0);" class="btn_blue" onclick="deleteExpeditionFleetTemplate({{ $template['id'] }});">{{ __('t_ingame.galaxy.expedition_template_delete') }}</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">{{ __('t_ingame.galaxy.expedition_template_none') }}</td></tr>
            @endforelse
        </table>

        <form id="expeditionFleetTemplateForm" onsubmit="saveExpeditionFleetTemplate(event);">
            <h3 style="margin: 4px 0;">{{ __('t_ingame.galaxy.expedition_template_new') }}</h3>
            <input type="hidden" id="expeditionFleetTemplateId" name="expeditionFleetTemplateId" value="0">
            <p>
                <label for="expeditionFleetTemplateName">{{ __('t_ingame.galaxy.expedition_template_name') }}:</label>
                <input type="text" id="expeditionFleetTemplateName" name="name" maxlength="30" class="textInput">
            </p>
            <table class="list" cellpadding="0" cellspacing="0" style="width: 100%;">
                @foreach (array_chunk($ships, 2) as $row)
                    <tr>
                        @foreach ($row as $ship)
                            <td>{{ $ship['title'] }}</td>
                            <td><input type="text" class="textInput" style="width: 80px;" id="expeditionFleetTemplateShip_{{ $ship['id'] }}" name="ship[{{ $ship['id'] }}]" value="" onkeyup="checkIntInput(this, 0, 999999999);"></td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
            <p style="margin-top: 6px;">
                <label for="expeditionFleetTemplateSpeedSelect">{{ __('t_ingame.galaxy.expedition_template_speed') }}:</label>
                <select id="expeditionFleetTemplateSpeedSelect" name="speed">
                    @foreach (array_reverse($speeds) as $speed)
                        <option value="{{ $speed }}">{{ $speed }}%</option>
                    @endforeach
                </select>
                <label for="expeditionFleetTemplateHoldingTimeSelect" style="margin-left: 10px;">{{ __('t_ingame.galaxy.expedition_template_time') }}:</label>
                <select id="expeditionFleetTemplateHoldingTimeSelect" name="expeditionTime">
                    @for ($hours = 1; $hours <= $maxExpeditionTime; $hours++)
                        <option value="{{ $hours }}">{{ __('t_ingame.galaxy.expedition_template_hours', ['hours' => $hours]) }}</option>
                    @endfor
                </select>
            </p>
            <p id="expeditionFleetTemplateSpeedWarning" class="overmark" style="display: none;">{{ __('t_ingame.galaxy.expedition_template_speed_warning') }}</p>
            <p class="textRight" style="margin-top: 6px;">
                <a href="javascript:void(0);" id="expeditionFleetTemplateResetForm" class="btn_blue">{{ __('t_ingame.galaxy.expedition_template_reset') }}</a>
                <button type="submit" class="btn_blue">{{ __('t_ingame.galaxy.expedition_template_save') }}</button>
            </p>
        </form>
        <script type="text/javascript">
            var allowedSpeedsInExpeditionTemplate = @json($speeds);
            var fleetTemplateUrl = "{{ route('galaxy.expeditiontemplates.update') }}";
            initExpeditionFleetTemplate();
            $('#expeditionFleetTemplateForm select').ogameDropDown();
        </script>
    @endif
</div>
