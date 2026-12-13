{{-- Alliance Classes Tab --}}
@php
    $classBoxes = [
        ['class' => \OGame\Enums\AllianceClass::WARRIOR, 'bonuses' => ['warrior_bonus_1', 'warrior_bonus_2', 'warrior_bonus_3', 'warrior_bonus_4']],
        ['class' => \OGame\Enums\AllianceClass::TRADER, 'bonuses' => ['trader_bonus_1', 'trader_bonus_2', 'trader_bonus_3', 'trader_bonus_4', 'trader_bonus_5']],
        ['class' => \OGame\Enums\AllianceClass::RESEARCHER, 'bonuses' => ['researcher_bonus_1', 'researcher_bonus_2', 'researcher_bonus_3']],
    ];
    $canAfford = $darkMatter >= $changeCost;
@endphp
<div id="allianceclassselection">
    <div class="content">
        <h2>{{ __('t_ingame.alliance.select_class_title') }}</h2>
        <p>{{ __('t_ingame.alliance.select_class_note') }}</p>

        <div class="allianceclass boxes">
            @foreach ($classBoxes as $box)
                @php
                    $class = $box['class'];
                    $isActive = $currentClass === $class;
                @endphp
                <div class="allianceclass box {{ $isActive ? 'active' : '' }}" data-alliance-class-id="{{ $class->value }}" data-alliance-class-name="{{ $class->getName() }}" data-alliance-class-price="{{ $changeCost }}">
                    <div class="buttons">
                        @if ($isActive)
                            @if ($canManage)
                                <a class="build-it js_deactivate_alliance_class" href="javascript:void(0);" data-alliance-class-id="{{ $class->value }}">
                                    <span>{{ __('t_ingame.alliance.class_active') }}<br>{{ __('t_ingame.alliance.loca_deactivate') }}</span>
                                </a>
                            @else
                                <a class="build-it_disabled">
                                    <span>{{ __('t_ingame.alliance.class_active') }}</span>
                                </a>
                            @endif
                        @elseif (!$canManage || $cooldownRemaining > 0)
                            <a class="build-it_disabled">
                                <span>{{ $changeCost > 0 ? __('t_ingame.alliance.buy_for') : __('t_ingame.alliance.class_activate') }}@if ($changeCost > 0)<br>{{ \OGame\Facades\AppUtil::formatNumber($changeCost) }} DM @endif</span>
                            </a>
                        @elseif (!$canAfford)
                            <a class="build-it_disabled tooltip js_hideTipOnMobile nodarkmatter" rel="{{ route('premium.index') }}" data-tooltip-title="{{ __('t_ingame.alliance.no_dark_matter') }}">
                                <span>{{ __('t_ingame.alliance.buy_for') }}<br>{{ \OGame\Facades\AppUtil::formatNumber($changeCost) }} DM</span>
                            </a>
                        @else
                            <a class="build-it js_select_alliance_class" href="javascript:void(0);" data-alliance-class-id="{{ $class->value }}" data-alliance-class-name="{{ $class->getName() }}">
                                <span>{{ $changeCost > 0 ? __('t_ingame.alliance.buy_for') : __('t_ingame.alliance.class_activate') }}@if ($changeCost > 0)<br>{{ \OGame\Facades\AppUtil::formatNumber($changeCost) }} DM @endif</span>
                            </a>
                        @endif
                    </div>
                    <div class="sprite allianceclass large {{ $class->getMachineName() }}"></div>
                    <div class="boxClassBoni">
                        <h2>{{ $class->getName() }}</h2>
                        <ul>
                            @foreach ($box['bonuses'] as $bonus)
                                <li class="allianceclass bonus">{{ __('t_ingame.alliance.' . $bonus) }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>

        <br>
    </div>
</div>

<script type="text/javascript">
    $(document).ready(function() {
        var classChangeAppend = @json(__('t_ingame.alliance.loca_class_change_append'))
            .replace('#currentAllianceClassName#', @json($currentClass?->getName() ?? '-'))
            .replace('#lastAllianceClassChange#', @json($lastChange?->format('d.m.Y H:i:s') ?? '-'));

        function postAllianceClass(classId) {
            $.post(@json(route('alliance.class.select')), {
                class_id: classId,
                _token: @json(csrf_token())
            })
            .done(function(response) {
                fadeBox(response.message, response.status !== 'success');
                if (response.status === 'success') {
                    window.location.reload();
                }
            })
            .fail(function(xhr) {
                var response = xhr.responseJSON || {};
                fadeBox(response.message || @json(__('t_ingame.alliance.msg_error')), true);
            });
        }

        $('.js_select_alliance_class').on('click', function(e) {
            e.preventDefault();
            var name = $(this).data('alliance-class-name');
            var text = {{ $changeCost > 0 ? 'true' : 'false' }}
                ? @json(__('t_ingame.alliance.loca_activate_dm')).replace('#allianceClassName#', name).replace('#darkmatter#', @json(\OGame\Facades\AppUtil::formatNumber($changeCost)))
                : @json(__('t_ingame.alliance.loca_activate_item')).replace('#allianceClassName#', name);
            if (@json($currentClass !== null)) {
                text += classChangeAppend;
            }
            var classId = $(this).data('alliance-class-id');
            errorBoxDecision(@json(__('t_ingame.alliance.class_label')), text, @json(__('Yes')), @json(__('No')), function() {
                postAllianceClass(classId);
            });
        });

        $('.js_deactivate_alliance_class').on('click', function(e) {
            e.preventDefault();
            var text = @json(__('t_ingame.alliance.loca_deactivate_note')).replace('#allianceClassName#', @json($currentClass?->getName() ?? ''));
            errorBoxDecision(@json(__('t_ingame.alliance.class_label')), text, @json(__('Yes')), @json(__('No')), function() {
                postAllianceClass(0);
            });
        });
    });
</script>
