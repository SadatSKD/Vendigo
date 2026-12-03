@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" class="flex flex-col items-center gap-3 sm:flex-row sm:justify-between">
        <p class="text-[11px] text-zinc-500">
            @if ($paginator->firstItem())
                Showing <span class="font-bold text-zinc-300">{{ $paginator->firstItem() }}</span>–<span class="font-bold text-zinc-300">{{ $paginator->lastItem() }}</span>
                of <span class="font-bold text-zinc-300">{{ $paginator->total() }}</span>
            @endif
        </p>

        {{-- Phones: previous / next only --}}
        <div class="flex w-full items-center justify-between gap-2 sm:hidden">
            @if ($paginator->onFirstPage())
                <span class="pg pg-off">← Prev</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="pg">← Prev</a>
            @endif
            <span class="text-[11px] text-zinc-500">Page {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="pg">Next →</a>
            @else
                <span class="pg pg-off">Next →</span>
            @endif
        </div>

        {{-- Tablet and up: numbered links --}}
        <div class="hidden flex-wrap items-center justify-end gap-1.5 sm:flex">
            @if ($paginator->onFirstPage())
                <span class="pg pg-off" aria-disabled="true">←</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="pg" aria-label="Previous">←</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-1 text-zinc-600">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="pg pg-current" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="pg" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="pg" aria-label="Next">→</a>
            @else
                <span class="pg pg-off" aria-disabled="true">→</span>
            @endif
        </div>
    </nav>
@endif
