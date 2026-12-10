@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex items-center justify-end gap-3">
        <span class="text-xs font-medium text-muted-foreground whitespace-nowrap tabular-nums">
            Page <span class="font-semibold text-foreground">{{ number_format($paginator->currentPage()) }}</span> of <span class="font-semibold text-foreground">{{ number_format($paginator->lastPage()) }}</span>
        </span>

        <div class="inline-flex items-center gap-1">
            {{-- First Page --}}
            @if ($paginator->onFirstPage())
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-muted/40 text-slate-300 cursor-not-allowed" aria-disabled="true" title="First page">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18.75 19.5l-7.5-7.5 7.5-7.5m-6 15L5.25 12l7.5-7.5"/>
                    </svg>
                </span>
            @else
                <a href="{{ $paginator->url(1) }}"
                   class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-white text-slate-600 transition-colors hover:bg-muted hover:text-[#0038A8]"
                   aria-label="First page" title="First page">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18.75 19.5l-7.5-7.5 7.5-7.5m-6 15L5.25 12l7.5-7.5"/>
                    </svg>
                </a>
            @endif

            {{-- Previous Page --}}
            @if ($paginator->onFirstPage())
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-muted/40 text-slate-300 cursor-not-allowed" aria-disabled="true" title="Previous page">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                    </svg>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev"
                   class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-white text-slate-600 transition-colors hover:bg-muted hover:text-[#0038A8]"
                   aria-label="{{ __('pagination.previous') }}" title="Previous page">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                    </svg>
                </a>
            @endif

            {{-- Next Page --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next"
                   class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-white text-slate-600 transition-colors hover:bg-muted hover:text-[#0038A8]"
                   aria-label="{{ __('pagination.next') }}" title="Next page">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                    </svg>
                </a>
            @else
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-muted/40 text-slate-300 cursor-not-allowed" aria-disabled="true" title="Next page">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                    </svg>
                </span>
            @endif

            {{-- Last Page --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->url($paginator->lastPage()) }}"
                   class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-white text-slate-600 transition-colors hover:bg-muted hover:text-[#0038A8]"
                   aria-label="Last page" title="Last page">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 4.5l7.5 7.5-7.5 7.5m6-15l7.5 7.5-7.5 7.5"/>
                    </svg>
                </a>
            @else
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-muted/40 text-slate-300 cursor-not-allowed" aria-disabled="true" title="Last page">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 4.5l7.5 7.5-7.5 7.5m6-15l7.5 7.5-7.5 7.5"/>
                    </svg>
                </span>
            @endif
        </div>
    </nav>
@endif
