@extends('layouts.app')
@section('title', 'Beneficiaries')
@section('page-title', 'Beneficiary Registry')
@section('page-subtitle', 'Search, filter, and manage official masterlist beneficiaries')

@section('content')
@php
    $activeSort = request('sort', 'created_at');
    $activeDir = request('dir', 'desc');
    $nextDir = fn (string $field): string => ($activeSort === $field && $activeDir === 'asc') ? 'desc' : 'asc';
    $activeDropdownFilterCount = collect(['project_id', 'municipality', 'program'])
        ->filter(fn (string $key) => filled(request($key)))
        ->count();
    $trashCount = \App\Models\Beneficiary::onlyTrashed()->count();
@endphp
<div x-data="{
    selected: [],
    selectAll: false,
    selectOverall: false,
    filtersOpen: {{ $activeDropdownFilterCount > 0 ? 'true' : 'false' }},
    openMenuId: null,
    menuStyle: '',
    mergeModal: false,
    primaryBeneficiary: null,
    secondaryBeneficiary: null,
    searchQuery: '',
    candidates: [],
    searching: false,
    submittingMerge: false,
    mergeRemarks: '',

    toggleRowMenu(id, event) {
        if (this.openMenuId === id) {
            this.openMenuId = null;
            return;
        }
        const rect = event.currentTarget.getBoundingClientRect();
        const menuHeight = 176;
        const spaceBelow = window.innerHeight - rect.bottom;
        const top = spaceBelow < menuHeight ? Math.max(12, rect.top - menuHeight - 6) : (rect.bottom + 6);
        const right = Math.max(12, window.innerWidth - rect.right);
        this.menuStyle = `position: fixed; top: ${top}px; right: ${right}px; z-index: 60;`;
        this.openMenuId = id;
    },
    closeRowMenu() {
        this.openMenuId = null;
    },
    toggleAll() {
        if (this.selectAll) {
            this.selected = Array.from(document.querySelectorAll('.beneficiary-cb')).map(cb => cb.value);
        } else {
            this.selected = [];
            this.selectOverall = false;
        }
    },
    updateSelectAll() {
        const allBoxes = document.querySelectorAll('.beneficiary-cb');
        this.selectAll = allBoxes.length > 0 && this.selected.length === allBoxes.length;
        if (!this.selectAll) {
            this.selectOverall = false;
        }
    },
    openMergeModal(beneficiary) {
        this.openMenuId = null;
        this.primaryBeneficiary = beneficiary;
        this.secondaryBeneficiary = null;
        this.searchQuery = beneficiary.last_name || '';
        this.mergeRemarks = 'Merged duplicate record history into primary master profile';
        this.mergeModal = true;
        this.searchCandidates();
    },
    swapPrimarySecondary() {
        const temp = this.primaryBeneficiary;
        this.primaryBeneficiary = this.secondaryBeneficiary;
        this.secondaryBeneficiary = temp;
    },
    selectSecondary(candidate) {
        this.secondaryBeneficiary = candidate;
    },
    async searchCandidates() {
        if (!this.searchQuery || this.searchQuery.trim().length < 2) {
            this.candidates = [];
            return;
        }
        this.searching = true;
        try {
            const excludeId = this.primaryBeneficiary ? this.primaryBeneficiary.id : '';
            const res = await fetch(`{{ route('beneficiaries.search-candidates') }}?q=${encodeURIComponent(this.searchQuery)}&exclude_id=${excludeId}`);
            this.candidates = await res.json();
        } catch (e) {
            this.candidates = [];
        } finally {
            this.searching = false;
        }
    }
}" @keydown.escape.window="closeRowMenu()" @scroll.window="closeRowMenu()">
    {{-- Page Header Row (Matches Reference Image 1 Header Structure) --}}
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-semibold text-foreground tracking-tight">Beneficiaries Masterlist</h1>
            <p class="mt-0.5 text-xs text-muted-foreground">
                Showing <span class="font-semibold text-foreground tabular-nums">{{ number_format($beneficiaries->total()) }}</span> registered beneficiary records across Bukidnon.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {{-- Archives Outline Button --}}
            <a href="{{ route('beneficiaries.archived') }}"
               class="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50">
                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>
                </svg>
                <span>Archives</span>
                @if($trashCount > 0)
                    <span class="rounded-full bg-[#FEF9E2] border border-[#FCD116]/70 px-1.5 py-0.5 text-xs font-semibold text-[#8A6100] tabular-nums">{{ $trashCount }}</span>
                @endif
            </a>

            {{-- Reports Outline Button --}}
            <a href="{{ route('reports.index', request()->query()) }}"
               class="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50">
                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>
                </svg>
                <span>Reports</span>
            </a>

            {{-- Primary Action Button (DOLE Royal Blue) --}}
            @hasanyrole('Admin|Encoder')
            <a href="{{ route('beneficiaries.create') }}" id="btn-add-beneficiary"
               class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#0038A8] px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-[#00297A] focus:ring-2 focus:ring-[#0038A8]/30">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                <span>Register Beneficiary</span>
            </a>
            @endhasanyrole
        </div>
    </div>

    {{-- Bulk Archive Action Confirmation Bar --}}
    @hasanyrole('Admin|Encoder')
    <form action="{{ route('beneficiaries.bulk-delete') }}" method="POST"
          x-show="selected.length > 0"
          x-transition:enter="transition ease-out duration-200"
          x-transition:enter-start="opacity-0 -translate-y-2"
          x-transition:enter-end="opacity-100 translate-y-0"
          @submit.prevent="
              const countText = selectOverall ? 'ALL {{ $beneficiaries->total() }} matching' : selected.length;
              window.confirmAction({
                  title: 'Archive Beneficiary Records',
                  message: 'Are you sure you want to archive ' + countText + ' beneficiary record(s)? Archived records can be restored at any time from the Archives page.',
                  confirmText: 'Yes, Archive ' + countText + ' Record(s)',
                  variant: 'warning'
              }).then(confirmed => { if (confirmed) $el.submit(); });
          "
          class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#FCD116]/80 bg-[#FEF9E2] p-3.5 shadow-2xs" style="display: none;">
        @csrf

        <input type="hidden" name="delete_all_matching" :value="selectOverall ? '1' : '0'">
        <input type="hidden" name="search" value="{{ request('search') }}">
        <input type="hidden" name="program" value="{{ request('program') }}">
        <input type="hidden" name="project_id" value="{{ request('project_id') }}">
        <input type="hidden" name="municipality" value="{{ request('municipality') }}">
        <input type="hidden" name="barangay" value="{{ request('barangay') }}">
        <input type="hidden" name="sector" value="{{ request('sector') }}">
        <input type="hidden" name="has_duplicates" value="{{ request('has_duplicates') }}">

        <div class="flex flex-col sm:flex-row sm:items-center gap-3 text-xs font-semibold text-[#7A5600]">
            <div class="flex items-center gap-2">
                <svg class="h-4.5 w-4.5 text-[#B47E00] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>
                </svg>
                <span x-show="!selectOverall"><span x-text="selected.length" class="font-semibold tabular-nums"></span> record(s) on this page selected for archiving.</span>
                <span x-show="selectOverall" class="font-semibold text-[#8A6100]">All {{ $beneficiaries->total() }} matching beneficiaries selected for archiving.</span>
            </div>

            @if($beneficiaries->total() > $beneficiaries->count())
            <div class="flex items-center">
                <button type="button" x-show="selectAll && !selectOverall" @click="selectOverall = true"
                        class="rounded-lg bg-white hover:bg-[#FEF9E2] px-3 py-1 text-xs font-semibold text-[#8A6100] border border-[#FCD116] transition cursor-pointer">
                    Select overall (All {{ $beneficiaries->total() }} beneficiaries)
                </button>
                <button type="button" x-show="selectOverall" @click="selectOverall = false"
                        class="rounded-lg bg-white hover:bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 border border-border transition cursor-pointer">
                    Clear overall selection
                </button>
            </div>
            @endif
        </div>

        <template x-for="id in selected" :key="id">
            <input type="hidden" name="ids[]" :value="id">
        </template>

        <button type="submit" class="rounded-xl bg-[#B47E00] hover:bg-[#8A6100] px-4 py-1.5 text-xs font-semibold text-white shadow-2xs transition cursor-pointer">
            Archive Selected Records
        </button>
    </form>
    @endhasanyrole

    {{-- Unified White Data Card (shadcn/ui Table) --}}
    <div class="shadcn-table-card">
        {{-- Card Top Toolbar: Left Search + Right Segmented Switcher & Filter Icon --}}
        <form method="GET" action="{{ route('beneficiaries.index') }}">
            @if(request('sector'))
                <input type="hidden" name="sector" value="{{ request('sector') }}">
            @endif
            @if(request('has_duplicates'))
                <input type="hidden" name="has_duplicates" value="{{ request('has_duplicates') }}">
            @endif
            @if(request('barangay'))
                <input type="hidden" name="barangay" value="{{ request('barangay') }}">
            @endif
            @if(request('sort'))
                <input type="hidden" name="sort" value="{{ request('sort') }}">
            @endif
            @if(request('dir'))
                <input type="hidden" name="dir" value="{{ request('dir') }}">
            @endif

            <div class="flex flex-col gap-3 border-b border-border px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                {{-- Left: Clean Rounded Search Box --}}
                <div class="flex w-full items-center rounded-xl border border-input bg-white px-3.5 py-2 transition focus-within:border-[#0038A8] focus-within:ring-2 focus-within:ring-[#0038A8]/15 lg:w-80">
                    <svg class="mr-2.5 h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                    </svg>
                    <input type="text" name="search" aria-label="Search beneficiaries" value="{{ request('search') }}"
                           placeholder="Search name, Gov ID, contact, or address..."
                           class="w-full border-0 bg-transparent p-0 text-xs text-foreground placeholder:text-slate-400 focus:outline-none focus:ring-0">
                    @if(request('search'))
                        <a href="{{ route('beneficiaries.index', request()->except(['search', 'page'])) }}"
                           class="ml-2 shrink-0 text-slate-400 hover:text-slate-600" title="Clear search" aria-label="Clear search">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </a>
                    @endif
                </div>

                {{-- Right: Segmented Pill Control + Filter Drawer Toggle (Reference Image 1 Pattern) --}}
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex flex-wrap items-center gap-0.5 rounded-xl border border-border/90 bg-slate-100/90 p-1">
                        <a href="{{ route('beneficiaries.index', request()->except(['program', 'sector', 'has_duplicates', 'page'])) }}"
                           class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ !request('program') && !request('sector') && !request('has_duplicates') ? 'bg-white text-[#0038A8] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                            All Records
                        </a>

                        @if(!\App\Models\Program::isTupadOnly())
                            @foreach($programs as $prog)
                                <a href="{{ route('beneficiaries.index', array_merge(request()->except(['program', 'page']), ['program' => $prog->code])) }}"
                                   class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ request('program') === $prog->code ? 'bg-white text-[#0038A8] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">{{ $prog->code }}</a>
                            @endforeach
                        @endif

                        <a href="{{ route('beneficiaries.index', array_merge(request()->except(['sector', 'page']), ['sector' => 'senior'])) }}"
                           class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ request('sector') === 'senior' ? 'bg-white text-[#0038A8] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                            Seniors (60+)
                        </a>

                        <a href="{{ route('beneficiaries.index', array_merge(request()->except(['sector', 'page']), ['sector' => 'pwd'])) }}"
                           class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ request('sector') === 'pwd' ? 'bg-white text-[#0038A8] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                            PWD
                        </a>

                        <a href="{{ route('beneficiaries.index', array_merge(request()->except(['has_duplicates', 'page']), ['has_duplicates' => 1])) }}"
                           class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ request('has_duplicates') ? 'bg-white text-[#CE1126] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ request('has_duplicates') ? 'bg-[#CE1126]' : 'bg-[#D99B00]' }}"></span>
                            <span>Flagged Duplicates</span>
                        </a>
                    </div>

                    {{-- Filter Toggle Icon Button --}}
                    <button type="button" @click="filtersOpen = !filtersOpen"
                            :aria-expanded="filtersOpen.toString()"
                            aria-label="Toggle advanced filters"
                            title="Filter by Project Implementation or LGU"
                            class="relative inline-flex h-9 w-9 items-center justify-center rounded-xl border transition cursor-pointer {{ $activeDropdownFilterCount > 0 ? 'border-[#0038A8]/40 bg-[#EEF3FC] text-[#0038A8]' : 'border-border bg-white text-slate-600 hover:bg-slate-50' }}">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.9">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z"/>
                        </svg>
                        @if($activeDropdownFilterCount > 0)
                            <span class="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[#0038A8] px-1 text-xs font-semibold text-white tabular-nums">{{ $activeDropdownFilterCount }}</span>
                        @endif
                    </button>
                </div>
            </div>

            {{-- Collapsible Filter Bar (Project Implementation, LGU, Program) --}}
            <div x-show="filtersOpen" x-transition.opacity.duration.150ms
                 class="flex flex-wrap items-center gap-2.5 border-b border-border bg-[#F8F9FB]/80 px-5 py-3"
                 style="{{ $activeDropdownFilterCount > 0 ? '' : 'display: none;' }}">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Filters:</span>

                @if(!\App\Models\Program::isTupadOnly())
                <select name="program" aria-label="Filter by program" onchange="this.form.submit()"
                        class="h-8 rounded-lg border px-2.5 text-xs font-medium shadow-2xs cursor-pointer {{ request('program') ? 'border-[#0038A8] bg-[#EEF3FC] text-[#0038A8]' : 'border-input bg-white text-slate-700' }}">
                    <option value="">All Programs</option>
                    @foreach($programs as $prog)
                        <option value="{{ $prog->code }}" {{ request('program') === $prog->code ? 'selected' : '' }}>
                            {{ $prog->code }}
                        </option>
                    @endforeach
                </select>
                @endif

                <select name="project_id" aria-label="Filter by project implementation" onchange="this.form.submit()"
                        class="h-8 max-w-[260px] rounded-lg border px-2.5 text-xs font-medium shadow-2xs cursor-pointer {{ request('project_id') ? 'border-[#0038A8] bg-[#EEF3FC] text-[#0038A8]' : 'border-input bg-white text-slate-700' }}">
                    <option value="">All Project Implementations</option>
                    <option value="unassigned" {{ request('project_id') === 'unassigned' ? 'selected' : '' }}>Unassigned to Project</option>
                    @foreach($projects as $proj)
                        <option value="{{ $proj->id }}" {{ (string) request('project_id') === (string) $proj->id ? 'selected' : '' }}>
                            {{ $proj->year ? $proj->year . ' — ' : '' }}{{ $proj->name }}
                        </option>
                    @endforeach
                </select>

                <select name="municipality" aria-label="Filter by municipality" onchange="this.form.submit()"
                        class="h-8 rounded-lg border px-2.5 text-xs font-medium shadow-2xs cursor-pointer {{ request('municipality') ? 'border-[#0038A8] bg-[#EEF3FC] text-[#0038A8]' : 'border-input bg-white text-slate-700' }}">
                    <option value="">All LGUs</option>
                    @foreach($municipalities as $muni)
                        <option value="{{ $muni }}" {{ request('municipality') === $muni ? 'selected' : '' }}>
                            {{ $muni }}
                        </option>
                    @endforeach
                </select>

                @if(request()->hasAny(['search', 'program', 'project_id', 'municipality', 'barangay', 'sector', 'has_duplicates']))
                    <a href="{{ route('beneficiaries.index') }}"
                       class="inline-flex h-8 items-center rounded-lg border border-border bg-white px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-100">
                        Reset Filters
                    </a>
                @endif
            </div>
        </form>

        {{-- Table Body --}}
        <div class="overflow-x-auto">
            <table class="shadcn-table min-w-[1060px]">
                <thead>
                    <tr>
                        @hasanyrole('Admin|Encoder')
                        <th class="w-11 py-3.5 pl-5 pr-2 text-center">
                            <input type="checkbox" x-model="selectAll" @change="toggleAll()" title="Select All on Page" aria-label="Select all beneficiaries on page"
                                   class="h-4 w-4 rounded border-slate-300 text-[#0038A8] focus:ring-[#0038A8]/25 cursor-pointer">
                        </th>
                        @endhasanyrole

                        {{-- GOV ID (Reference Image 1 CODE Pill Column) --}}
                        <th class="px-4 py-3.5 whitespace-nowrap">
                            <a href="{{ route('beneficiaries.index', array_merge(request()->query(), ['sort' => 'government_id_number', 'dir' => $nextDir('government_id_number')])) }}"
                               class="inline-flex items-center gap-1 transition hover:text-[#0038A8] {{ $activeSort === 'government_id_number' ? 'text-[#0038A8]' : '' }}">
                                <span>Gov ID</span>
                                <svg class="h-3 w-3 {{ $activeSort === 'government_id_number' ? 'text-[#0038A8]' : 'text-slate-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    @if($activeSort === 'government_id_number' && $activeDir === 'asc')
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5"/>
                                    @else
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                                    @endif
                                </svg>
                            </a>
                        </th>

                        {{-- BENEFICIARY NAME --}}
                        <th class="px-4 py-3.5 min-w-[230px]">
                            <a href="{{ route('beneficiaries.index', array_merge(request()->query(), ['sort' => 'full_name', 'dir' => $nextDir('full_name')])) }}"
                               class="inline-flex items-center gap-1 transition hover:text-[#0038A8] {{ $activeSort === 'full_name' ? 'text-[#0038A8]' : '' }}">
                                <span>Beneficiary Name</span>
                                <svg class="h-3 w-3 {{ $activeSort === 'full_name' ? 'text-[#0038A8]' : 'text-slate-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    @if($activeSort === 'full_name' && $activeDir === 'asc')
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5"/>
                                    @else
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                                    @endif
                                </svg>
                            </a>
                        </th>

                        {{-- PROGRAM (Reference Image 1 REGISTRY Pill Column) --}}
                        <th class="px-4 py-3.5 whitespace-nowrap">Program</th>

                        {{-- LOCATION --}}
                        <th class="px-4 py-3.5 whitespace-nowrap">
                            <a href="{{ route('beneficiaries.index', array_merge(request()->query(), ['sort' => 'municipality', 'dir' => $nextDir('municipality')])) }}"
                               class="inline-flex items-center gap-1 transition hover:text-[#0038A8] {{ $activeSort === 'municipality' ? 'text-[#0038A8]' : '' }}">
                                <span>Location</span>
                                <svg class="h-3 w-3 {{ $activeSort === 'municipality' ? 'text-[#0038A8]' : 'text-slate-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    @if($activeSort === 'municipality' && $activeDir === 'asc')
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5"/>
                                    @else
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                                    @endif
                                </svg>
                            </a>
                        </th>

                        {{-- PROJECT IMPLEMENTATION --}}
                        <th class="px-4 py-3.5 whitespace-nowrap min-w-[200px]">Project Implementation</th>

                        {{-- STATUS (Reference Image 1 Status Dot-Pill Column) --}}
                        <th class="px-4 py-3.5 whitespace-nowrap">Status</th>

                        {{-- KEBAB ACTION COLUMN --}}
                        <th class="w-12 py-3.5 pl-2 pr-5 text-right">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($beneficiaries as $b)
                        @php
                            $hasDuplicate = $b->duplicateFlags->isNotEmpty() || $b->matchedDuplicateFlags->isNotEmpty();
                            $attachedProjects = $b->beneficiaryPrograms->pluck('project')->filter()->unique('id');
                        @endphp
                        <tr class="transition-colors hover:bg-[#EEF3FC]/35" :class="selected.includes('{{ $b->id }}') ? 'bg-[#EEF3FC]/55' : ''">
                            @hasanyrole('Admin|Encoder')
                            <td class="w-11 py-4 pl-5 pr-2 text-center align-middle">
                                <input type="checkbox" value="{{ $b->id }}" x-model="selected" @change="updateSelectAll()" aria-label="Select {{ $b->full_name }}"
                                       class="beneficiary-cb h-4 w-4 rounded border-slate-300 text-[#0038A8] focus:ring-[#0038A8]/25 cursor-pointer">
                            </td>
                            @endhasanyrole

                            {{-- GOV ID Pill Badge (Matches Reference Image 1 EQ-0001 Pill) --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                @if($b->government_id_number)
                                    <span class="inline-flex items-center rounded-lg border border-slate-200/90 bg-slate-100/90 px-2.5 py-1 font-mono text-xs font-semibold text-slate-700 tabular-nums">
                                        {{ $b->government_id_number }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-lg border border-slate-200/70 bg-slate-50 px-2.5 py-1 font-mono text-xs font-medium text-slate-400">
                                        No ID
                                    </span>
                                @endif
                                @if($b->contact_number)
                                    <span class="mt-1 block font-mono text-xs text-slate-500 tabular-nums">{{ $b->contact_number }}</span>
                                @endif
                            </td>

                            {{-- Beneficiary Name + DOB / Age / Sector Chips --}}
                            <td class="px-4 py-4 align-middle min-w-[230px]">
                                <div class="min-w-0">
                                    <a href="{{ route('beneficiaries.show', $b) }}"
                                       class="block truncate text-sm font-semibold text-slate-900 transition hover:text-[#0038A8] hover:underline"
                                       title="{{ $b->full_name }}">
                                        {{ rtrim($b->full_name, " \\\t\n\r\0\x0B.") }}
                                    </a>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500 tabular-nums">
                                        <span>{{ $b->date_of_birth ? $b->date_of_birth->format('M d, Y') : '—' }}</span>
                                        @if($b->age)
                                            <span class="text-slate-300">&middot;</span>
                                            <span>{{ $b->age }} yrs</span>
                                        @endif
                                        @if($b->sex)
                                            <span class="text-slate-300">&middot;</span>
                                            <span>{{ $b->sex }}</span>
                                        @endif
                                        @if($b->is_senior_citizen)
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-600">Senior</span>
                                        @endif
                                        @if($b->is_pwd)
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-600">PWD</span>
                                        @endif
                                        @if($b->is_student)
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-600">Student</span>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            {{-- Program Pill (Matches Reference Image 1 EQUIPMENT Tinted Pill) --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @forelse($b->beneficiaryPrograms as $bp)
                                        @php
                                            $progCode = $bp->program?->code;
                                            $pillStyle = match ($progCode) {
                                                'TUPAD' => 'bg-[#EEF3FC] text-[#0038A8] border-[#0038A8]/20',
                                                'SPES' => 'bg-purple-50 text-purple-800 border-purple-200',
                                                'DILP' => 'bg-[#ECFDF5] text-[#059669] border-[#059669]/20',
                                                default => 'bg-[#FEF9E2] text-[#8A6100] border-[#FCD116]/60',
                                            };
                                        @endphp
                                        <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold uppercase tracking-wide {{ $pillStyle }}">
                                            {{ $progCode }}<span class="ml-1 opacity-75 tabular-nums">{{ $bp->availment_year }}</span>
                                        </span>
                                    @empty
                                        <span class="text-xs text-slate-400 italic">None</span>
                                    @endforelse
                                </div>
                            </td>

                            {{-- Location --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                <span class="block text-sm font-medium text-slate-800">{{ $b->municipality }}</span>
                                <span class="mt-0.5 block max-w-[190px] truncate text-xs text-slate-500" title="{{ $b->address ? $b->address . ', ' : '' }}Brgy. {{ $b->barangay }}">
                                    {{ $b->address ? $b->address . ', ' : '' }}Brgy. {{ $b->barangay }}
                                </span>
                            </td>

                            {{-- Project Implementation --}}
                            <td class="px-4 py-4 align-middle min-w-[200px] max-w-[250px]">
                                @if($attachedProjects->isNotEmpty())
                                    <div class="space-y-1">
                                        @foreach($attachedProjects as $proj)
                                            <div class="min-w-0">
                                                <a href="{{ route('projects.show', $proj) }}"
                                                   class="block truncate text-sm font-medium text-slate-800 transition hover:text-[#0038A8] hover:underline"
                                                   title="{{ $proj->name }}{{ $proj->year ? ' (CY ' . $proj->year . ')' : '' }}">
                                                    {{ $proj->name }}
                                                </a>
                                                <span class="mt-0.5 block truncate text-xs text-slate-500 tabular-nums">
                                                    @if($proj->year)CY {{ $proj->year }}@endif
                                                    @if($proj->implementation_type)
                                                        @if($proj->year) &middot; @endif{{ $proj->implementation_type }}@if($proj->acp_partner_name) ({{ $proj->acp_partner_name }})@endif
                                                    @endif
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400 italic">Unassigned</span>
                                @endif
                            </td>

                            {{-- Status Pill (Matches Reference Image 1 Green Dot Pill) --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                @if($hasDuplicate)
                                    <a href="{{ route('duplicates.index', ['search' => $b->last_name]) }}"
                                       class="inline-flex items-center gap-1.5 rounded-full bg-[#FDF1F2] border border-[#CE1126]/20 px-2.5 py-1 text-xs font-semibold text-[#CE1126] transition hover:bg-[#CE1126] hover:text-white"
                                       title="Review duplicate flags in console">
                                        <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                                        <span>Flagged Match</span>
                                    </a>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#ECFDF5] border border-[#059669]/20 px-2.5 py-1 text-xs font-semibold text-[#059669]">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#059669]"></span>
                                        <span>Verified</span>
                                    </span>
                                @endif
                            </td>

                            {{-- Kebab Action Menu (Matches Reference Image 1 Three-Dot Action Column) --}}
                            <td class="w-12 py-4 pl-2 pr-5 text-right whitespace-nowrap align-middle">
                                <button type="button"
                                        @click.stop="toggleRowMenu({{ $b->id }}, $event)"
                                        :aria-expanded="(openMenuId === {{ $b->id }}).toString()"
                                        aria-label="Actions for {{ $b->full_name }}"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 cursor-pointer">
                                    <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                        <circle cx="12" cy="5.5" r="1.5"/>
                                        <circle cx="12" cy="12" r="1.5"/>
                                        <circle cx="12" cy="18.5" r="1.5"/>
                                    </svg>
                                </button>

                                <div x-show="openMenuId === {{ $b->id }}"
                                     x-transition.opacity.duration.120ms
                                     @click.outside="closeRowMenu()"
                                     :style="menuStyle"
                                     role="menu"
                                     class="w-48 rounded-xl border border-border bg-white p-1.5 text-left shadow-none"
                                     style="display: none;">
                                    <a href="{{ route('beneficiaries.show', $b) }}" role="menuitem"
                                       class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-[#EEF3FC] hover:text-[#0038A8]">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.573 16.49 16.638 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        </svg>
                                        <span>View Profile Details</span>
                                    </a>

                                    @hasanyrole('Admin|Encoder')
                                    <button type="button" role="menuitem"
                                            @click="openMergeModal({{ json_encode($b) }})"
                                            class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-[#EEF3FC] hover:text-[#0038A8] cursor-pointer">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 7.5h-.75A2.25 2.25 0 004.5 9.75v7.5a2.25 2.25 0 002.25 2.25h7.5a2.25 2.25 0 002.25-2.25v-.75m-6-3l3 3m0 0l3-3m-3 3V3.75"/>
                                        </svg>
                                        <span>Merge Duplicate</span>
                                    </button>

                                    <a href="{{ route('beneficiaries.edit', $b) }}" role="menuitem"
                                       class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-100 hover:text-slate-900">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125"/>
                                        </svg>
                                        <span>Edit Beneficiary</span>
                                    </a>

                                    <div class="my-1 border-t border-border"></div>

                                    <form action="{{ route('beneficiaries.destroy', $b) }}" method="POST"
                                          data-confirm="Are you sure you want to archive beneficiary {{ addslashes($b->full_name) }}? It will be moved to Archives and can be restored at any time."
                                          data-confirm-title="Archive Beneficiary"
                                          data-confirm-btn="Yes, Archive Record">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" role="menuitem"
                                                class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-[#CE1126] transition hover:bg-[#FDF1F2] cursor-pointer">
                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>
                                            </svg>
                                            <span>Archive Beneficiary</span>
                                        </button>
                                    </form>
                                    @endhasanyrole
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-14 text-center text-slate-500">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <svg class="h-8 w-8 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/>
                                    </svg>
                                    <p class="text-xs font-medium text-slate-600">No beneficiaries found matching your filter criteria.</p>
                                    @if(request()->hasAny(['search', 'program', 'project_id', 'municipality', 'barangay', 'sector', 'has_duplicates']))
                                        <a href="{{ route('beneficiaries.index') }}" class="mt-1 text-xs font-semibold text-[#0038A8] hover:underline">
                                            Clear all filters
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Unified shadcn/ui Pagination Footer --}}
        <x-table-pagination :paginator="$beneficiaries" label="beneficiaries" class="rounded-b-xl" />
    </div>

    {{-- Beneficiary Merge Modal --}}
    @hasanyrole('Admin|Encoder')
    <div x-show="mergeModal"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 sm:p-6 backdrop-blur-xs overflow-hidden"
         style="display: none;">

        <div x-show="mergeModal"
             x-transition:enter="transition ease-out duration-300 transform"
             x-transition:enter-start="opacity-0 scale-95 translate-y-4"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200 transform"
             x-transition:leave-start="opacity-100 scale-100 translate-y-0"
             x-transition:leave-end="opacity-0 scale-95 translate-y-4"
             class="w-full max-w-3xl rounded-2xl border border-border bg-white shadow-2xl flex flex-col max-h-[90vh] overflow-hidden"
             @click.away="mergeModal = false">

            {{-- Header --}}
            <div class="flex items-center justify-between border-b border-border p-5 bg-white shrink-0">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#0038A8] text-white shadow-xs">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 7.5h-.75A2.25 2.25 0 004.5 9.75v7.5a2.25 2.25 0 002.25 2.25h7.5a2.25 2.25 0 002.25-2.25v-.75m-6-3l3 3m0 0l3-3m-3 3V3.75" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-semibold text-foreground">Merge Duplicate Beneficiary Records</h3>
                        <p class="text-xs text-muted-foreground">Consolidate program availment history and remove duplicate profile</p>
                    </div>
                </div>
                <button type="button" @click="mergeModal = false" class="rounded-xl p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition cursor-pointer">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- Body --}}
            <div class="overflow-y-auto p-5 space-y-4 flex-1 min-h-0">
                <div class="rounded-xl border border-[#0038A8]/20 bg-[#EEF3FC] p-3.5 text-xs text-[#00297A] leading-relaxed">
                    Select which record is the <strong>Primary Master Profile</strong> (retained) and which is the <strong>Secondary Duplicate</strong> (its linked programs and history will transfer to Primary, then secondary will be removed).
                </div>

                {{-- Side-by-Side Comparison --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    {{-- Primary Box --}}
                    <div class="rounded-xl border border-[#059669]/40 bg-[#ECFDF5]/60 p-4 relative">
                        <div class="flex items-center justify-between mb-2">
                            <span class="inline-flex items-center gap-1 rounded-full bg-[#059669] px-2.5 py-0.5 text-xs font-semibold text-white uppercase tracking-wider">
                                Primary (Master to Keep)
                            </span>
                        </div>
                        <template x-if="primaryBeneficiary">
                            <div class="space-y-1 text-xs">
                                <h4 class="text-sm font-semibold text-slate-900" x-text="primaryBeneficiary.full_name"></h4>
                                <p class="text-slate-600">DOB: <span x-text="primaryBeneficiary.date_of_birth ? primaryBeneficiary.date_of_birth.split('T')[0] : '—'"></span> (<span x-text="primaryBeneficiary.age"></span> yrs old)</p>
                                <p class="text-slate-600">Location: <span x-text="primaryBeneficiary.municipality"></span>, Brgy. <span x-text="primaryBeneficiary.barangay"></span></p>
                                <p class="text-slate-600">Gov ID: <span x-text="primaryBeneficiary.government_id_number || 'None'"></span></p>
                                <p class="text-slate-600">Contact: <span x-text="primaryBeneficiary.contact_number || 'None'"></span></p>
                            </div>
                        </template>
                        <template x-if="!primaryBeneficiary">
                            <p class="text-xs text-slate-400 py-4 text-center">No primary beneficiary selected</p>
                        </template>
                    </div>

                    {{-- Secondary Box --}}
                    <div class="rounded-xl border border-[#CE1126]/35 bg-[#FDF1F2]/70 p-4 relative">
                        <div class="flex items-center justify-between mb-2">
                            <span class="inline-flex items-center gap-1 rounded-full bg-[#CE1126] px-2.5 py-0.5 text-xs font-semibold text-white uppercase tracking-wider">
                                Secondary (Merge &amp; Remove)
                            </span>
                        </div>
                        <template x-if="secondaryBeneficiary">
                            <div class="space-y-1 text-xs">
                                <h4 class="text-sm font-semibold text-slate-900" x-text="secondaryBeneficiary.full_name"></h4>
                                <p class="text-slate-600">DOB: <span x-text="secondaryBeneficiary.date_of_birth ? secondaryBeneficiary.date_of_birth.split('T')[0] : '—'"></span> (<span x-text="secondaryBeneficiary.age"></span> yrs old)</p>
                                <p class="text-slate-600">Location: <span x-text="secondaryBeneficiary.municipality"></span>, Brgy. <span x-text="secondaryBeneficiary.barangay"></span></p>
                                <p class="text-slate-600">Gov ID: <span x-text="secondaryBeneficiary.government_id_number || 'None'"></span></p>
                                <p class="text-slate-600">Contact: <span x-text="secondaryBeneficiary.contact_number || 'None'"></span></p>
                            </div>
                        </template>
                        <template x-if="!secondaryBeneficiary">
                            <p class="text-xs text-slate-500 py-4 text-center">Search and select a secondary record below</p>
                        </template>
                    </div>
                </div>

                {{-- Swap Button --}}
                <div class="flex justify-center" x-show="primaryBeneficiary && secondaryBeneficiary">
                    <button type="button" @click="swapPrimarySecondary()"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-input bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition shadow-2xs cursor-pointer">
                        <svg class="h-4 w-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5"/></svg>
                        Swap Primary &amp; Secondary Roles
                    </button>
                </div>

                {{-- Candidate Search --}}
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-slate-800">Search Duplicate Candidate to Merge</label>
                    <div class="flex gap-2">
                        <input type="text" x-model="searchQuery" @input.debounce.300ms="searchCandidates()"
                               placeholder="Type name (e.g., Caliao) or Gov ID..."
                               class="w-full rounded-xl border border-input px-3.5 py-2 text-xs text-slate-900 focus:border-[#0038A8] focus:outline-none">
                        <button type="button" @click="searchCandidates()" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 transition cursor-pointer">
                            Search
                        </button>
                    </div>

                    {{-- Candidate Results List --}}
                    <div class="mt-3 max-h-48 overflow-y-auto space-y-2 pr-1">
                        <div x-show="searching" class="text-xs text-slate-500 text-center py-2">Searching candidates...</div>
                        <template x-for="c in candidates" :key="c.id">
                            <div class="flex items-center justify-between rounded-xl border p-3 text-xs transition"
                                 :class="secondaryBeneficiary && secondaryBeneficiary.id === c.id ? 'border-[#CE1126]/40 bg-[#FDF1F2]/70' : 'border-border bg-white hover:bg-slate-50'">
                                <div>
                                    <h5 class="font-semibold text-slate-900" x-text="c.full_name"></h5>
                                    <p class="text-slate-600">
                                        DOB: <span x-text="c.date_of_birth ? c.date_of_birth.split('T')[0] : '—'"></span> |
                                        <span x-text="c.municipality"></span>, Brgy. <span x-text="c.barangay"></span> |
                                        ID: <span x-text="c.government_id_number || 'N/A'"></span>
                                    </p>
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        <template x-for="bp in c.beneficiary_programs" :key="bp.id">
                                            <span class="rounded bg-[#EEF3FC] text-[#0038A8] px-1.5 py-0.5 text-xs font-semibold" x-text="(bp.program ? bp.program.code : 'Program') + ' (' + bp.availment_year + ')'"></span>
                                        </template>
                                    </div>
                                </div>
                                <button type="button" @click="selectSecondary(c)"
                                        class="rounded-lg px-3 py-1.5 text-xs font-semibold transition cursor-pointer shadow-2xs"
                                        :class="secondaryBeneficiary && secondaryBeneficiary.id === c.id ? 'bg-[#CE1126] text-white' : 'bg-[#EEF3FC] border border-[#0038A8]/25 text-[#0038A8] hover:bg-[#0038A8] hover:text-white'">
                                    <span x-text="secondaryBeneficiary && secondaryBeneficiary.id === c.id ? 'Selected' : 'Select as Duplicate'"></span>
                                </button>
                            </div>
                        </template>
                        <div x-show="!searching && candidates.length === 0 && searchQuery.length >= 2" class="text-xs text-slate-400 text-center py-2">
                            No other matching candidates found.
                        </div>
                    </div>
                </div>

                {{-- Merge Remarks --}}
                <div x-show="primaryBeneficiary && secondaryBeneficiary">
                    <label class="mb-1 block text-xs font-semibold text-slate-800">Merge Justification / Audit Remarks *</label>
                    <input type="text" x-model="mergeRemarks" placeholder="State reason for merging records..."
                           class="w-full rounded-xl border border-input px-3.5 py-2 text-xs text-slate-900 focus:border-[#0038A8] focus:outline-none">
                </div>
            </div>

            {{-- Footer --}}
            <div class="flex items-center justify-end gap-2.5 border-t border-border p-4 bg-[#F8F9FB] shrink-0">
                <button type="button" @click="mergeModal = false" class="rounded-xl border border-border bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                    Cancel
                </button>

                <form action="{{ route('beneficiaries.merge') }}" method="POST"
                      @submit.prevent="
                          if (!primaryBeneficiary || !secondaryBeneficiary) {
                              return;
                          }
                          window.confirmAction({
                              title: 'Merge & Remove Duplicate',
                              message: 'Are you sure you want to merge ' + secondaryBeneficiary.full_name + ' into ' + primaryBeneficiary.full_name + '? This will transfer all program history to ' + primaryBeneficiary.full_name + ' and remove the duplicate record.',
                              confirmText: 'Yes, Merge & Remove',
                              variant: 'danger'
                          }).then((confirmed) => {
                              if (confirmed) {
                                  $el.submit();
                              }
                          });
                      ">
                    @csrf
                    <input type="hidden" name="primary_id" :value="primaryBeneficiary ? primaryBeneficiary.id : ''">
                    <input type="hidden" name="secondary_id" :value="secondaryBeneficiary ? secondaryBeneficiary.id : ''">
                    <input type="hidden" name="remarks" :value="mergeRemarks">

                    <button type="submit"
                            :disabled="!primaryBeneficiary || !secondaryBeneficiary"
                            class="rounded-xl bg-[#0038A8] px-5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-[#00297A] transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                        Execute Merge &amp; Transfer History
                    </button>
                </form>
            </div>
        </div>
    </div>
    @endhasanyrole
</div>
@endsection
