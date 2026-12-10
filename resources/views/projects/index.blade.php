@extends('layouts.app')
@section('title', 'Program Projects')
@section('page-title', 'Projects Directory')
@section('page-subtitle', 'Manage program projects, view enrolled beneficiaries, and track allocations across Bukidnon')

@section('content')
@php
    $isTupadOnly = \App\Models\Program::isTupadOnly();
    $today = now(config('app.timezone', 'Asia/Manila'))->startOfDay();
@endphp
<div x-data="{
    ...projectFileViewer(),
    openMenuId: null,
    menuStyle: '',
    toggleRowMenu(id, event) {
        if (this.openMenuId === id) {
            this.openMenuId = null;
            return;
        }
        const rect = event.currentTarget.getBoundingClientRect();
        const menuHeight = 180;
        const spaceBelow = window.innerHeight - rect.bottom;
        const top = spaceBelow < menuHeight ? Math.max(12, rect.top - menuHeight - 6) : (rect.bottom + 6);
        const right = Math.max(12, window.innerWidth - rect.right);
        this.menuStyle = `position: fixed; top: ${top}px; right: ${right}px; z-index: 60;`;
        this.openMenuId = id;
    },
    closeRowMenu() {
        this.openMenuId = null;
    }
}" @keydown.escape.window="closeRowMenu()" @scroll.window="closeRowMenu()">
    {{-- Page Header Row (Matches Beneficiaries Masterlist Header) --}}
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-semibold text-foreground tracking-tight">
                {{ $isTupadOnly ? 'TUPAD Projects Masterlist' : 'Program Projects Masterlist' }}
            </h1>
            <p class="mt-0.5 text-xs text-muted-foreground">
                Showing <span class="font-semibold text-foreground tabular-nums">{{ number_format($projects->total()) }}</span> registered project implementation{{ $projects->total() === 1 ? '' : 's' }} across Bukidnon.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('beneficiaries.index', $selected ? ['program' => $selected->code] : []) }}"
               class="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/>
                </svg>
                <span>All Beneficiaries</span>
            </a>

            @hasanyrole('Admin|Encoder')
            <a href="{{ route('import.index') }}"
               class="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                <svg class="h-4 w-4 text-[#059669]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                </svg>
                <span>Import Excel</span>
            </a>

            <a href="{{ route('projects.create', ['program' => $selected?->code ?? 'TUPAD']) }}"
               class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#0038A8] px-4 text-xs font-semibold text-white transition hover:bg-[#00297A] focus:ring-2 focus:ring-[#0038A8]/30">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                <span>New Project</span>
            </a>
            @endhasanyrole
        </div>
    </div>

    {{-- Unified White Data Card (shadcn/ui Table — Matches Beneficiaries Design) --}}
    <div class="shadcn-table-card">
        {{-- Card Top Toolbar: Left Search + Right Program Switcher --}}
        <form method="GET" action="{{ route('projects.index') }}">
            @if($selected)
                <input type="hidden" name="program" value="{{ $selected->code }}">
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
                    <input type="text" name="search" aria-label="Search projects" value="{{ request('search') }}"
                           placeholder="Search project name, town, or year..."
                           class="w-full border-0 bg-transparent p-0 text-xs text-foreground placeholder:text-slate-400 focus:outline-none focus:ring-0">
                    @if(request('search'))
                        <a href="{{ route('projects.index', request()->except(['search', 'page'])) }}"
                           class="ml-2 shrink-0 text-slate-400 hover:text-slate-600" title="Clear search" aria-label="Clear search">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </a>
                    @endif
                </div>

                {{-- Right: Segmented Program Switcher --}}
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex flex-wrap items-center gap-0.5 rounded-xl border border-border/90 bg-slate-100/90 p-1">
                        @if($isTupadOnly)
                            <span class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-[#0038A8] tabular-nums">
                                TUPAD Projects ({{ number_format($totalProjectsCount) }})
                            </span>
                        @else
                            <a href="{{ route('projects.index', request('search') ? ['search' => request('search')] : []) }}"
                               class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ empty($selected) ? 'bg-white text-[#0038A8]' : 'text-slate-600 hover:text-slate-900' }}">
                                All Programs ({{ number_format($totalProjectsCount) }})
                            </a>
                            @foreach($programs as $p)
                                <a href="{{ route('projects.index', array_merge(request()->except('page'), ['program' => $p->code])) }}"
                                   class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $selected?->id === $p->id ? 'bg-white text-[#0038A8]' : 'text-slate-600 hover:text-slate-900' }}">
                                    {{ $p->code }} ({{ number_format($p->projects_count) }})
                                </a>
                            @endforeach
                        @endif
                    </div>

                    @if(request('search') || request('program'))
                        <a href="{{ route('projects.index') }}"
                           class="inline-flex h-9 items-center rounded-xl border border-border bg-white px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                            Reset
                        </a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Projects Data Table --}}
        <div class="overflow-x-auto">
            <table class="shadcn-table min-w-[1040px]">
                <thead>
                    <tr>
                        <th class="py-3.5 pl-5 pr-4 whitespace-nowrap">CY &amp; Program</th>
                        <th class="px-4 py-3.5 min-w-[260px]">Project / Implementation</th>
                        <th class="px-4 py-3.5 whitespace-nowrap">Municipality &amp; Duration</th>
                        <th class="px-4 py-3.5 whitespace-nowrap">Implementation Period</th>
                        <th class="px-4 py-3.5 whitespace-nowrap">Enrolled</th>
                        <th class="px-4 py-3.5 whitespace-nowrap">Status</th>
                        <th class="w-12 py-3.5 pl-2 pr-5 text-right">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($projects as $project)
                        @php
                            $progCode = $project->program->code;
                            $progPill = match ($progCode) {
                                'TUPAD' => 'bg-[#EEF3FC] text-[#0038A8] border-[#0038A8]/20',
                                'SPES' => 'bg-purple-50 text-purple-800 border-purple-200',
                                'DILP' => 'bg-[#ECFDF5] text-[#059669] border-[#059669]/20',
                                default => 'bg-[#FEF9E2] text-[#8A6100] border-[#FCD116]/60',
                            };
                            $durationLabel = $project->implementationDaysLabel();
                            $enrolled = (int) $project->beneficiary_programs_count;
                            $target = (int) ($project->target_beneficiaries ?? 0);
                            $pct = $target > 0 ? min(100, (int) round(($enrolled / $target) * 100)) : null;

                            if ($project->end_date && $project->end_date->lt($today)) {
                                $statusLabel = 'Completed';
                                $statusPill = 'bg-[#ECFDF5] text-[#059669] border-[#059669]/20';
                                $statusDot = 'bg-[#059669]';
                            } elseif ($project->start_date && $project->start_date->gt($today)) {
                                $statusLabel = 'Upcoming';
                                $statusPill = 'bg-[#FEF9E2] text-[#8A6100] border-[#FCD116]/70';
                                $statusDot = 'bg-[#D99B00]';
                            } else {
                                $statusLabel = 'Ongoing';
                                $statusPill = 'bg-[#EEF3FC] text-[#0038A8] border-[#0038A8]/20';
                                $statusDot = 'bg-[#0038A8]';
                            }
                        @endphp
                        <tr>
                            {{-- CY & Program Pill --}}
                            <td class="py-4 pl-5 pr-4 whitespace-nowrap align-middle">
                                <span class="inline-flex items-center rounded-lg border border-slate-200/90 bg-slate-100/90 px-2.5 py-1 font-mono text-xs font-semibold text-slate-700 tabular-nums">
                                    CY {{ $project->year ?? date('Y') }}
                                </span>
                                <span class="mt-1.5 block">
                                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold uppercase tracking-wide {{ $progPill }}">
                                        {{ $progCode }}
                                    </span>
                                </span>
                            </td>

                            {{-- Project / Implementation Name --}}
                            <td class="px-4 py-4 align-middle min-w-[260px] max-w-[340px]">
                                <a href="{{ route('projects.show', $project) }}"
                                   class="block truncate text-sm font-semibold text-slate-900 transition hover:text-[#0038A8] hover:underline"
                                   title="{{ $project->name }}">
                                    {{ $project->name }}
                                </a>
                                <div class="mt-0.5 space-y-0.5 text-xs text-slate-500">
                                    @if($project->implementation_type)
                                        <p class="truncate">
                                            {{ $project->implementation_type }}
                                            @if($project->acp_partner_name)
                                                &middot; <span class="font-medium text-[#0038A8]">ACP Partner: {{ $project->acp_partner_name }}</span>
                                            @endif
                                        </p>
                                    @elseif($project->acp_partner_name)
                                        <p class="truncate font-medium text-[#0038A8]">ACP Partner: {{ $project->acp_partner_name }}</p>
                                    @endif
                                    @if($project->description)
                                        <p class="truncate text-slate-400">{{ $project->description }}</p>
                                    @endif
                                </div>
                            </td>

                            {{-- Municipality & Duration --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                <span class="block text-sm font-medium text-slate-800">{{ $project->municipality ?? 'Bukidnon Field Office' }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500 tabular-nums">
                                    {{ $durationLabel ?: 'Duration not set' }}
                                </span>
                            </td>

                            {{-- Period --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle tabular-nums">
                                @if($project->start_date || $project->end_date)
                                    <span class="block text-sm font-medium text-slate-800">
                                        {{ $project->start_date ? $project->start_date->format('M d, Y') : 'Open' }}
                                    </span>
                                    <span class="mt-0.5 block text-xs text-slate-500">
                                        {{ $project->end_date ? 'to ' . $project->end_date->format('M d, Y') : 'Ongoing' }}
                                    </span>
                                @else
                                    <span class="text-xs text-slate-400 italic">Not scheduled</span>
                                @endif
                            </td>

                            {{-- Enrolled Beneficiaries --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle tabular-nums">
                                <span class="block text-sm font-semibold text-slate-900">
                                    {{ number_format($enrolled) }}@if($target > 0)<span class="font-normal text-slate-400"> / {{ number_format($target) }}</span>@endif
                                </span>
                                @if($pct !== null)
                                    <div class="mt-1.5 flex items-center gap-2">
                                        <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full {{ $pct >= 100 ? 'bg-[#059669]' : 'bg-[#0038A8]' }}" style="width: {{ $pct }}%"></div>
                                        </div>
                                        <span class="text-xs text-slate-500">{{ $pct }}%</span>
                                    </div>
                                @else
                                    <span class="mt-0.5 block text-xs text-slate-500">Beneficiaries</span>
                                @endif
                            </td>

                            {{-- Status Dot-Pill --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold {{ $statusPill }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $statusDot }}"></span>
                                    <span>{{ $statusLabel }}</span>
                                </span>
                            </td>

                            {{-- Shadow-Free Kebab Action Menu --}}
                            <td class="w-12 py-4 pl-2 pr-5 text-right whitespace-nowrap align-middle">
                                <button type="button"
                                        @click.stop="toggleRowMenu({{ $project->id }}, $event)"
                                        :aria-expanded="(openMenuId === {{ $project->id }}).toString()"
                                        aria-label="Actions for {{ $project->name }}"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 cursor-pointer">
                                    <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                        <circle cx="12" cy="5.5" r="1.5"/>
                                        <circle cx="12" cy="12" r="1.5"/>
                                        <circle cx="12" cy="18.5" r="1.5"/>
                                    </svg>
                                </button>

                                <div x-show="openMenuId === {{ $project->id }}"
                                     x-transition.opacity.duration.120ms
                                     @click.outside="closeRowMenu()"
                                     :style="menuStyle"
                                     role="menu"
                                     class="w-48 rounded-xl border border-border bg-white p-1.5 text-left shadow-none"
                                     style="display: none;">
                                    <a href="{{ route('projects.show', $project) }}" role="menuitem"
                                       class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-[#EEF3FC] hover:text-[#0038A8]">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                                        </svg>
                                        <span>Open Roster</span>
                                    </a>

                                    <button type="button" role="menuitem"
                                            data-preview-url="{{ route('projects.file-preview', $project) }}"
                                            data-project-name="{{ $project->name }}"
                                            @click="closeRowMenu(); openProjectFile($el.dataset.previewUrl, $el.dataset.projectName)"
                                            class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-[#EEF3FC] hover:text-[#0038A8] cursor-pointer">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        </svg>
                                        <span>View File</span>
                                    </button>

                                    @hasanyrole('Admin|Encoder')
                                    <a href="{{ route('projects.edit', $project) }}" role="menuitem"
                                       class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-100 hover:text-slate-900">
                                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125"/>
                                        </svg>
                                        <span>Edit Project</span>
                                    </a>

                                    <div class="my-1 border-t border-border"></div>

                                    <form method="POST" action="{{ route('projects.destroy', $project) }}"
                                          data-confirm="Delete project &quot;{{ $project->name }}&quot;? Enrolled beneficiaries will remain in the database as unassigned."
                                          data-confirm-title="Delete Project"
                                          data-confirm-btn="Yes, Delete Project"
                                          data-confirm-variant="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" role="menuitem"
                                                class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-[#CE1126] transition hover:bg-[#FDF1F2] cursor-pointer">
                                            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/>
                                            </svg>
                                            <span>Delete Project</span>
                                        </button>
                                    </form>
                                    @endhasanyrole
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-14 text-center text-slate-500">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <svg class="h-8 w-8 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12.75M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/>
                                    </svg>
                                    <p class="text-xs font-medium text-slate-600">No program projects found matching your filter criteria.</p>
                                    @hasanyrole('Admin|Encoder')
                                    <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                                        <a href="{{ route('projects.create', ['program' => $selected?->code ?? 'TUPAD']) }}"
                                           class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#0038A8] px-3 text-xs font-semibold text-white hover:bg-[#00297A] transition">
                                            Create First Project
                                        </a>
                                        <a href="{{ route('import.index') }}"
                                           class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-border bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition">
                                            Import Excel Masterlist
                                        </a>
                                    </div>
                                    @endhasanyrole
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Unified shadcn/ui Pagination Footer --}}
        <x-table-pagination :paginator="$projects" label="projects" class="rounded-b-xl" />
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
