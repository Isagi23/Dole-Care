@extends('layouts.app')
@section('title', 'System Settings')
@section('page-title', 'System Settings & Engine Configuration')
@section('page-subtitle', 'Configure system identity, duplicate detection parameters, import defaults, and program rules')

@section('content')
<div class="max-w-4xl mx-auto" x-data="{
    exactDob: {{ $settings['enable_exact_dob_check'] == '1' ? 'true' : 'false' }},
    govId: {{ $settings['enable_gov_id_check'] == '1' ? 'true' : 'false' }}
}">
    <form action="{{ route('settings.update') }}" method="POST" class="space-y-6">
        @csrf

        {{-- 1. Agency & System Identity --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-3 mb-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-100 text-blue-800 font-bold shadow-2xs">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5m0 0h4m-4 0V11m0 0V5"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Agency &amp; Portal Identity</h3>
                    <p class="text-xs text-slate-500 font-semibold">Official organizational branding and title displayed across the system</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-700">Agency / Office Title *</label>
                    <input type="text" name="agency_name" value="{{ old('agency_name', $settings['agency_name']) }}" required
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-700">System Brand Title *</label>
                    <input type="text" name="system_title" value="{{ old('system_title', $settings['system_title']) }}" required
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                </div>
            </div>
        </div>

        {{-- 2. Duplicate Detection Engine Config --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-3 mb-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-100 text-amber-800 font-bold shadow-2xs">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Duplicate Engine Parameters</h3>
                    <p class="text-xs text-slate-500 font-semibold">Fine-tune matching sensitivity score and cross-check validation rules</p>
                </div>
            </div>

            <div class="space-y-5">
                <div>
                    <div class="flex justify-between items-center mb-2">
                        <label class="text-xs font-bold uppercase tracking-wider text-slate-700">Minimum Duplicate Sensitivity Score (%) *</label>
                        <span class="text-xs font-extrabold text-amber-900 bg-amber-50 border border-amber-300 px-2.5 py-1 rounded-lg" id="threshold-val">{{ $settings['duplicate_threshold'] }}% Match</span>
                    </div>
                    <input type="range" name="duplicate_threshold" min="50" max="100" step="5" value="{{ old('duplicate_threshold', $settings['duplicate_threshold']) }}"
                           oninput="document.getElementById('threshold-val').textContent = this.value + '% Match'"
                           class="w-full accent-blue-800 cursor-pointer h-2 bg-slate-200 rounded-lg">
                    
                    {{-- Guidance scale ticks --}}
                    <div class="mt-2 flex items-center justify-between text-[10px] font-bold text-slate-400 select-none">
                        <span>50% (Permissive)</span>
                        <span class="text-blue-800 font-extrabold">70% (DOLE Recommended)</span>
                        <span>85% (Strict)</span>
                        <span>100% (Exact Only)</span>
                    </div>
                    <p class="mt-2 text-[11px] font-semibold text-slate-500">Flags any potential duplicate whose similarity calculation equals or exceeds this score percentage.</p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 pt-2">
                    <label class="flex items-center gap-3 rounded-xl border p-3.5 transition cursor-pointer"
                           :class="exactDob ? 'border-blue-500 bg-blue-50/40 ring-1 ring-blue-500/20' : 'border-slate-200 hover:bg-slate-50'">
                        <input type="checkbox" name="enable_exact_dob_check" value="1" x-model="exactDob"
                               class="rounded border-slate-300 text-blue-800 focus:ring-blue-500/20 cursor-pointer">
                        <div>
                            <span class="block text-xs font-extrabold text-slate-900">Cross-Check Name + Exact DOB</span>
                            <span class="block text-[11px] font-semibold text-slate-500 mt-0.5">Auto-flag matching full names sharing identical Date of Birth</span>
                        </div>
                    </label>

                    <label class="flex items-center gap-3 rounded-xl border p-3.5 transition cursor-pointer"
                           :class="govId ? 'border-blue-500 bg-blue-50/40 ring-1 ring-blue-500/20' : 'border-slate-200 hover:bg-slate-50'">
                        <input type="checkbox" name="enable_gov_id_check" value="1" x-model="govId"
                               class="rounded border-slate-300 text-blue-800 focus:ring-blue-500/20 cursor-pointer">
                        <div>
                            <span class="block text-xs font-extrabold text-slate-900">Strict Government ID Check</span>
                            <span class="block text-[11px] font-semibold text-slate-500 mt-0.5">Auto-flag matching Government ID numbers across programs</span>
                        </div>
                    </label>
                </div>
            </div>
        </div>

        {{-- 3. Import & Program Rules --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-3 mb-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-100 text-emerald-800 font-bold shadow-2xs">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Program Rules &amp; Import Defaults</h3>
                    <p class="text-xs text-slate-500 font-semibold">Default Excel masterlist starting row and implementation constraints</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-700">Active Fiscal Year *</label>
                    <input type="number" name="current_fiscal_year" value="{{ old('current_fiscal_year', $settings['current_fiscal_year']) }}" required min="2020" max="2035"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-700">Default Excel Start Row *</label>
                    <input type="number" name="default_import_start_row" value="{{ old('default_import_start_row', $settings['default_import_start_row']) }}" required min="1"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                    <p class="mt-1 text-[11px] font-semibold text-slate-500">Row 16 for DOLE Annex D templates</p>
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-700">TUPAD Max Work Days *</label>
                    <input type="number" name="tupad_max_days" value="{{ old('tupad_max_days', $settings['tupad_max_days']) }}" required min="1" max="30"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                </div>

                <div class="md:col-span-3">
                    <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-700">Fast Bulk Import Threshold (rows) *</label>
                    <input type="number" name="bulk_import_threshold" value="{{ old('bulk_import_threshold', $settings['bulk_import_threshold']) }}" required min="0" max="100000"
                           class="w-full max-w-xs rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                    <p class="mt-1 text-[11px] font-semibold text-slate-500">Imports with at least this many rows insert in one fast batch and run the duplicate engine once at the end instead of per row. Set to <span class="font-bold">0</span> to always use the per-row path.</p>
                </div>
            </div>
        </div>

        {{-- 4. Audit & System Maintenance --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs">
            <div class="flex items-center gap-3 border-b border-slate-100 pb-3 mb-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-purple-100 text-purple-800 font-bold shadow-2xs">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Audit Trail &amp; Data Maintenance</h3>
                    <p class="text-xs text-slate-500 font-semibold">Logging policy and data retention duration</p>
                </div>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-700">Audit Log Retention (Days) *</label>
                <input type="number" name="audit_log_retention_days" value="{{ old('audit_log_retention_days', $settings['audit_log_retention_days']) }}" required min="30" max="3650"
                       class="w-full max-w-xs rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                <p class="mt-1 text-[11px] font-semibold text-slate-500">System automatically archives system activity logs older than specified days.</p>
            </div>
        </div>

        {{-- Save Action Bar --}}
        <div class="flex items-center justify-between rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs">
            <span class="text-xs font-bold text-slate-500">Ensure configuration accuracy before applying system-wide changes.</span>
            <button type="submit" class="rounded-xl bg-blue-800 hover:bg-blue-900 px-6 py-2.5 text-xs sm:text-sm font-extrabold text-white shadow-sm transition cursor-pointer flex items-center gap-2">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                <span>Save System Settings</span>
            </button>
        </div>
    </form>

    {{-- 5. Yearly Compressed Archives (.json.gz) & Database Sustainability --}}
    <div class="mt-6 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs space-y-5">
        <div class="flex flex-col gap-2 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-100 text-emerald-800 font-bold shadow-2xs">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Yearly Compressed Archives &amp; Database Sustainability</h3>
                    <p class="text-xs text-slate-500 font-semibold">Generate compact gzipped archives (~85–90% size reduction per year) and prune bulky import error logs safely</p>
                </div>
            </div>
            <form action="{{ route('archives.prune-logs') }}" method="POST"
                  data-confirm="Prune bulky row-level error payloads from import logs prior to {{ $settings['current_fiscal_year'] }}? All beneficiary records and history remain completely intact."
                  data-confirm-title="Prune Old Import Logs"
                  data-confirm-btn="Yes, Prune Logs">
                @csrf
                <input type="hidden" name="before_year" value="{{ $settings['current_fiscal_year'] }}">
                <button type="submit" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition cursor-pointer">
                    Prune Old Import Logs (&lt; {{ $settings['current_fiscal_year'] }})
                </button>
            </form>
        </div>

        {{-- Generate Archive Per Year --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3">
            @forelse($yearSummaries as $summary)
                <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                    <div>
                        <p class="text-sm font-extrabold text-slate-900 tabular-nums">CY {{ $summary['year'] }}</p>
                        <p class="text-[11px] font-semibold text-slate-500 tabular-nums">{{ number_format($summary['total']) }} enrollments</p>
                    </div>
                    <form action="{{ route('archives.yearly.create') }}" method="POST">
                        @csrf
                        <input type="hidden" name="year" value="{{ $summary['year'] }}">
                        <button type="submit" class="rounded-lg bg-emerald-700 px-3 py-1.5 text-[11px] font-extrabold text-white hover:bg-emerald-800 transition cursor-pointer">
                            Compress (.gz)
                        </button>
                    </form>
                </div>
            @empty
                <p class="text-xs text-slate-500 sm:col-span-3">No yearly enrollments available to archive yet.</p>
            @endforelse
        </div>

        {{-- Existing Compressed Archives --}}
        @if($archives->isNotEmpty())
            <div class="border-t border-slate-100 pt-4">
                <h4 class="mb-2.5 text-xs font-extrabold uppercase tracking-wider text-slate-600">Stored Compressed Archives</h4>
                <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 overflow-hidden">
                    @foreach($archives as $archive)
                        <div class="flex items-center justify-between bg-white px-4 py-2.5 text-xs">
                            <div class="min-w-0">
                                <p class="font-bold text-slate-900 truncate">{{ $archive['filename'] }}</p>
                                <p class="text-[11px] text-slate-500 tabular-nums">{{ $archive['size_human'] }} &middot; Created {{ $archive['modified_at'] }}</p>
                            </div>
                            <a href="{{ route('archives.yearly.download', $archive['filename']) }}"
                               class="shrink-0 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-[11px] font-extrabold text-blue-800 hover:bg-blue-100 transition">
                                Download
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- 6. Full Offline Database Backup (.sql.gz) --}}
    <div class="mt-6 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs space-y-4">
        <div class="flex flex-col gap-3 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-100 text-blue-800 font-bold shadow-2xs">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Full Database Backup (.sql.gz)</h3>
                    <p class="text-xs text-slate-500 font-semibold">Create a complete offline backup of all tables (beneficiaries, projects, users, roles, audit logs) for USB or external drive storage</p>
                </div>
            </div>
            <form action="{{ route('backups.database.create') }}" method="POST">
                @csrf
                <button type="submit" class="rounded-xl bg-blue-800 hover:bg-blue-900 px-4 py-2 text-xs font-extrabold text-white shadow-xs transition cursor-pointer whitespace-nowrap">
                    Create Full Backup Now
                </button>
            </form>
        </div>

        @if(($dbBackups ?? collect())->isNotEmpty())
            <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 overflow-hidden">
                @foreach($dbBackups as $backup)
                    <div class="flex items-center justify-between bg-white px-4 py-2.5 text-xs">
                        <div class="min-w-0">
                            <p class="font-bold font-mono text-slate-900 truncate">{{ $backup['filename'] }}</p>
                            <p class="text-[11px] text-slate-500 tabular-nums">{{ $backup['size_human'] }} &middot; Created {{ $backup['modified_at'] }}</p>
                        </div>
                        <a href="{{ route('backups.database.download', $backup['filename']) }}"
                           class="shrink-0 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-[11px] font-extrabold text-blue-800 hover:bg-blue-100 transition">
                            Download (.sql.gz)
                        </a>
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-xs text-slate-500">No full database backups stored yet. Click <strong>Create Full Backup Now</strong> before major imports or deployments.</p>
        @endif
    </div>
</div>
@endsection
