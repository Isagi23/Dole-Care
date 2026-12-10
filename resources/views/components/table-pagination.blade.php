@props([
    'paginator',
    'label' => 'results',
    'showPerPage' => true,
    'perPageDefault' => 10,
])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-3 border-t border-border bg-white px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between']) }}>
    <div class="text-xs text-muted-foreground tabular-nums">
        @if($paginator->total() > 0)
            Showing <span class="font-semibold text-foreground">{{ number_format($paginator->firstItem()) }}</span>–<span class="font-semibold text-foreground">{{ number_format($paginator->lastItem()) }}</span> of <span class="font-semibold text-foreground">{{ number_format($paginator->total()) }}</span> {{ $label }}
        @else
            0 {{ $label }} found
        @endif
    </div>

    <div class="flex flex-wrap items-center gap-4">
        @if($showPerPage)
            @include('partials.per-page-select', ['default' => $perPageDefault])
        @endif

        @if($paginator->hasPages())
            {{ $paginator->links() }}
        @else
            <span class="text-xs font-medium text-muted-foreground whitespace-nowrap tabular-nums">
                Page <span class="font-semibold text-foreground">1</span> of <span class="font-semibold text-foreground">1</span>
            </span>
        @endif
    </div>
</div>
