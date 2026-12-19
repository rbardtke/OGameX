{{-- Choice for an empty research slot (its tier was reset): own species free, another discovered species for artefacts, or random. --}}
<div class="content-box-s lfdetails" id="lfslot{{ $row['slot'] }}" style="display: none; width: 654px; margin: 0 auto 7px;">
    <div class="header"><h3>{{ __('t_lifeforms.page.select_technology', ['slot' => $row['slot']]) }}</h3></div>
    <div class="content" style="padding: 8px;">
        <p>{{ __('t_lifeforms.page.tier') }} {{ $row['tier'] }} &middot; {{ __('t_lifeforms.page.population_required') }}: {{ \OGame\Facades\AppUtil::formatNumber($row['population_required']) }}</p>
        <table class="list" cellpadding="0" cellspacing="0" style="width: 100%;">
            @foreach ($row['choices'] as $choice)
                <tr>
                    <td>{{ $choice['object']->title }} ({{ $choice['object']->species->getName() }}, {{ __('t_lifeforms.page.level') }} {{ $choice['level'] }})</td>
                    <td class="textRight">{{ $choice['artefacts'] === 0 ? __('t_lifeforms.page.free') : __('t_lifeforms.page.artefacts_cost', ['amount' => $choice['artefacts']]) }}</td>
                    <td class="textRight" style="width: 90px;">
                        <form method="POST" action="{{ route('lifeform.pickresearch') }}">
                            @csrf
                            <input type="hidden" name="return" value="research">
                            <input type="hidden" name="slot" value="{{ $row['slot'] }}">
                            <input type="hidden" name="object_id" value="{{ $choice['object']->id }}">
                            <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.choose') }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </table>
        <form method="POST" action="{{ route('lifeform.pickresearch') }}" style="margin-top: 6px; text-align: center;">
            @csrf
            <input type="hidden" name="return" value="research">
            <input type="hidden" name="slot" value="{{ $row['slot'] }}">
            <input type="hidden" name="random" value="1">
            <button type="submit" class="btn_blue">{{ __('t_lifeforms.page.random_technology') }}</button>
        </form>
    </div>
</div>
