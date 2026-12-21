@php
    $fmt = fn (int $amount) => \OGame\Facades\AppUtil::formatNumber($amount);
    $stateLabel = fn (string $state) => match ($state) {
        'collected' => __('t_directives.collected'),
        'completed' => __('t_directives.collect'),
        'tracked' => __('t_directives.untrack'),
        default => __('t_directives.track'),
    };
@endphp
<style>
    /* Live's green tick (chapter tabs, collected tasks, done missions) and its dark collect buttons. */
    #ipioverviewlayer .ipiTick { width: 13px; height: 11px; margin-left: 4px; vertical-align: middle; background: url("/img/icons/b1c7ef5b1164eba44e55b7f6d25d35.gif") no-repeat; }
    #ipioverviewlayer .ipiTick:not(.ipiTaskCompletedMark) { display: inline-block; }
    #ipioverviewlayer .ipiOverviewCollectRewards { background-position: 0 -210px; color: #9c0; text-shadow: none; }
    #ipioverviewlayer .ipiOverviewCollectRewards.disabled { color: #ccc; }
</style>
<div id="ipioverviewlayer">
    <div id="ipiOverviewHeadbar">{{ __('t_directives.directives') }}</div>
    <div id="ipiOverviewChapters">
        @foreach ($chapters as $id => $item)
            <div class="ipiChapterItem btn_blue {{ $id === $chapterId ? 'active' : '' }}">
                <a class="ipiOverviewSelectChapter overlay" href="{{ route('directives.overlay', ['chapter' => $id]) }}" data-overlay-same="true">
                    {{ $item['roman'] }}
                    @if ($item['collected'])<span class="ipiTick"></span>@endif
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
                        <div class="ipiTaskItemTitle">{{ __('t_directives.task_' . $task['id']) }} <span class="ipiTaskCompletedMark ipiTick"></span></div>
                        <div class="ipiTaskItemProgress" data-progress="{{ $task['progress'] }}" data-total="{{ $task['total'] }}">{{ $task['progress'] }} / {{ $task['total'] }}</div>
                        <div class="ipiTaskItemTrack">{{ $stateLabel($task['state']) }}</div>
                    </div>
                    <div class="ipiTaskItemContent">
                        <div class="ipiTaskItemContentInner">
                            <div class="ipiTaskItemDescription">
                                <div class="ipiTaskItemImage" @if ($task['image'] !== null) style="background-image: url('{{ $task['image'] }}');" @endif></div>
                                <div class="ipiTaskItemDescriptionInner">{{ __('t_directives.description_' . $task['id']) }}</div>
                            </div>
                            <div class="ipiTaskItemContentSplit">
                                <div class="ipiTaskItemActions">
                                    {{ __('t_directives.complete_missions') }}
                                    <ul class="ipiTaskItemActionsList">
                                        @foreach ($task['actions'] as $action)
                                            <li class="ipiActionItem">{{ $action['title'] }} @if ($action['done'])<span class="ipiTick"></span>@endif</li>
                                        @endforeach
                                    </ul>
                                </div>
                                <div class="ipiTaskItemRewards">
                                    {{ __('t_directives.mission_rewards') }}
                                    <ul class="ipiRewardsList">
                                        @foreach ($task['reward'] as $type => $amount)
                                            @include('ingame.directives.reward', ['type' => $type, 'amount' => $amount])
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
                        @include('ingame.directives.reward', ['type' => $type, 'amount' => $amount])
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
