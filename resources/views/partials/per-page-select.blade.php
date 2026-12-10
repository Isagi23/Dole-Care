@php
    $currentPerPage = (int) request('per_page', $default ?? 10);
    $options = $options ?? [10, 25, 50, 100];
    $preservedQuery = collect(request()->query())
        ->except(['per_page', 'page'])
        ->filter(fn ($v) => $v !== null && $v !== '');
@endphp
<form method="GET" action="{{ url()->current() }}" class="inline-flex items-center gap-1.5 text-xs text-slate-600 shrink-0">
    @foreach($preservedQuery as $key => $value)
        @if(is_array($value))
            @foreach($value as $item)
                <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
            @endforeach
        @else
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endif
    @endforeach
    <label class="whitespace-nowrap text-xs text-slate-500">Show</label>
    <select name="per_page" onchange="this.form.submit()" aria-label="Rows per page"
            class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-800 shadow-2xs focus:border-blue-700 focus:outline-none cursor-pointer tabular-nums">
        @foreach($options as $opt)
            <option value="{{ $opt }}" {{ $currentPerPage === $opt ? 'selected' : '' }}>{{ $opt }}</option>
        @endforeach
    </select>
    <span class="whitespace-nowrap text-xs text-slate-500">per page</span>
</form>
