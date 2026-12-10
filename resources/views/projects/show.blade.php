@extends('layouts.app')
@section('title', $project->name)
@section('page-title', $project->name)
@section('page-subtitle', $project->program->code . ' project implementation and enrolled beneficiary roster')

@section('content')
@php
    $durationLabel = $project->implementationDaysLabel();
    $activeDropdownFilterCount = filled($selectedBarangay) ? 1 : 0;
@endphp
<div x-data="{
    ...projectFileViewer(),
    filtersOpen: {{ $activeDropdownFilterCount > 0 ? 'true' : 'false' }}
}">
    {{-- Page Header Row (Matches Beneficiaries Masterlist Header) --}}
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="space-y-1.5">
            <a href="{{ route('projects.index', ['program' => $project->program->code]) }}"
               class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#0038A8] hover:underline">
                &larr; Back to {{ $project->program->code }} Projects
            </a>

            <h1 class="text-xl font-semibold text-foreground tracking-tight">{{ $project->name }}</h1>

            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-muted-foreground tabular-nums">
                <span class="inline-flex items-center rounded-full border border-[#0038A8]/20 bg-[#EEF3FC] px-2.5 py-0.5 text-xs font-semibold text-[#0038A8]">
                    {{ $project->program->code }}
                </span>
                @if($project->implementation_type)
                    <span class="font-medium text-slate-700">
                        {{ $project->implementation_type }}{{ $project->acp_partner_name ? ' — ' . $project->acp_partner_name : '' }}
                    </span>
                    <span class="text-slate-300">&middot;</span>
                @endif
                <span>CY {{ $project->year ?? date('Y') }}</span>
                @if($project->municipality)
                    <span class="text-slate-300">&middot;</span>
                    <span>{{ $project->municipality }}</span>
                @endif
                @if($project->start_date || $project->end_date)
                    <span class="text-slate-300">&middot;</span>
                    <span>{{ $project->start_date ? $project->start_date->format('M d, Y') : 'Open' }} &ndash; {{ $project->end_date ? $project->end_date->format('M d, Y') : 'Ongoing' }}</span>
                @endif
                @if($durationLabel)
                    <span class="text-slate-300">&middot;</span>
                    <span>{{ $durationLabel }}</span>
                @endif
                <span class="text-slate-300">&middot;</span>
                <span class="font-semibold text-[#059669]">
                    {{ number_format($statusCounts['all']) }}{{ $project->target_beneficiaries ? ' / ' . number_format($project->target_beneficiaries) : '' }} Enrolled
                </span>
            </div>

            @if($project->description)
                <p class="max-w-2xl text-xs text-slate-500 leading-relaxed">{{ $project->description }}</p>
            @endif
        </div>

        {{-- Action Controls --}}
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button type="button"
                    data-preview-url="{{ route('projects.file-preview', $project) }}"
                    data-project-name="{{ $project->name }}"
                    @click="openProjectFile($el.dataset.previewUrl, $el.dataset.projectName)"
                    class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-border bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 cursor-pointer"
                    title="View uploaded masterlist file">
                <svg class="h-4 w-4 text-[#0038A8]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <span>View File</span>
            </button>

            @hasanyrole('Admin|Encoder')
            <a href="{{ route('projects.edit', $project) }}"
               class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-border bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                <span>Edit Project</span>
            </a>

            <a href="{{ route('import.index', ['project' => $project->id]) }}"
               class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#0038A8] px-4 text-xs font-semibold text-white transition hover:bg-[#00297A]">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                </svg>
                <span>Import to Project</span>
            </a>

            <form method="POST" action="{{ route('projects.destroy', $project) }}"
                  data-confirm="Delete this project? Enrolled beneficiaries will remain in the database as unassigned."
                  data-confirm-title="Delete Project"
                  data-confirm-btn="Yes, Delete Project"
                  data-confirm-variant="danger">
                @csrf
                @method('DELETE')
                <button type="submit"
                        class="inline-flex h-9 items-center rounded-xl border border-[#CE1126]/25 bg-[#FDF1F2] px-3.5 text-xs font-semibold text-[#CE1126] transition hover:bg-[#CE1126] hover:text-white cursor-pointer"
                        title="Delete project">
                    Delete
                </button>
            </form>
            @endhasanyrole
        </div>
    </div>

    {{-- Unified Roster Table Card (Matches Beneficiaries Design) --}}
    <div class="shadcn-table-card">
        <form method="GET" action="{{ route('projects.show', $project) }}">
            @if($selectedStatus)
                <input type="hidden" name="status" value="{{ $selectedStatus }}">
            @endif
            @if(request()->filled('per_page'))
                <input type="hidden" name="per_page" value="{{ request('per_page') }}">
            @endif

            <div class="flex flex-col gap-3 border-b border-border px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                {{-- Left: Rounded Search Input --}}
                <div class="flex w-full items-center rounded-xl border border-input bg-white px-3.5 py-2 transition focus-within:border-[#0038A8] focus-within:ring-2 focus-within:ring-[#0038A8]/15 lg:w-80">
                    <svg class="mr-2.5 h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                    </svg>
                    <input type="text" name="search" aria-label="Search roster beneficiaries" value="{{ request('search') }}"
                           placeholder="Search name, Gov ID, or contact..."
                           class="w-full border-0 bg-transparent p-0 text-xs text-foreground placeholder:text-slate-400 focus:outline-none focus:ring-0">
                    @if(request('search'))
                        <a href="{{ route('projects.show', array_merge(['project' => $project->id], request()->except(['search', 'page']))) }}"
                           class="ml-2 shrink-0 text-slate-400 hover:text-slate-600" title="Clear search">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </a>
                    @endif
                </div>

                {{-- Right: Segmented Status Pills + Barangay Filter Toggle --}}
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex flex-wrap items-center gap-0.5 rounded-xl border border-border/90 bg-slate-100/90 p-1">
                        <a href="{{ route('projects.show', array_merge(['project' => $project->id], request()->except(['status', 'page']))) }}"
                           class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ !$selectedStatus ? 'bg-white text-[#0038A8]' : 'text-slate-600 hover:text-slate-900' }}">
                            All ({{ number_format($statusCounts['all']) }})
                        </a>
                        <a href="{{ route('projects.show', array_merge(['project' => $project->id], request()->except('page'), ['status' => 'approved'])) }}"
                           class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $selectedStatus === 'approved' ? 'bg-white text-[#059669]' : 'text-slate-600 hover:text-slate-900' }}">
                            Approved ({{ number_format($statusCounts['approved']) }})
                        </a>
                        <a href="{{ route('projects.show', array_merge(['project' => $project->id], request()->except('page'), ['status' => 'pending'])) }}"
                           class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $selectedStatus === 'pending' ? 'bg-white text-[#8A6100]' : 'text-slate-600 hover:text-slate-900' }}">
                            Pending ({{ number_format($statusCounts['pending']) }})
                        </a>
                    </div>

                    <button type="button" @click="filtersOpen = !filtersOpen"
                            :aria-expanded="filtersOpen.toString()"
                            aria-label="Filter by barangay"
                            title="Filter by Barangay"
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

            {{-- Collapsible Barangay Filter Bar --}}
            <div x-show="filtersOpen" x-transition.opacity.duration.150ms
                 class="flex flex-wrap items-center gap-2.5 border-b border-border bg-[#F8F9FB]/80 px-5 py-3"
                 style="{{ $activeDropdownFilterCount > 0 ? '' : 'display: none;' }}">
                <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Filters:</span>

                <select name="barangay" id="filter-barangay" aria-label="Filter by barangay" onchange="this.form.submit()"
                        class="h-8 rounded-lg border px-2.5 text-xs font-medium cursor-pointer {{ $selectedBarangay ? 'border-[#0038A8] bg-[#EEF3FC] text-[#0038A8]' : 'border-input bg-white text-slate-700' }}">
                    <option value="">All Barangays ({{ $statusCounts['all'] }})</option>
                    @foreach($availableBarangays as $b)
                        <option value="{{ $b->barangay }}" @selected($selectedBarangay === $b->barangay)>
                            {{ $b->barangay }} ({{ $b->count }})
                        </option>
                    @endforeach
                </select>

                @if($selectedBarangay || $selectedStatus || request('search'))
                    <a href="{{ route('projects.show', $project) }}"
                       class="inline-flex h-8 items-center rounded-lg border border-border bg-white px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-100">
                        Reset Filters
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="shadcn-table min-w-[900px]">
                <thead>
                    <tr>
                        <th class="py-3.5 pl-5 pr-4 whitespace-nowrap">Gov ID</th>
                        <th class="px-4 py-3.5 min-w-[230px]">Beneficiary Name</th>
                        <th class="px-4 py-3.5 whitespace-nowrap">Location</th>
                        <th class="px-4 py-3.5 whitespace-nowrap">Status</th>
                        <th class="py-3.5 pl-4 pr-5 text-right whitespace-nowrap">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($members as $bp)
                        @php $ben = $bp->beneficiary; @endphp
                        <tr>
                            <td class="py-4 pl-5 pr-4 whitespace-nowrap align-middle">
                                @if($ben->government_id_number)
                                    <span class="inline-flex items-center rounded-lg border border-slate-200/90 bg-slate-100/90 px-2.5 py-1 font-mono text-xs font-semibold text-slate-700 tabular-nums">
                                        {{ $ben->government_id_number }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-lg border border-slate-200/70 bg-slate-50 px-2.5 py-1 font-mono text-xs font-medium text-slate-400">
                                        No ID
                                    </span>
                                @endif
                                @if($ben->contact_number)
                                    <span class="mt-1 block font-mono text-xs text-slate-500 tabular-nums">{{ $ben->contact_number }}</span>
                                @endif
                            </td>

                            <td class="px-4 py-4 align-middle min-w-[230px]">
                                <a href="{{ route('beneficiaries.show', $ben) }}"
                                   class="block truncate text-sm font-semibold text-slate-900 transition hover:text-[#0038A8] hover:underline">
                                    {{ $ben->full_name }}
                                </a>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500 tabular-nums">
                                    <span>{{ $ben->date_of_birth ? $ben->date_of_birth->format('M d, Y') : '—' }}</span>
                                    @if($ben->age)
                                        <span class="text-slate-300">&middot;</span>
                                        <span>{{ $ben->age }} yrs</span>
                                    @endif
                                    @if($ben->sex)
                                        <span class="text-slate-300">&middot;</span>
                                        <span>{{ $ben->sex }}</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                <span class="block text-sm font-medium text-slate-800">{{ $ben->municipality ?? 'Bukidnon' }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Brgy. {{ $ben->barangay ?? 'Central' }}</span>
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                @if($bp->status === 'approved')
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[#059669]/20 bg-[#ECFDF5] px-2.5 py-1 text-xs font-semibold text-[#059669]">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#059669]"></span>
                                        <span>Approved</span>
                                    </span>
                                @elseif($bp->status === 'pending')
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[#FCD116]/70 bg-[#FEF9E2] px-2.5 py-1 text-xs font-semibold text-[#8A6100]">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#D99B00]"></span>
                                        <span>Pending</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[#CE1126]/20 bg-[#FDF1F2] px-2.5 py-1 text-xs font-semibold text-[#CE1126]">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#CE1126]"></span>
                                        <span>{{ ucfirst($bp->status) }}</span>
                                    </span>
                                @endif
                            </td>

                            <td class="py-4 pl-4 pr-5 text-right whitespace-nowrap align-middle">
                                <a href="{{ route('beneficiaries.show', $ben) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-border bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0038A8] transition hover:bg-[#EEF3FC]">
                                    <span>Profile</span>
                                    <span>&rarr;</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-14 text-center text-slate-500">
                                <p class="text-xs font-medium text-slate-600">No beneficiaries found matching your filter criteria.</p>
                                @if($selectedBarangay || $selectedStatus || request('search'))
                                    <a href="{{ route('projects.show', $project) }}" class="mt-1.5 inline-block text-xs font-semibold text-[#0038A8] hover:underline">
                                        Reset filters
                                    </a>
                                @else
                                    <p class="mt-1 text-xs text-slate-400">Import an Excel file with this project selected to enroll beneficiaries.</p>
                                    @hasanyrole('Admin|Encoder')
                                    <div class="mt-3">
                                        <a href="{{ route('import.index', ['project' => $project->id]) }}"
                                           class="inline-flex h-8 items-center rounded-lg bg-[#0038A8] px-3.5 text-xs font-semibold text-white hover:bg-[#00297A] transition">
                                            Import Excel Masterlist Now
                                        </a>
                                    </div>
                                    @endhasanyrole
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pagination :paginator="$members" label="members" class="rounded-b-xl" />
    </div>

    @include('import.partials.file-viewer-modal')
</div>

@push('scripts')
<script>
    function projectFileViewer() {
        return {
            showFileViewer: false,
            isLoadingViewer: false,
            viewerError: '',
            previewData: null,
            viewerSearch: '',
            viewerFilter: 'all',
            viewerPage: 1,
            viewerPerPage: 50,

            get filteredViewerRows() {
                const rows = this.previewData?.preview_rows || [];
                const q = this.viewerSearch.trim().toLowerCase();
                return rows.filter(r => {
                    if (this.viewerFilter === 'valid' && r.status !== 'valid') return false;
                    if (this.viewerFilter === 'invalid' && r.status === 'valid') return false;
                    if (!q) return true;
                    const hay = `${r.row} ${r.no} ${r.last_name} ${r.first_name} ${r.middle_name} ${r.extension} ${r.birthdate} ${r.barangay} ${r.municipality} ${r.id_number} ${r.contact} ${r.dependent}`.toLowerCase();
                    return hay.includes(q);
                });
            },

            get viewerTotalPages() {
                return Math.max(1, Math.ceil(this.filteredViewerRows.length / this.viewerPerPage));
            },

            get paginatedViewerRows() {
                const start = (this.viewerPage - 1) * this.viewerPerPage;
                return this.filteredViewerRows.slice(start, start + this.viewerPerPage);
            },

            async openProjectFile(url, fallbackTitle = 'Project File') {
                this.showFileViewer = true;
                this.isLoadingViewer = true;
                this.viewerError = '';
                this.viewerSearch = '';
                this.viewerFilter = 'all';
                this.viewerPage = 1;
                this.previewData = { filename: fallbackTitle, preview_rows: [], raw_sheet: null };

                try {
                    const response = await fetch(url, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!response.ok) {
                        throw new Error('Could not load file preview.');
                    }
                    this.previewData = await response.json();
                } catch (e) {
                    this.viewerError = 'Unable to load the file content for this project. Please try again.';
                } finally {
                    this.isLoadingViewer = false;
                }
            },
        };
    }
</script>
@endpush
@endsection
