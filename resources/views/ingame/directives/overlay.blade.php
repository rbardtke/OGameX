@php
    $fmt = fn (int $amount) => \OGame\Facades\AppUtil::formatNumber($amount);
    // Live's reward sprite: metal (default), crystal (resource-1), deuterium (resource-2), dark matter (resource-4).
    $rewardClass = ['metal' => '', 'crystal' => 'resource-1', 'deuterium' => 'resource-2', 'dark_matter' => 'resource-4'];
    $stateLabel = fn (string $state) => match ($state) {
        'collected' => __('t_directives.collected'),
        'completed' => __('t_directives.collect'),
        'tracked' => __('t_directives.untrack'),
        default => __('t_directives.track'),
    };
    $image = fn (string|null $building) => $building !== null ? '/img/objects/buildings/' . $building . '_small.jpg' : null;
@endphp
<div id="ipioverviewlayer">
    <div id="ipiOverviewHeadbar">{{ __('t_directives.directives') }}</div>
    <div id="ipiOverviewChapters">
        @foreach ($chapters as $id => $item)
            <div class="ipiChapterItem {{ $id === $chapterId ? 'active' : '' }}">
                <a class="ipiOverviewSelectChapter overlay" href="{{ route('directives.overlay', ['chapter' => $id]) }}" data-overlay-same="true">
                    {{ $item['roman'] }}
                    @if ($item['collected'])<span class="icon icon_checkmark"></span>@endif
                </a>
                @if ($item['collectable'] > 0)<span class="ipiHintCollect">{{ $item['collectable'] }}</span>@endif
            </div>
        @endforeach
    </div>
    <div id="ipiOverviewContent">
        <div id="ipiOverviewChapterTitle">{{ __('t_directives.chapter_title', ['roman' => $chapter['roman'], 'title' => __($chapter['title'])]) }}</div>
        <div id="ipiOverviewTasklist">
            @foreach ($tasks as $task)
                <div class="ipiTaskItem" data-taskid="{{ $task['id'] }}" data-state="{{ $task['state'] }}">
                    <div class="ipiTaskItemHeader">
                        <div class="ipiTaskItemTitle">{{ __('t_directives.task_' . $task['id']) }} <span class="ipiTaskCompletedMark icon icon_checkmark"></span></div>
                        <div class="ipiTaskItemProgress" data-progress="{{ $task['progress'] }}" data-total="{{ $task['total'] }}">{{ $task['progress'] }} / {{ $task['total'] }}</div>
                        <div class="ipiTaskItemTrack">{{ $stateLabel($task['state']) }}</div>
                    </div>
                    <div class="ipiTaskItemContent">
                        <div class="ipiTaskItemContentInner">
                            <div class="ipiTaskItemDescription">
                                <div class="ipiTaskItemImage" @if ($image($task['image']) !== null) style="background-image: url('{{ $image($task['image']) }}');" @endif></div>
                                <div class="ipiTaskItemDescriptionInner">{{ __('t_directives.description_' . $task['id']) }}</div>
                            </div>
                            <div class="ipiTaskItemContentSplit">
                                <div class="ipiTaskItemActions">
                                    {{ __('t_directives.complete_missions') }}
                                    <ul class="ipiTaskItemActionsList">
                                        @foreach ($task['actions'] as $action)
                                            <li class="ipiActionItem">{{ $action['title'] }} @if ($action['done'])<span class="icon icon_checkmark"></span>@endif</li>
                                        @endforeach
                                    </ul>
                                </div>
                                <div class="ipiTaskItemRewards">
                                    {{ __('t_directives.mission_rewards') }}
                                    <ul class="ipiRewardsList">
                                        @foreach ($task['reward'] as $type => $amount)
                                            <li><span class="resourceReward {{ $rewardClass[$type] ?? '' }}" title="{{ __('t_directives.reward_' . $type) }}">{{ $fmt($amount) }}</span></li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                            <div class="ipiTaskItemContentCollect">
                                <a href="javascript:void(0);" class="ipiOverviewCollectRewards claimTaskRewards {{ $task['state'] === 'completed' ? '' : 'disabled' }}">{{ $task['state'] === 'collected' ? __('t_directives.collected') : __('t_directives.collect') }}</a>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div id="ipiOverviewChapterRewards">
            <div>
                {{ __('t_directives.chapter_rewards') }}
                <ul class="ipiRewardsList">
                    @foreach ($chapterReward as $type => $amount)
                        <li><span class="resourceReward {{ $rewardClass[$type] ?? '' }}" title="{{ __('t_directives.reward_' . $type) }}">{{ $fmt($amount) }}</span></li>
                    @endforeach
                </ul>
            </div>
            <a href="javascript:void(0);" class="ipiOverviewCollectRewards {{ $chapterCollected || !$chapterComplete ? 'disabled' : '' }}" data-target="{{ $chapterId }}">{{ $chapterCollected ? __('t_directives.chapter_collected') : __('t_directives.claim_all') }}</a>
        </div>
    </div>
    <div id="ipiOverviewFooter"></div>
</div>
<script>
    IPI.initIpiLayer({
        trackTaskUrl: @json(route('directives.track') . '?ajax=1'),
        collectTaskUrl: @json(route('directives.collect-task') . '?ajax=1'),
        collectChapterUrl: @json(route('directives.collect-chapter') . '?ajax=1'),
        loca: {
            LOCA_IPI_TRACK_TASK: @json(__('t_directives.track')),
            LOCA_IPI_UNTRACK_TASK: @json(__('t_directives.untrack')),
            LOCA_IPI_TASK_COLLECTED: @json(__('t_directives.collected')),
            LOCA_IPI_CHAPTER_COLLECTED: @json(__('t_directives.chapter_collected')),
        },
    });
</script>
