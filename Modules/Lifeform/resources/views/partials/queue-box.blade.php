{{-- Lifeform building or research queue of the planet, in the production box of the game's other build pages: the
     item in progress (picture, target level, countdown, Halve time / Complete with Dark Matter) and the waiting items. --}}
@php
    $lfType = $kind === 'research' ? 'lfresearch' : 'lfbuilding';
    $active = null;
    $waiting = [];
    foreach ($queueItems as $queueItem) {
        if ($queueItem['in_progress'] && $active === null) {
            $active = $queueItem;
        } else {
            $waiting[] = $queueItem;
        }
    }
@endphp
<div id="productionboxBottom">
    <div class="productionBox{{ $kind === 'research' ? 'Research' : 'Building' }} boxColumn {{ $lfType }}">
        <div id="productionbox{{ $lfType }}component" class="productionbox{{ $lfType }} injectedComponent parent {{ $lfType }}">
            <div class="content-box-s">
                <div class="header">
                    <h3>{{ $kind === 'research' ? __('t_lifeforms.overview.research_title') : __('t_lifeforms.overview.buildings_title') }}</h3>
                </div>
                <div class="content">
                    @if ($active === null)
                        <table cellspacing="0" cellpadding="0" class="construction active">
                            <tbody>
                            <tr>
                                <td colspan="2" class="idle">
                                    {{ $kind === 'research' ? __('t_lifeforms.overview.research_idle') : __('t_lifeforms.overview.buildings_idle') }}
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    @else
                        @php
                            $cancelQuestion = __('t_lifeforms.page.cancel_question', ['title' => $active['title'], 'level' => $active['level']]);
                        @endphp
                        <table cellspacing="0" cellpadding="0" class="construction active">
                            <tbody>
                            <tr>
                                <th colspan="2">{{ $active['title'] }}</th>
                            </tr>
                            <tr class="data">
                                <td class="first" rowspan="3">
                                    <div>
                                        <a href="javascript:void(0);" class="tooltip js_hideTipOnMobile" style="display: block; width: 40px; height: 40px; overflow: hidden;"
                                           onclick="lfCancelQueueItem({{ $active['id'] }}, @js($cancelQuestion)); return false;" title="{{ $cancelQuestion }}">
                                            <span class="lifeformsprite sprite_small small lifeformTech{{ $active['object_id'] }}" style="display: block; transform: scale(0.5); transform-origin: 0 0;"></span>
                                        </a>
                                        <a href="javascript:void(0);" class="tooltip js_hideTipOnMobile abortNow"
                                           onclick="lfCancelQueueItem({{ $active['id'] }}, @js($cancelQuestion)); return false;" title="{{ $cancelQuestion }}">
                                            <img src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" height="15" width="15" alt="">
                                        </a>
                                    </div>
                                </td>
                                <td class="desc ausbau">@lang('Improve to')
                                    <span class="level">@lang('Level') {{ $active['level'] }}</span>
                                </td>
                            </tr>
                            <tr class="data">
                                <td class="desc">@lang('Duration'):</td>
                            </tr>
                            <tr class="data">
                                <td class="desc timer">
                                    <time class="countdown {{ $lfType }}Countdown" data-segments="2">{{ \OGame\Facades\AppUtil::formatTimeDuration($active['remaining'] ?? 0) }}</time>
                                </td>
                            </tr>
                            <tr class="data">
                                <td colspan="2">
                                    @if ($active['dm_halved'])
                                        <a class="build-faster dark_highlight tooltipLeft js_hideTipOnMobile {{ $lfType }}"
                                           title="{{ $kind === 'research' ? __('Instantly completes the current research.') : __('Instantly completes the current building construction.') }}"
                                           href="javascript:void(0);"
                                           rel="{{ route('lifeform.complete') }}?queue_id={{ $active['id'] }}">
                                            <div class="build-finish-img" alt="@lang('Complete')"></div>
                                            <span class="build-txt">@lang('Complete')</span>
                                            <span class="dm_cost">@lang('Costs:') {{ number_format($active['price']) }} DM</span>
                                        </a>
                                    @else
                                        <a class="build-faster dark_highlight tooltipLeft js_hideTipOnMobile {{ $lfType }}"
                                           title="{{ $kind === 'research' ? __('Reduces research time by 50% of the total research time.') : __('Reduces construction time by 50% of the total construction time.') }}"
                                           href="javascript:void(0);"
                                           rel="{{ route('lifeform.halve') }}?queue_id={{ $active['id'] }}">
                                            <div class="build-faster-img" alt="@lang('Halve time')"></div>
                                            <span class="build-txt">@lang('Halve time')</span>
                                            <span class="dm_cost">@lang('Costs:') {{ number_format($active['price']) }} DM</span>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                            </tbody>
                        </table>
                        <script type="text/javascript">
                            @if ($active['dm_halved'])
                            var question{{ $lfType }} = @js(__('t_lifeforms.page.complete_question', ['cost' => number_format($active['price'])]));
                            @else
                            var question{{ $lfType }} = @js(__('t_lifeforms.page.halve_question', ['cost' => number_format($active['price'])]));
                            @endif
                            var price{{ $lfType }} = {{ $active['price'] }};
                            new CountdownTimer('{{ $lfType }}Countdown', {{ $active['remaining'] ?? 0 }}, '{{ url()->current() }}', null, true, 3);
                        </script>
                    @endif

                    @if (count($waiting) > 0)
                        <table class="queue">
                            <tbody>
                            <tr>
                                @foreach ($waiting as $queueItem)
                                    @php $waitingQuestion = __('t_lifeforms.page.cancel_question', ['title' => $queueItem['title'], 'level' => $queueItem['level']]); @endphp
                                    <td>
                                        <a href="javascript:void(0);" class="queue_link tooltip js_hideTipOnMobile dark_highlight_tablet"
                                           onclick="lfCancelQueueItem({{ $queueItem['id'] }}, @js($waitingQuestion)); return false;" title="{{ $waitingQuestion }}">
                                            <span class="lifeformsprite sprite_tiny tiny lifeformTech{{ $queueItem['object_id'] }}" style="display: inline-block;"></span>
                                            <span>{{ $queueItem['level'] }}</span>
                                        </a>
                                    </td>
                                @endforeach
                            </tr>
                            </tbody>
                        </table>
                    @endif
                </div>
                <div class="footer"></div>
            </div>
        </div>
    </div>
</div>
<form id="lfCancelQueueForm" method="POST" action="{{ route('lifeform.cancelbuildrequest') }}" style="display: none;">
    @csrf
    <input type="hidden" name="return" value="{{ $returnTo ?? 'buildings' }}">
    <input type="hidden" name="queue_id" value="">
</form>
<script type="text/javascript">
    function lfCancelQueueItem(queueId, question) {
        errorBoxDecision(LocalizationStrings.notice, question, LocalizationStrings.yes, LocalizationStrings.no, function () {
            var form = document.getElementById('lfCancelQueueForm');
            form.querySelector('input[name="queue_id"]').value = queueId;
            form.submit();
        });
    }
</script>
