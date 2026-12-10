@extends('layouts.app')
@section('title', 'Archived Beneficiaries')
@section('page-title', 'Archived Beneficiaries & Trash Recovery')
@section('page-subtitle', 'View, restore, or permanently delete soft-deleted beneficiary masterlist records')

@section('content')
@php
    $activeSort = request('sort', 'deleted_at');
    $activeDir = request('dir', 'desc');
    $nextDir = fn (string $field): string => ($activeSort === $field && $activeDir === 'asc') ? 'desc' : 'asc';
    $activeDropdownFilterCount = collect(['municipality', 'program'])
        ->filter(fn (string $key) => filled(request($key)))
        ->count();
    $tz = config('app.timezone', 'Asia/Manila');
@endphp
<div x-data="{
    selected: [],
    selectAll: false,
    selectOverall: false,
    filtersOpen: {{ $activeDropdownFilterCount > 0 ? 'true' : 'false' }},
    openMenuId: null,
    menuStyle: '',

    toggleRowMenu(id, event) {
        if (this.openMenuId === id) {
            this.openMenuId = null;
            return;
        }
        const rect = event.currentTarget.getBoundingClientRect();
        const menuHeight = 112;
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
            this.selected = Array.from(document.querySelectorAll('.archived-cb')).map(cb => cb.value);
        } else {
            this.selected = [];
            this.selectOverall = false;
        }
    },
    updateSelectAll() {
        const allBoxes = document.querySelectorAll('.archived-cb');
        this.selectAll = allBoxes.length > 0 && this.selected.length === allBoxes.length;
        if (!this.selectAll) {
            this.selectOverall = false;
        }
    }
}" @keydown.escape.window="closeRowMenu()" @scroll.window="closeRowMenu()">
    {{-- Page Header Row (Matches Beneficiaries Masterlist Header) --}}
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-semibold text-foreground tracking-tight">Archived Beneficiaries</h1>
            <p class="mt-0.5 text-xs text-muted-foreground">
                Showing <span class="font-semibold text-foreground tabular-nums">{{ number_format($beneficiaries->total()) }}</span> archived record{{ $beneficiaries->total() === 1 ? '' : 's' }} &middot; Hidden from active registry and duplicate checking until restored.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('beneficiaries.index') }}"
               class="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/>
                </svg>
                <span>Back to Active Registry</span>
            </a>
        </div>
    </div>

    {{-- Bulk Action Bar (Restore & Permanent Delete) --}}
    @hasanyrole('Admin|Encoder')
    <div x-show="selected.length > 0"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#FCD116]/80 bg-[#FEF9E2] p-3.5" style="display: none;">

        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-[#7A5600]">
            <span class="flex h-6 min-w-6 items-center justify-center rounded-md bg-white px-1.5 text-xs font-semibold text-[#8A6100] border border-[#FCD116] tabular-nums" x-text="selected.length"></span>
            <span>archived record(s) selected</span>

            @if($beneficiaries->total() > $beneficiaries->count())
                <button type="button" x-show="selectAll && !selectOverall" @click="selectOverall = true"
                        class="rounded-lg bg-white hover:bg-[#FEF9E2] px-3 py-1 text-xs font-semibold text-[#8A6100] border border-[#FCD116] transition cursor-pointer">
                    Select all {{ $beneficiaries->total() }} matching
                </button>
                <button type="button" x-show="selectOverall" @click="selectOverall = false"
                        class="rounded-lg bg-white hover:bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 border border-border transition cursor-pointer">
                    Clear overall selection
                </button>
            @endif

            <span x-show="selectOverall"
                  class="rounded-md bg-white border border-[#FCD116] px-2 py-0.5 text-xs font-semibold text-[#8A6100]">
                Targeting ALL {{ $beneficiaries->total() }} matching records
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {{-- Bulk Restore Form --}}
            <form action="{{ route('beneficiaries.bulk-restore') }}" method="POST"
                  @submit.prevent="
                      const countText = selectOverall ? 'ALL {{ $beneficiaries->total() }} matching' : selected.length;
                      window.confirmAction({
                          title: 'Restore Archived Records',
                          message: 'Are you sure you want to restore ' + countText + ' archived beneficiary record(s) back to the active masterlist?',
                          confirmText: 'Yes, Restore Records',
                          variant: 'primary'
                      }).then(confirmed => { if (confirmed) $el.submit(); });
                  " class="inline-flex items-center">
                @csrf
                <input type="hidden" name="restore_all_matching" :value="selectOverall ? '1' : '0'">
                <input type="hidden" name="search" value="{{ request('search') }}">
                <input type="hidden" name="program" value="{{ request('program') }}">
                <input type="hidden" name="municipality" value="{{ request('municipality') }}">
                <template x-for="id in selected" :key="'restore-'+id">
                    <input type="hidden" name="ids[]" :value="id">
                </template>
                <button type="submit" class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#059669] hover:bg-emerald-700 px-3.5 text-xs font-semibold text-white transition cursor-pointer">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/>
                    </svg>
                    <span x-show="!selectOverall">Restore Selected (<span x-text="selected.length"></span>)</span>
                    <span x-show="selectOverall">Restore ALL {{ $beneficiaries->total() }}</span>
                </button>
            </form>

            {{-- Bulk Permanent Delete Form --}}
            <form action="{{ route('beneficiaries.bulk-force-delete') }}" method="POST"
                  @submit.prevent="
                      const countText = selectOverall ? 'ALL {{ $beneficiaries->total() }} matching' : selected.length;
                      window.confirmAction({
                          title: 'Permanently Delete Archived Records?',
                          message: 'WARNING: This action is permanent and cannot be undone. Are you sure you want to permanently delete ' + countText + ' archived beneficiary record(s) and all of their associated history from the database?',
                          confirmText: 'Yes, Delete Permanently',
                          cancelText: 'No, Keep in Archive',
                          variant: 'danger'
                      }).then(confirmed => { if (confirmed) $el.submit(); });
                  " class="inline-flex items-center">
                @csrf
                <input type="hidden" name="delete_all_matching" :value="selectOverall ? '1' : '0'">
                <input type="hidden" name="search" value="{{ request('search') }}">
                <input type="hidden" name="program" value="{{ request('program') }}">
                <input type="hidden" name="municipality" value="{{ request('municipality') }}">
                <template x-for="id in selected" :key="'delete-'+id">
                    <input type="hidden" name="ids[]" :value="id">
                </template>

                <button type="submit" class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#CE1126] hover:bg-red-700 px-3.5 text-xs font-semibold text-white transition cursor-pointer">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/>
                    </svg>
                    <span x-show="!selectOverall">Permanently Delete (<span x-text="selected.length"></span>)</span>
                    <span x-show="selectOverall">Permanently Delete ALL {{ $beneficiaries->total() }}</span>
                </button>
            </form>
        </div>
    </div>
    @endhasanyrole

    {{-- Unified White Data Card (shadcn/ui Table — Matches Beneficiaries Design) --}}
    <div class="shadcn-table-card">
        {{-- Card Top Toolbar: Left Search + Right Quick Pills & Filter Toggle --}}
        <form method="GET" action="{{ route('beneficiaries.archived') }}">
            @if(request('sort'))
                <input type="hidden" name="sort" value="{{ request('sort') }}">
            @endif
            @if(request('dir'))
                <input type="hidden" name="dir" value="{{ request('dir') }}">
            @endif

            <div class="flex flex-col gap-3 border-b border-border px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                {{-- Left: Rounded Search Input --}}
                <div class="flex w-full items-center rounded-xl border border-input bg-white px-3.5 py-2 transition focus-within:border-[#0038A8] focus-within:ring-2 focus-within:ring-[#0038A8]/15 lg:w-80">
                    <svg class="mr-2.5 h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                    </svg>
                    <input type="text" name="search" aria-label="Search archived beneficiaries" value="{{ request('search') }}"
                           placeholder="Search archived name, Gov ID, or contact..."
                           class="w-full border-0 bg-transparent p-0 text-xs text-foreground placeholder:text-slate-400 focus:outline-none focus:ring-0">
                    @if(request('search'))
                        <a href="{{ route('beneficiaries.archived', request()->except(['search', 'page'])) }}"
                           class="ml-2 shrink-0 text-slate-400 hover:text-slate-600" title="Clear search" aria-label="Clear search">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </a>
                    @endif
                </div>

                {{-- Right: Segmented Pill Switcher + Filter Drawer Toggle --}}
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex flex-wrap items-center gap-0.5 rounded-xl border border-border/90 bg-slate-100/90 p-1">
                        <a href="{{ route('beneficiaries.archived', request()->except(['program', 'page'])) }}"
                           class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ !request('program') ? 'bg-white text-[#0038A8]' : 'text-slate-600 hover:text-slate-900' }}">
                            All Archived
                        </a>
                        @if(!\App\Models\Program::isTupadOnly())
                            @foreach($programs as $prog)
                                <a href="{{ route('beneficiaries.archived', array_merge(request()->except(['program', 'page']), ['program' => $prog->code])) }}"
                                   class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ request('program') === $prog->code ? 'bg-white text-[#0038A8]' : 'text-slate-600 hover:text-slate-900' }}">{{ $prog->code }}</a>
                            @endforeach
                        @endif
                    </div>

                    <button type="button" @click="filtersOpen = !filtersOpen"
                            :aria-expanded="filtersOpen.toString()"
                            aria-label="Toggle archive filters"
                            title="Filter by LGU or Program"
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

            {{-- Collapsible Filter Bar --}}
            <div x-show="filtersOpen" x-transition.opacity.duration.150ms
                 class="flex flex-wrap items-center gap-2.5 border-b border-border bg-[#F8F9FB]/80 px-5 py-3"
                 style="{{ $activeDropdownFilterCount > 0 ? '' : 'display: none;' }}">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Filters:</span>

                @if(!\App\Models\Program::isTupadOnly())
                <select name="program" aria-label="Filter by program" onchange="this.form.submit()"
                        class="h-8 rounded-lg border px-2.5 text-xs font-medium cursor-pointer {{ request('program') ? 'border-[#0038A8] bg-[#EEF3FC] text-[#0038A8]' : 'border-input bg-white text-slate-700' }}">
                    <option value="">All Programs</option>
                    @foreach($programs as $prog)
                        <option value="{{ $prog->code }}" {{ request('program') === $prog->code ? 'selected' : '' }}>
                            {{ $prog->code }}
                        </option>
                    @endforeach
                </select>
                @endif

                <select name="municipality" aria-label="Filter by municipality" onchange="this.form.submit()"
                        class="h-8 rounded-lg border px-2.5 text-xs font-medium cursor-pointer {{ request('municipality') ? 'border-[#0038A8] bg-[#EEF3FC] text-[#0038A8]' : 'border-input bg-white text-slate-700' }}">
                    <option value="">All LGUs</option>
                    @foreach($municipalities as $muni)
                        <option value="{{ $muni }}" {{ request('municipality') === $muni ? 'selected' : '' }}>
                            {{ $muni }}
                        </option>
                    @endforeach
                </select>

                @if(request()->hasAny(['search', 'program', 'municipality']))
                    <a href="{{ route('beneficiaries.archived') }}"
                       class="inline-flex h-8 items-center rounded-lg border border-border bg-white px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-100">
                        Reset Filters
                    </a>
                @endif
            </div>
        </form>

        {{-- Table Body (Exact Beneficiaries Column Grammar) --}}
        <div class="overflow-x-auto">
            <table class="shadcn-table min-w-[1060px]">
                <thead>
                    <tr>
                        @hasanyrole('Admin|Encoder')
                        <th class="w-11 py-3.5 pl-5 pr-2 text-center">
                            <input type="checkbox" x-model="selectAll" @change="toggleAll()" title="Select All on Page" aria-label="Select all archived records on page"
                                   class="h-4 w-4 rounded border-slate-300 text-[#0038A8] focus:ring-[#0038A8]/25 cursor-pointer">
                        </th>
                        @endhasanyrole

                        <th class="px-4 py-3.5 whitespace-nowrap">
                            <a href="{{ route('beneficiaries.archived', array_merge(request()->query(), ['sort' => 'government_id_number', 'dir' => $nextDir('government_id_number')])) }}"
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

                        <th class="px-4 py-3.5 min-w-[230px]">
                            <a href="{{ route('beneficiaries.archived', array_merge(request()->query(), ['sort' => 'full_name', 'dir' => $nextDir('full_name')])) }}"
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

                        <th class="px-4 py-3.5 whitespace-nowrap">Program</th>

                        <th class="px-4 py-3.5 whitespace-nowrap">
                            <a href="{{ route('beneficiaries.archived', array_merge(request()->query(), ['sort' => 'municipality', 'dir' => $nextDir('municipality')])) }}"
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

                        <th class="px-4 py-3.5 whitespace-nowrap">
                            <a href="{{ route('beneficiaries.archived', array_merge(request()->query(), ['sort' => 'deleted_at', 'dir' => $nextDir('deleted_at')])) }}"
                               class="inline-flex items-center gap-1 transition hover:text-[#0038A8] {{ $activeSort === 'deleted_at' ? 'text-[#0038A8]' : '' }}">
                                <span>Archived Date</span>
                                <svg class="h-3 w-3 {{ $activeSort === 'deleted_at' ? 'text-[#0038A8]' : 'text-slate-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    @if($activeSort === 'deleted_at' && $activeDir === 'asc')
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5"/>
                                    @else
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                                    @endif
                                </svg>
                            </a>
                        </th>

                        <th class="px-4 py-3.5 whitespace-nowrap">Status</th>

                        @hasanyrole('Admin|Encoder')
                        <th class="w-12 py-3.5 pl-2 pr-5 text-right">
                            <span class="sr-only">Actions</span>
                        </th>
                        @endhasanyrole
                    </tr>
                </thead>
                <tbody>
                    @forelse($beneficiaries as $b)
                        <tr :class="selected.includes('{{ $b->id }}') ? 'bg-[#EEF3FC]/55' : ''">
                            @hasanyrole('Admin|Encoder')
                            <td class="w-11 py-4 pl-5 pr-2 text-center align-middle">
                                <input type="checkbox" value="{{ $b->id }}" x-model="selected" @change="updateSelectAll()" aria-label="Select {{ $b->full_name }}"
                                       class="archived-cb h-4 w-4 rounded border-slate-300 text-[#0038A8] focus:ring-[#0038A8]/25 cursor-pointer">
                            </td>
                            @endhasanyrole

                            {{-- GOV ID Pill Badge --}}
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

                            {{-- Beneficiary Name + DOB / Age / Sex --}}
                            <td class="px-4 py-4 align-middle min-w-[230px]">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900" title="{{ $b->full_name }}">
                                        {{ rtrim($b->full_name, " \\\t\n\r\0\x0B.") }}
                                    </p>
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
                                    </div>
                                </div>
                            </td>

                            {{-- Program Pill --}}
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

                            {{-- Archived Date --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle tabular-nums">
                                <span class="block text-sm font-medium text-slate-800">
                                    {{ $b->deleted_at?->timezone($tz)->format('M d, Y') ?? '—' }}
                                </span>
                                <span class="mt-0.5 block text-xs text-slate-500">
                                    {{ $b->deleted_at?->timezone($tz)->format('h:i A') ?? '' }}
                                </span>
                            </td>

                            {{-- Status Dot-Pill --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FDF1F2] border border-[#CE1126]/20 px-2.5 py-1 text-xs font-semibold text-[#CE1126]">
                                    <span class="h-1.5 w-1.5 rounded-full bg-[#CE1126]"></span>
                                    <span>Archived</span>
                                </span>
                            </td>

                            {{-- Shadow-Free Kebab Action Menu (Restore & Permanent Delete) --}}
                            @hasanyrole('Admin|Encoder')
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
                                    <form action="{{ route('beneficiaries.restore', $b->id) }}" method="POST"
                                          data-confirm="Are you sure you want to restore beneficiary {{ addslashes($b->full_name) }} to the active registry?"
                                          data-confirm-title="Restore Beneficiary"
                                          data-confirm-btn="Yes, Restore Record">
                                        @csrf
                                        <button type="submit" role="menuitem"
                                                class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-[#059669] transition hover:bg-[#ECFDF5] cursor-pointer">
                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/>
                                            </svg>
                                            <span>Restore Record</span>
                                        </button>
                                    </form>

                                    <div class="my-1 border-t border-border"></div>

                                    <form action="{{ route('beneficiaries.force-delete', $b->id) }}" method="POST"
                                          data-confirm="WARNING: This action is permanent and cannot be undone. Are you sure you want to permanently delete {{ addslashes($b->full_name) }} from the database?"
                                          data-confirm-title="Permanently Delete Beneficiary?"
                                          data-confirm-btn="Yes, Delete Permanently"
                                          data-confirm-cancel="No, Keep in Archive"
                                          data-confirm-variant="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" role="menuitem"
                                                class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-[#CE1126] transition hover:bg-[#FDF1F2] cursor-pointer">
                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/>
                                            </svg>
                                            <span>Delete Permanently</span>
                                        </button>
                                    </form>
                                </div>
                            </td>
                            @endhasanyrole
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-14 text-center text-slate-500">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <svg class="h-8 w-8 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>
                                    </svg>
                                    <p class="text-xs font-medium text-slate-600">No archived beneficiaries found matching your filter criteria.</p>
                                    @if(request()->hasAny(['search', 'program', 'municipality']))
                                        <a href="{{ route('beneficiaries.archived') }}" class="mt-1 text-xs font-semibold text-[#0038A8] hover:underline">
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
        <x-table-pagination :paginator="$beneficiaries" label="archived records" class="rounded-b-xl" />
    </div>
</div>
@endsection
