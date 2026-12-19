@if ($paginator->hasPages())
    <div class="pager">
        @if ($paginator->onFirstPage())<span class="muted">&lsaquo;</span>@else<a href="{{ $paginator->previousPageUrl() }}">&lsaquo;</a>@endif
        <span class="current">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">&rsaquo;</a>@else<span class="muted">&rsaquo;</span>@endif
    </div>
@endif
