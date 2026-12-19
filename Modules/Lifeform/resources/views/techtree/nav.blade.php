{{-- Tech tree overlay navigation of a lifeform building or research (lifeform research has no requirements). --}}
<nav data-current-action="{{ $currentAction }}">
    <ul>
        @if ($isBuilding)
            <li>
                <a class="overlay" data-action="technologytree" data-overlay-same="true" href="{{ route('lifeform.techtree', ['tab' => 1, 'object_id' => $objectId]) }}">
                    {{ __('t_ingame.techtree.tab_techtree') }}
                </a>
            </li>
        @endif
        <li>
            <a class="overlay" data-action="technologyinformation" data-overlay-same="true" href="{{ route('lifeform.techtree', ['tab' => 2, 'object_id' => $objectId]) }}">
                {{ __('t_ingame.techtree.tab_techinfo') }}
            </a>
        </li>
    </ul>
</nav>
