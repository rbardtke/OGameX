{{-- Lifeform building or research queue of the planet. --}}
<div class="content-box-s" style="width: 654px; margin: 0 auto 7px;">
    <div class="header"><h3>{{ $queueTitle }} - {{ __('t_lifeforms.page.queue') }}</h3></div>
    <div class="content" style="padding: 8px;">
        @if (count($queueItems) === 0)
            <p class="smallFont">{{ __('t_lifeforms.page.queue_empty') }}</p>
        @else
            <table class="list" cellpadding="0" cellspacing="0" style="width: 100%;">
                @foreach ($queueItems as $item)
                    <tr>
                        <td>{{ $item['title'] }} ({{ __('t_lifeforms.page.level') }} {{ $item['level'] }})</td>
                        <td>
                            @if ($item['in_progress'])
                                {{ \OGame\Facades\AppUtil::formatTimeDuration($item['remaining']) }}
                            @else
                                {{ __('t_lifeforms.page.waiting') }}
                            @endif
                        </td>
                        <td class="textRight">
                            <form method="POST" action="{{ route('lifeform.cancelbuildrequest') }}">
                                @csrf
                                <input type="hidden" name="return" value="{{ $returnTo ?? 'buildings' }}">
                                <input type="hidden" name="queue_id" value="{{ $item['id'] }}">
                                <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.cancel') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>
    <div class="footer"></div>
</div>
