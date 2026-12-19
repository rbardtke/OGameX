{{-- Expedition fleet templates (Admiral), live's "expeditionfleettemplate" component: opened inline from the
     "Expedition Fleet" button (galaxy deep space row, fleet page) and reloaded by the game's script after a save or
     delete. The slot list (#expeditionFleetTemplates) and the edit dialog (#expeditionFleetTemplatesEdit), driven by
     saveExpeditionFleetTemplate(), deleteExpeditionFleetTemplate(), setExpeditionFleetTemplateShips() and
     resetExpedtionFleetTemplateForm(). --}}
@php
    /** @var list<array{id: int, name: string, ships: array<int|string, int>, fleetSpeed: int, expeditionTime: int}> $templates */
    $slots = [];
    for ($i = 0; $i < $maxTemplates; $i++) {
        $slots[] = $templates[$i] ?? null;
    }
@endphp
<div id="expeditionfleettemplatecomponent">
    <style>
        #expeditionFleetTemplates { width: 630px; }
        #expeditionFleetTemplates table.list { width: 100%; }
        #expeditionFleetTemplates table.list th { color: #6f9fc8; font-weight: normal; padding: 4px 0; }
        #expeditionFleetTemplates table.list td { height: 36px; text-align: center; }
        #expeditionFleetTemplates table.list td.slotNumber { color: #848484; font-weight: bold; width: 40px; }
        #expeditionFleetTemplates table.list td.slotName { width: 170px; }
        #expeditionFleetTemplates table.list td.slotActions { width: 70px; }
        #expeditionFleetTemplates .free { color: #99cc00; }
        #expeditionFleetTemplates .addTemplate { text-align: right; margin: 10px 4px 4px; }
        #expeditionFleetTemplatesEdit { width: 340px; min-width: 340px; }
        #expeditionFleetTemplatesEdit .nameRow { margin: 6px 0 10px; }
        #expeditionFleetTemplatesEdit .nameRow input { width: 280px; }
        #expeditionFleetTemplatesEdit .ships { display: flex; flex-wrap: wrap; gap: 9px 6px; width: 336px; }
        #expeditionFleetTemplatesEdit .ship { display: flex; align-items: center; width: 165px; flex: 0 0 165px; }
        #expeditionFleetTemplatesEdit .ship img { width: 30px; height: 30px; border: 1px solid #2c3640; margin-right: 4px; }
        #expeditionFleetTemplatesEdit .ship label { position: relative; flex: 1; }
        #expeditionFleetTemplatesEdit .ship input { width: 112px; height: 24px; padding: 6px 6px 0; }
        #expeditionFleetTemplatesEdit .ship input:placeholder-shown { padding-top: 0; }
        #expeditionFleetTemplatesEdit .ship .floatingLabel { display: none; position: absolute; left: 8px; top: -2px; font-size: 9px; color: #848484; }
        #expeditionFleetTemplatesEdit .ship input:not(:placeholder-shown) + .floatingLabel { display: block; }
        #expeditionFleetTemplatesEdit .selectRow { text-align: center; margin-top: 14px; color: #6f9fc8; }
        #expeditionFleetTemplatesEdit .buttons { display: flex; justify-content: space-between; margin: 16px 6px 4px; }
        #expeditionFleetTemplatesEdit .buttons .btn_blue { width: 140px; height: 26px; line-height: 26px; font-size: 13px; }
        #expeditionFleetTemplatesEdit #expeditionFleetTemplateSpeedWarning { display: none; color: #d43635; margin-top: 6px; }
    </style>

    <div id="expeditionFleetTemplates" data-title="{{ __('t_ingame.galaxy.expedition_fleet') }}">
        @if (!$hasAdmiral)
            <p style="padding: 10px;">{{ __('t_ingame.galaxy.admiral_needed') }}</p>
        @else
            <table class="list" cellpadding="0" cellspacing="0">
                <tr>
                    <th>#</th><th>{{ __('t_ingame.galaxy.expedition_template_name') }}</th><th>{{ __('t_ingame.galaxy.expedition_template_actions') }}</th>
                    <th>#</th><th>{{ __('t_ingame.galaxy.expedition_template_name') }}</th><th>{{ __('t_ingame.galaxy.expedition_template_actions') }}</th>
                </tr>
                @foreach (array_chunk($slots, 2, true) as $pair)
                    <tr>
                        @foreach ($pair as $index => $template)
                            <td class="slotNumber">{{ $index + 1 }}</td>
                            @if ($template === null)
                                <td class="slotName">--- <span class="free">{{ __('t_ingame.galaxy.expedition_template_free') }}</span> ---</td>
                                <td class="slotActions"></td>
                            @else
                                <td class="slotName">{{ $template['name'] }}</td>
                                <td class="slotActions">
                                    <a href="javascript:void(0);" class="overlay icon_link tooltip" data-overlay-inline="#expeditionFleetTemplatesEdit"
                                       title="{{ __('t_ingame.galaxy.expedition_template_edit') }}"
                                       onclick='setExpeditionFleetTemplateShips(@json((object)$template['ships']), @json($template['name']), {{ $template['id'] }}, {{ $template['expeditionTime'] }}, {{ $template['fleetSpeed'] }});'>
                                        <span class="icon icon_edit"></span>
                                    </a>
                                    <a href="javascript:void(0);" class="icon_link tooltip" title="{{ __('t_ingame.galaxy.expedition_template_delete') }}" onclick="deleteExpeditionFleetTemplate({{ $template['id'] }});">
                                        <span class="icon icon_trash"></span>
                                    </a>
                                </td>
                            @endif
                        @endforeach
                        @if (count($pair) === 1)
                            <td></td><td></td><td></td>
                        @endif
                    </tr>
                @endforeach
            </table>
            <div class="addTemplate">
                <a href="javascript:void(0);" class="btn_blue overlay" data-overlay-inline="#expeditionFleetTemplatesEdit"
                   onclick="resetExpedtionFleetTemplateForm(); $('#expeditionFleetTemplateId').val('0');">{{ __('t_ingame.galaxy.expedition_template_add') }}</a>
            </div>
        @endif
    </div>

    @if ($hasAdmiral)
        <div id="expeditionFleetTemplatesEdit" style="display: none;">
            <form id="expeditionFleetTemplateForm" onsubmit="saveExpeditionFleetTemplate(event);">
                <input type="hidden" id="expeditionFleetTemplateId" name="expeditionFleetTemplateId" value="0">
                <div class="nameRow">
                    <label for="expeditionFleetTemplateName">{{ __('t_ingame.galaxy.expedition_template_name') }}</label>
                    <input type="text" id="expeditionFleetTemplateName" name="name" maxlength="30" class="textInput">
                </div>
                <div class="ships">
                    @foreach ($ships as $ship)
                        <div class="ship">
                            <img src="{{ asset('img/objects/units/' . $ship['image']) }}" alt="{{ $ship['title'] }}">
                            <label>
                                <input type="text" class="textInput" id="expeditionFleetTemplateShip_{{ $ship['id'] }}" name="ship[{{ $ship['id'] }}]" value="" placeholder="{{ $ship['title'] }}" onkeyup="checkIntInput(this, 0, 999999999);">
                                <span class="floatingLabel">{{ $ship['title'] }}</span>
                            </label>
                        </div>
                    @endforeach
                </div>
                <div class="selectRow">
                    <label for="expeditionFleetTemplateHoldingTimeSelect">{{ __('t_ingame.galaxy.expedition_template_time') }}</label>
                    <select id="expeditionFleetTemplateHoldingTimeSelect" name="expeditionTime">
                        @for ($hours = 1; $hours <= $maxExpeditionTime; $hours++)
                            <option value="{{ $hours }}">{{ $hours }}</option>
                        @endfor
                    </select> h
                </div>
                <div class="selectRow">
                    <label for="expeditionFleetTemplateSpeedSelect">{{ __('t_ingame.galaxy.expedition_template_speed') }}</label>
                    <select id="expeditionFleetTemplateSpeedSelect" name="speed">
                        @foreach (array_reverse($speeds) as $speed)
                            <option value="{{ $speed }}">{{ $speed }}</option>
                        @endforeach
                    </select> %
                </div>
                <p id="expeditionFleetTemplateSpeedWarning">{{ __('t_ingame.galaxy.expedition_template_speed_warning') }}</p>
                <div class="buttons">
                    <a href="javascript:void(0);" id="expeditionFleetTemplateResetForm" class="btn_blue">{{ __('t_ingame.galaxy.expedition_template_reset') }}</a>
                    <a href="javascript:void(0);" class="btn_blue" onclick="saveExpeditionFleetTemplate(event);">{{ __('t_ingame.galaxy.expedition_template_save') }}</a>
                </div>
            </form>
        </div>
        <script type="text/javascript">
            $(function () {
                initExpeditionFleetTemplate();
                $('#expeditionFleetTemplateForm select').ogameDropDown();
            });
        </script>
    @endif
</div>
