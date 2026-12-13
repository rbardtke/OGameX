{{-- Details panel of a lifeform building or research, shown when its tile is clicked. --}}
<div class="content-box-s lfdetails" id="lfdetails{{ $row['object']->id }}" style="display: none; width: 654px; margin: 0 auto 7px;">
    <div class="header"><h3>{{ $row['object']->title }} ({{ __('t_lifeforms.page.level') }} {{ $row['level'] }})</h3></div>
    <div class="content" style="padding: 8px;">
        @if (isset($row['slot']))
            <p>
                {{ __('t_lifeforms.page.slot') }} {{ $row['slot'] }} ({{ __('t_lifeforms.page.tier') }} {{ $row['tier'] }})
                @if ($row['other_species'])
                    &middot; {{ $row['object']->species->getName() }}
                @endif
                &middot; {{ __('t_lifeforms.page.population_required') }}: {{ \OGame\Facades\AppUtil::formatNumber($row['population_required']) }}
                @if ($row['inactive'])
                    &middot; <span class="overmark">{{ __('t_lifeforms.page.inactive') }}</span>
                @endif
            </p>
            <form method="POST" action="{{ route('lifeform.pickresearch') }}" style="margin-bottom: 6px;">
                @csrf
                <input type="hidden" name="return" value="research">
                <input type="hidden" name="slot" value="{{ $row['slot'] }}">
                <select name="object_id" onchange="this.form.submit()">
                    @foreach ($row['options'] as $option)
                        <option value="{{ $option['object']->id }}" @if ($option['object']->id === $row['object']->id) selected @endif>
                            {{ $option['object']->title }} ({{ $option['object']->species->getName() }}, {{ $option['level'] }})
                        </option>
                    @endforeach
                </select>
            </form>
        @endif
        <table class="list" cellpadding="0" cellspacing="0" style="width: 100%;">
            <tr>
                <td>{{ __('t_lifeforms.page.costs_next') }} ({{ __('t_lifeforms.page.level') }} {{ $row['next_level'] }})</td>
                <td class="textRight">
                    {{ \OGame\Facades\AppUtil::formatNumber($row['price']->metal->get()) }} /
                    {{ \OGame\Facades\AppUtil::formatNumber($row['price']->crystal->get()) }} /
                    {{ \OGame\Facades\AppUtil::formatNumber($row['price']->deuterium->get()) }}
                </td>
            </tr>
            <tr>
                <td>{{ __('t_lifeforms.page.duration') }}</td>
                <td class="textRight">{{ \OGame\Facades\AppUtil::formatTimeDuration($row['duration']) }}</td>
            </tr>
            @if (array_key_exists('energy', $row))
                <tr>
                    <td>{{ __('t_lifeforms.page.energy') }}</td>
                    <td class="textRight">{{ $row['energy'] === null ? '?' : \OGame\Facades\AppUtil::formatNumber($row['energy']) }}</td>
                </tr>
            @endif
        </table>
        <form method="POST" action="{{ route('lifeform.addbuildrequest') }}" style="margin-top: 6px; text-align: right;">
            @csrf
            <input type="hidden" name="return" value="{{ $kind === 'building' ? 'buildings' : 'research' }}">
            <input type="hidden" name="object_id" value="{{ $row['object']->id }}">
            @if ($row['refusal'] !== null)
                <span class="overmark" style="margin-right: 6px;">{{ $row['refusal'] }}</span>
            @endif
            <button type="submit" class="btn_blue" @if ($row['refusal'] !== null) disabled @endif>{{ $kind === 'building' ? __('t_lifeforms.page.improve') : __('t_lifeforms.page.research_button') }}</button>
        </form>
    </div>
    <div class="footer"></div>
</div>
