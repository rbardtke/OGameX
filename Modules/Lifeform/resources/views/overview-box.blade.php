{{-- Lifeform building or research box of the overview page. --}}
<div id="{{ $box_id }}" class="{{ $box_class }} injectedComponent parent overview">
    <div class="content-box-s">
        <div class="header">
            <h3>{{ $box_title }}</h3>
        </div>
        <div class="content">
            <table cellspacing="0" cellpadding="0" class="construction active">
                <tbody>
                @if ($box_item === null)
                    <tr>
                        <td colspan="2" class="idle">
                            <a class="tooltip js_hideTipOnMobile" title="{{ $idle_tooltip }}" href="{{ ($box_url ?? route('lifeform.index')) }}">
                                {{ $idle_text }}
                                <br>
                                ({{ $idle_link }})
                            </a>
                        </td>
                    </tr>
                @else
                    <tr>
                        <th colspan="2">
                            <a href="{{ ($box_url ?? route('lifeform.index')) }}">{{ $box_item['title'] }}</a>
                        </th>
                    </tr>
                    <tr class="data">
                        <td class="desc">{{ __('t_lifeforms.page.level') }} {{ $box_item['level'] }}</td>
                        <td class="desc timer">{{ \OGame\Facades\AppUtil::formatTimeDuration($box_item['remaining']) }}</td>
                    </tr>
                @endif
                </tbody>
            </table>
        </div>
        <div class="footer"></div>
    </div>
</div>
