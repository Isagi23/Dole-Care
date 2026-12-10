@php
    $currentPerPage = (int) request('per_page', $default ?? 10);
    $options = $options ?? [10, 25, 50, 100];
    $preservedQuery = collect(request()->query())
        ->except(['per_page', 'page'])
        ->filter(fn ($v) => $v !== null && $v !== '');
@endphp
<form method="GET" action="{{ url()->current() }}" class="inline-flex items-center gap-2 text-xs text-muted-foreground shrink-0">
    @foreach($preservedQuery as $key => $value)
        @if(is_array($value))
            @foreach($value as $item)
                <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
            @endforeach
        @else
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endif
    @endforeach
    <label class="whitespace-nowrap text-xs font-medium text-muted-foreground">Rows per page</label>
    <select name="per_page" onchange="this.form.submit()" aria-label="Rows per page"
            class="h-8 rounded-md border border-border bg-white px-2 text-xs font-medium text-foreground focus:border-[#0038A8] focus:outline-none cursor-pointer tabular-nums">
        @foreach($options as $opt)
            <option value="{{ $opt }}" {{ $currentPerPage === $opt ? 'selected' : '' }}>{{ $opt }}</option>
        @endforeach
    </select>
</form>
