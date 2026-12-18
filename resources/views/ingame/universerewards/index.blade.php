@extends('ingame.layouts.main')

@section('content')

    {{-- The asset build keeps only an old flexbox value for these rows, and .sprite would replace the officer pictures. --}}
    <style>
        #rewardings .normalRewards, #rewardings .additionalRewards { display: flex; }
        #rewardings .singleReward { display: flex; }
        #rewardings .og-itembox .sprite.officers200 { background-image: url('/img/icons/988e932a1e9ecef4a586272cbdb953.jpg'); }
    </style>

    <div id="rewardingcomponent" class="maincontent">
        <div id="inhalt">
            <div id="planet">
                <div id="header_text">
                    <h2>{{ __('t_rewards.title') }}</h2>
                </div>
            </div>
            <div id="rewardings">
                <div class="header">
                    <h2>{{ __('t_rewards.rewards') }}</h2>
                </div>
                <div class="content">
                    @if (!$active)
                        <p style="padding: 20px; text-align: center;">{{ __('t_rewards.no_event') }}</p>
                    @else
                        <div class="rewardlist">
                            <div class="titlebar">
                                <div id="buttonTasks" class="btn_blue" disabled="disabled">{{ __('t_rewards.tasks') }}</div>
                                <div class="tierlist">
                                    @foreach ($tiers as $rank => $threshold)
                                        <div class="btn_blue {{ isset($claimed[$rank]) ? 'undermark' : '' }}" data-tier="{{ $rank }}">{{ __('t_rewards.rank', ['rank' => $rank]) }}</div>
                                    @endforeach
                                </div>
                            </div>
                            <div id="welcome">{{ __('t_rewards.welcome') }}</div>
                            <div id="rewarddescription">{{ __('t_rewards.description') }}
                                <a class="tooltipLeft fright questionIcons" style="display: inline-block;" data-tooltip-title="{{ $nextTasksAt !== null ? __('t_rewards.new_tasks_at', ['time' => \Illuminate\Support\Facades\Date::createFromTimestamp($nextTasksAt)->format('H:i:s')]) . '<br/>' : '' }}{{ __('t_rewards.event_progress', ['day' => $day, 'days' => \OGame\Services\UniverseRewardsService::EVENT_DAYS]) }}">
                                    <span class="rewardDetail"></span>
                                </a>
                            </div>
                            <div class="rewardlist_wrapper">
                                <div class="rewardContent"></div>
                            </div>
                            <div id="tothetier">
                                <a class="tier-button" href="#">{{ __('t_rewards.current_rank') }}</a>
                            </div>
                        </div>
                    @endif
                    <div class="footer"></div>
                </div>
            </div>
            <div class="placeholder"></div>
        </div>
    </div>

    @if ($active)
        <script type="text/javascript">
            var urlSubmitReward = "{{ route('universerewards.submit') }}";
            $(function () {
                new Rewarding({
                    tab: 'tasks',
                    token: "{{ csrf_token() }}",
                    selectedTier: {{ $currentTier }},
                    tiers: @json((object)$tiers),
                    currentTier: {{ $currentTier }},
                    urlFetchTasks: "{{ route('universerewards.tasks') }}",
                    urlFetchRewards: "{{ route('universerewards.rewards') }}"
                });
            });
        </script>
    @endif
@endsection
