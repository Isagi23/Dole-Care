@extends('layouts.app')
@section('title', 'Create New Project')
@section('page-title', 'Create New Project')
@section('page-subtitle', 'Establish a new DOLE program project and optionally import its beneficiary masterlist in one step')

@section('content')
@php
    $programCodesById = $programs->mapWithKeys(fn ($p) => [(string) $p->id => $p->code])->all();
@endphp
<div class="mb-5">
    <a href="{{ route('projects.index') }}" class="inline-flex items-center gap-2 text-xs font-bold text-blue-800 hover:text-blue-900 transition">
        &larr; Back to Projects Directory
    </a>
</div>

<div class="mx-auto max-w-3xl">
    <form method="POST" action="{{ route('projects.store') }}" enctype="multipart/form-data" class="gov-card p-6 sm:p-8"
          x-data="projectCreateForm({
              initialProgramId: @js((string) old('program_id', $selectedProgramId ?? $programs->first()?->id)),
              programCodesById: @js($programCodesById),
              initialName: @js(old('name', '')),
              initialImplementationType: @js(old('implementation_type', '')),
              initialMunicipality: @js(old('municipality', '')),
              initialTargetBeneficiaries: @js((string) old('target_beneficiaries', '')),
              initialYear: @js((string) old('year', date('Y'))),
              initialStartDate: @js(old('start_date', '')),
              initialEndDate: @js(old('end_date', '')),
              initialImplementationDays: @js((string) old('implementation_days', '')),
              previewUrl: @js(route('import.preview-rows')),
              csrfToken: @js(csrf_token()),
          })"
          @submit="onFormSubmit($event)">
        @csrf

        {{-- Form Header --}}
        <div class="mb-6 flex items-center gap-3 border-b border-slate-200 pb-4">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-blue-800 text-white shadow-xs font-black text-base">
                +
            </div>
            <div>
                <h3 class="text-base font-black text-slate-900 tracking-tight">Project Identification &amp; Setup</h3>
                <p class="text-xs font-medium text-slate-500">All fields marked with an asterisk (*) are required by DOLE record guidelines</p>
            </div>
        </div>

        @if(session('error'))
            <div class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs font-semibold text-rose-800 flex items-start gap-3">
                <svg class="h-5 w-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>{{ session('error') }}</div>
            </div>
        @endif

        @if($errors->any())
            <div class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs font-semibold text-rose-800 flex items-start gap-3">
                <svg class="h-5 w-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p class="font-bold">Please correct the following errors:</p>
                    <ul class="list-disc pl-4 mt-1 space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        {{-- Program Selection --}}
        @if(\App\Models\Program::isTupadOnly())
            <input type="hidden" name="program_id" value="{{ $programs->first()?->id }}">
            <div class="mb-5 flex items-center justify-between rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-blue-800">Active Program</p>
                    <p class="text-sm font-black text-blue-950">TUPAD &mdash; {{ $programs->first()?->name }}</p>
                </div>
                <span class="rounded-lg bg-blue-700 px-2.5 py-1 text-xs font-extrabold text-white">TUPAD</span>
            </div>
        @else
        <div class="mb-6">
            <label class="mb-2 block text-xs font-extrabold uppercase tracking-wider text-slate-700">
                1. Target Program *
            </label>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach($programs as $prog)
                    @php
                        $activeClasses = match($prog->code) {
                            'TUPAD' => 'border-blue-700 bg-blue-50/90 text-blue-900 ring-2 ring-blue-500/20 shadow-xs',
                            'SPES' => 'border-emerald-600 bg-emerald-50/90 text-emerald-900 ring-2 ring-emerald-500/20 shadow-xs',
                            'DILP' => 'border-amber-600 bg-amber-50/90 text-amber-900 ring-2 ring-amber-500/20 shadow-xs',
                            'GIP' => 'border-purple-700 bg-purple-50/90 text-purple-900 ring-2 ring-purple-500/20 shadow-xs',
                            default => 'border-blue-700 bg-blue-50 text-blue-900',
                        };
                    @endphp
                    <label class="relative flex cursor-pointer flex-col rounded-xl border-2 p-3.5 transition-all text-center select-none"
                           :class="selectedProgId == '{{ $prog->id }}' ? '{{ $activeClasses }}' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50 text-slate-700'">
                        <input type="radio" name="program_id" value="{{ $prog->id }}" x-model="selectedProgId" @change="onProgramChanged()" required class="sr-only">
                        <span class="text-base font-black tracking-tight block">{{ $prog->code }}</span>
                        <span class="text-[10px] font-semibold text-slate-500 line-clamp-1 mt-0.5">{{ $prog->name }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        @endif

        {{-- Project Name & Type of Implementation --}}
        <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <label class="block text-xs font-bold text-slate-700">
                        Project / Implementation Name *
                    </label>
                    <span x-show="autoFilledFromFilename" style="display: none;"
                          class="rounded border border-blue-200 bg-blue-50 px-1.5 py-0.5 text-[10px] font-bold text-blue-700">
                        Auto-filled from Excel
                    </span>
                </div>
                <input type="text" name="name" x-model="projectName" @input="userEditedName = true; autoFilledFromFilename = false" required maxlength="200"
                       placeholder="e.g. TUPAD Valencia Batch 1"
                       class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800">
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700">
                    Type of Implementation *
                </label>
                <select name="implementation_type" x-model="implementationType" required
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-semibold text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800 cursor-pointer">
                    <option value="">&mdash; Select Implementation Type &mdash;</option>
                    @foreach($implementationTypes as $type)
                        <option value="{{ $type }}" @selected(old('implementation_type') === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Conditional ACP / Third-Party Partner Name --}}
        <div x-show="implementationType === '{{ \App\Http\Controllers\ProjectController::ACP_IMPLEMENTATION_TYPE }}'"
             x-transition
             style="display: none;"
             class="mb-5 rounded-xl border border-blue-200 bg-blue-50/50 p-4">
            <label for="acp-partner-name" class="mb-1.5 block text-xs font-bold text-blue-950">
                ACP / Co-Partner / Third-Party Name *
            </label>
            <input type="text" id="acp-partner-name" name="acp_partner_name" value="{{ old('acp_partner_name') }}" maxlength="200"
                   :required="implementationType === '{{ \App\Http\Controllers\ProjectController::ACP_IMPLEMENTATION_TYPE }}'"
                   placeholder="e.g. LGU Malaybalay City, Barangay Sumpong, or Accredited Co-Partner Organization"
                   class="w-full rounded-xl border border-blue-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800">
            <p class="mt-1.5 text-[11px] font-medium text-blue-800/80">
                Specify the name of the Accredited Co-Partner (LGU, Barangay, NGO, or third-party implementer).
            </p>
        </div>

        {{-- Municipality, Target Beneficiaries & Year Grid --}}
        <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700">
                    Location / Municipality *
                </label>
                <select name="municipality" x-model="municipality" x-ref="municipalitySelect" required
                        class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800">
                    <option value="">&mdash; Select Municipality &mdash;</option>
                    @foreach($municipalities as $mun)
                        <option value="{{ $mun }}" @selected(old('municipality') === $mun)>{{ $mun }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700">
                    Target Beneficiaries *
                </label>
                <input type="number" name="target_beneficiaries" x-model="targetBeneficiaries" min="1" max="100000" required
                       placeholder="e.g. 500"
                       class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-900 tabular-nums placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800">
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700">
                    Implementation Year (CY) *
                </label>
                <input type="number" name="year" x-model="year" min="2000" max="2100" required
                       class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-900 tabular-nums focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800">
            </div>
        </div>

        {{-- Dates & Days of Implementation Grid --}}
        <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700">
                    Date of Implementation (Start) *
                </label>
                <input type="date" name="start_date" x-model="startDate" @change="syncDaysFromDates()" required
                       class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-medium text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800">
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700">
                    End Date *
                </label>
                <input type="date" name="end_date" x-model="endDate" @change="syncDaysFromDates()" required
                       class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-medium text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800">
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-bold text-slate-700">
                    Days of Implementation *
                </label>
                <input type="number" name="implementation_days" x-model="implementationDays"
                       @input="daysManuallyEdited = implementationDays !== ''"
                       min="1" max="365" required placeholder="e.g. 10"
                       class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-900 tabular-nums placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-1 focus:ring-blue-800">
            </div>
        </div>

        {{-- Project Description / Notes --}}
        <div class="mb-5">
            <label class="mb-1.5 block text-xs font-extrabold uppercase tracking-wider text-slate-700">
                Project Scope &amp; Details
            </label>
            <textarea name="description" rows="2"
                      placeholder="Brief description of work scope, project objectives, or budget allocation notes..."
                      class="w-full rounded-xl border border-slate-300 bg-slate-50/50 p-3.5 text-xs font-medium text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:bg-white focus:outline-none focus:ring-1 focus:ring-blue-800">{{ old('description') }}</textarea>
        </div>

        {{-- Import Beneficiary Masterlist (Excel / CSV) --}}
        <div class="mb-6 rounded-2xl border border-slate-200 bg-slate-50/70 p-4 sm:p-5 space-y-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-800 flex items-center gap-1.5">
                        <svg class="h-4 w-4 text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                        </svg>
                        <span>Import Beneficiary Masterlist (Excel / CSV)</span>
                        <span class="rounded bg-slate-200/80 px-1.5 py-0.5 text-[10px] font-semibold normal-case text-slate-600">Optional</span>
                    </h4>
                    <p class="mt-0.5 text-[11px] font-medium text-slate-500">
                        Attach an official DOLE TUPAD Annex D file to enroll beneficiaries into this project right away.
                    </p>
                </div>
                <a href="{{ route('import.template') }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-[11px] font-bold text-emerald-800 hover:bg-emerald-100 transition">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                    </svg>
                    <span>Download TUPAD Template (.xlsx)</span>
                </a>
            </div>

            {{-- File Dropzone --}}
            <div @dragover.prevent="isDragging = true"
                 @dragleave.prevent="isDragging = false"
                 @drop.prevent="onFileDropped($event)"
                 :class="isDragging ? 'border-blue-600 bg-blue-50/80 ring-2 ring-blue-200' : 'border-slate-300 bg-white'"
                 class="rounded-xl border border-dashed p-3 transition">
                <input type="file" name="file" id="project-import-file" x-ref="fileInput" accept=".xlsx,.xls,.csv" class="sr-only" tabindex="-1">
                <input type="file" x-ref="pickerInput" accept=".xlsx,.xls,.csv" @change="onPickerChanged($event)" class="hidden">

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3 min-w-0">
                        <button type="button" @click="$refs.pickerInput.click()"
                                class="shrink-0 rounded-lg bg-blue-700 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-blue-800 transition cursor-pointer">
                            Choose Excel File
                        </button>
                        <span class="text-xs font-semibold text-slate-700 truncate"
                              x-text="selectedFile ? selectedFile.name : 'No file chosen (.xlsx, .xls, .csv)'"></span>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" x-show="selectedFile && !isScanning && hasViewableFile" style="display: none;" @click="openFileViewer()"
                                class="inline-flex items-center gap-1 rounded-md border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-extrabold text-blue-800 hover:bg-blue-100 transition cursor-pointer">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.25">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span>View File</span>
                        </button>
                        <button type="button" x-show="selectedFile" style="display: none;" @click="clearSelectedFile()"
                                class="rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-rose-50 hover:border-rose-200 hover:text-rose-700 transition cursor-pointer">
                            Remove
                        </button>
                    </div>
                </div>
                <p class="mt-1.5 text-[10px] font-medium text-slate-400">
                    Drag &amp; drop an official TUPAD Annex D Excel/CSV file here, or leave empty to create the project without beneficiaries first.
                </p>
            </div>

            {{-- Scanning Spinner --}}
            <div x-show="isScanning" x-transition style="display: none;"
                 class="flex items-center gap-2.5 rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-2.5 text-xs font-bold text-blue-800">
                <svg class="h-4 w-4 animate-spin text-blue-700 shrink-0" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>Verifying TUPAD Annex D format, headers, and row content...</span>
            </div>

            {{-- Invalid Format or Content Alert --}}
            <div x-show="!isScanning && previewData !== null && (previewData.format_valid === false || previewData.content_valid === false)"
                 x-transition style="display: none;"
                 class="rounded-xl border border-rose-300 bg-rose-50 p-3.5 space-y-2.5">
                <div class="flex items-start gap-2.5">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-rose-600 text-white mt-0.5 text-[11px] font-bold">&#10005;</span>
                    <div class="space-y-1">
                        <p class="text-xs font-extrabold text-rose-950"
                           x-text="previewData?.format_valid === false ? 'Invalid TUPAD Annex D Format — Upload Blocked' : 'Invalid Beneficiary Content — Upload Blocked'"></p>
                        <p class="text-[11px] font-medium leading-relaxed text-rose-900" x-text="previewData?.message"></p>
                    </div>
                </div>

                <template x-if="(previewData?.missing_fields || []).length > 0">
                    <div class="rounded-lg border border-rose-200 bg-white p-2.5 space-y-1.5">
                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-800">Missing Required Annex D Columns:</p>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="field in (previewData?.missing_fields || [])" :key="field">
                                <span class="inline-flex items-center gap-1 rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-[10px] font-extrabold text-rose-800">
                                    <span>&#10005;</span>
                                    <span x-text="field"></span>
                                </span>
                            </template>
                        </div>
                    </div>
                </template>

                <template x-if="(previewData?.content_issues || []).length > 0">
                    <div class="rounded-lg border border-rose-200 bg-white p-2.5 space-y-1">
                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-800">Detected Row Content Issues:</p>
                        <ul class="space-y-1 text-[11px] text-rose-900">
                            <template x-for="issue in (previewData?.content_issues || []).slice(0, 5)" :key="issue.row + '-' + issue.reason">
                                <li class="leading-snug">
                                    <span class="font-bold" x-text="'Row ' + issue.row + ' (' + issue.name + '):'"></span>
                                    <span x-text="issue.reason"></span>
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>

                <div class="flex items-center justify-end pt-1">
                    <button type="button" @click="clearSelectedFile()"
                            class="rounded-lg border border-rose-300 bg-white px-3 py-1 text-[11px] font-bold text-rose-800 hover:bg-rose-100 transition cursor-pointer">
                        Remove File &amp; Choose Another
                    </button>
                </div>
            </div>

            {{-- Valid Verified Preview Box --}}
            <div x-show="!isScanning && previewData !== null && previewData.format_valid !== false && previewData.content_valid !== false && !previewData.duplicate_file && previewData.success"
                 x-transition style="display: none;"
                 class="rounded-xl border border-emerald-300 bg-emerald-50/80 p-3.5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-200/80 pb-2">
                    <div class="flex items-center gap-2">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-white">
                            <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/>
                            </svg>
                        </span>
                        <span class="text-xs font-extrabold text-emerald-950">Official TUPAD Annex D Format &amp; Content Verified</span>
                    </div>
                    <span class="rounded-full bg-emerald-100 border border-emerald-300 px-2.5 py-0.5 text-[10px] font-extrabold text-emerald-900 tabular-nums"
                          x-text="(previewData?.valid_rows > 0) ? (previewData.valid_rows + ' Valid Beneficiaries') : ((previewData?.total_rows_found > 0) ? (previewData.total_rows_found + ' Beneficiaries Found') : 'Rows Ready')"></span>
                </div>

                {{-- Sample First 3 Rows --}}
                <template x-if="(previewData?.sample_rows || []).length > 0">
                    <div class="rounded-lg bg-white p-2.5 border border-emerald-200/80 space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Content Preview (First 3 Rows Read):</p>
                            <button type="button" @click="openFileViewer()"
                                    class="text-[10px] font-extrabold text-blue-700 hover:text-blue-900 hover:underline cursor-pointer">
                                View Full File &rarr;
                            </button>
                        </div>
                        <template x-for="sample in (previewData?.sample_rows || [])" :key="sample.row">
                            <div class="flex flex-wrap items-center justify-between gap-1 rounded-md bg-slate-50 px-2 py-1 text-[10px] text-slate-700">
                                <span class="font-semibold text-slate-900" x-text="'#' + sample.row + ' ' + sample.full_name"></span>
                                <span class="tabular-nums text-slate-500" x-text="sample.birthdate + ' · ' + sample.sex + ' · ' + sample.civil_status + ' · ' + sample.location"></span>
                            </div>
                        </template>
                    </div>
                </template>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-[11px] font-bold text-slate-700">Start Row</label>
                        <input type="number" name="start_row" x-model="startRow" min="1"
                               class="h-9 w-full rounded-lg border border-slate-300 bg-white px-3 text-xs font-bold text-slate-900 tabular-nums focus:border-emerald-600 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-bold text-slate-700">End Row <span class="text-slate-400 font-normal">(optional)</span></label>
                        <input type="number" name="end_row" x-model="endRow" min="1" placeholder="Auto (End of Sheet)"
                               class="h-9 w-full rounded-lg border border-slate-300 bg-white px-3 text-xs font-bold text-slate-900 tabular-nums focus:border-emerald-600 focus:outline-none">
                    </div>
                </div>

                @if(($bulkThreshold ?? 600) > 0)
                <div x-show="(previewData?.total_rows_found || 0) >= {{ (int) ($bulkThreshold ?? 600) }}"
                     class="rounded-lg border border-amber-300 bg-amber-50 p-2 text-[11px] font-semibold text-amber-900">
                    Large file (&ge; {{ number_format((int) ($bulkThreshold ?? 600)) }} rows): fast bulk mode inserts rows in batch and runs duplicate detection at the end.
                </div>
                @endif
            </div>

            {{-- Strictly Blocked Duplicate File Alert --}}
            <div x-show="!isScanning && previewData?.duplicate_file" x-transition style="display: none;"
                 class="rounded-xl border border-rose-300 bg-rose-50 p-3.5 space-y-2.5">
                <div class="flex items-start gap-2.5">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-rose-600 text-white mt-0.5 text-[11px] font-bold">&#10005;</span>
                    <div class="text-xs text-rose-950">
                        <p class="font-black">Upload Blocked &mdash; File Already Imported</p>
                        <p class="mt-0.5 text-[11px] font-medium leading-relaxed text-rose-900">
                            This file matches <strong x-text="previewData?.duplicate_file?.filename"></strong>
                            (detected by <strong x-text="previewData?.duplicate_file?.match_reason"></strong>), which was already imported on
                            <strong x-text="previewData?.duplicate_file?.uploaded_at"></strong>
                            by <strong x-text="previewData?.duplicate_file?.uploaded_by"></strong>.
                            Re-importing an already uploaded file is not allowed.
                        </p>
                    </div>
                </div>
                <div class="flex items-center justify-end pt-1">
                    <button type="button" @click="clearSelectedFile()"
                            class="rounded-lg border border-rose-300 bg-white px-3 py-1 text-[11px] font-bold text-rose-800 hover:bg-rose-100 transition cursor-pointer">
                        Remove File &amp; Choose Another
                    </button>
                </div>
            </div>
        </div>

        {{-- Action Buttons --}}
        <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-5">
            <a href="{{ route('projects.index') }}"
               class="rounded-xl border border-slate-300 bg-white px-4.5 py-2.5 text-xs font-extrabold text-slate-700 hover:bg-slate-100 transition">
                Cancel
            </a>
            <button type="submit"
                    :disabled="!canSubmit || isSubmitting"
                    class="rounded-xl bg-blue-800 px-6 py-2.5 text-xs font-extrabold text-white shadow-md hover:bg-blue-900 focus:ring-2 focus:ring-blue-800/20 transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                <span x-text="submitLabel"></span>
            </button>
        </div>

        @include('import.partials.file-viewer-modal')
    </form>
</div>

@push('scripts')
<script>
    function projectCreateForm(config = {}) {
        return {
            selectedProgId: config.initialProgramId || '',
            programCodesById: config.programCodesById || {},
            projectName: config.initialName || '',
            userEditedName: Boolean(config.initialName),
            autoFilledFromFilename: false,
            implementationType: config.initialImplementationType || '',
            municipality: config.initialMunicipality || '',
            targetBeneficiaries: config.initialTargetBeneficiaries || '',
            year: config.initialYear || '',
            startDate: config.initialStartDate || '',
            endDate: config.initialEndDate || '',
            implementationDays: config.initialImplementationDays || '',
            daysManuallyEdited: Boolean(config.initialImplementationDays),

            selectedFile: null,
            isDragging: false,
            isScanning: false,
            isSubmitting: false,
            previewData: null,
            startRow: '',
            endRow: '',
            allowDuplicateFile: false,
            showFileViewer: false,
            viewerSearch: '',
            viewerFilter: 'all',
            viewerPage: 1,
            viewerPerPage: 50,

            get activeProgramCode() {
                return this.programCodesById[String(this.selectedProgId)] || 'TUPAD';
            },

            get hasViewableFile() {
                return Boolean(
                    this.previewData && (
                        (this.previewData.preview_rows || []).length > 0 ||
                        (this.previewData.raw_sheet?.rows || []).length > 0
                    )
                );
            },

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

            openFileViewer() {
                this.viewerSearch = '';
                this.viewerFilter = 'all';
                this.viewerPage = 1;
                this.showFileViewer = true;
            },

            get canSubmit() {
                if (!this.selectedFile) return true;
                if (this.isScanning) return false;
                if (this.previewData && (this.previewData.format_valid === false || this.previewData.content_valid === false)) return false;
                if (this.previewData && this.previewData.duplicate_file) return false;
                return true;
            },

            get submitLabel() {
                if (this.isSubmitting) {
                    return this.selectedFile ? 'Creating Project & Importing...' : 'Creating Project...';
                }
                return this.selectedFile ? 'Create Project & Import Beneficiaries' : 'Save & Create Project';
            },

            syncDaysFromDates() {
                if (this.daysManuallyEdited || !this.startDate || !this.endDate) return;
                const start = new Date(this.startDate + 'T00:00:00');
                const end = new Date(this.endDate + 'T00:00:00');
                const diff = Math.round((end - start) / 86400000);
                if (diff >= 0 && diff < 365) {
                    this.implementationDays = String(diff + 1);
                }
            },

            onProgramChanged() {
                if (this.selectedFile) {
                    this.previewFile(this.selectedFile);
                }
            },

            onPickerChanged(event) {
                const file = event.target.files?.[0];
                event.target.value = '';
                if (!file) return;
                this.assignFile(file);
            },

            onFileDropped(event) {
                this.isDragging = false;
                const file = event.dataTransfer?.files?.[0];
                if (!file) return;
                this.assignFile(file);
            },

            assignFile(file) {
                if (this.$refs.fileInput) {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    this.$refs.fileInput.files = dt.files;
                }
                this.selectedFile = file;
                this.allowDuplicateFile = false;

                if (!this.userEditedName && !this.projectName.trim()) {
                    const cleanName = file.name.replace(/\.[^/.]+$/, '').replace(/[_]+/g, ' ').trim();
                    if (cleanName) {
                        this.projectName = cleanName;
                        this.autoFilledFromFilename = true;
                    }
                }

                this.previewFile(file);
            },

            clearSelectedFile() {
                this.selectedFile = null;
                this.previewData = null;
                this.startRow = '';
                this.endRow = '';
                this.allowDuplicateFile = false;
                if (this.$refs.fileInput) this.$refs.fileInput.value = '';
                if (this.$refs.pickerInput) this.$refs.pickerInput.value = '';
            },

            async previewFile(file) {
                this.isScanning = true;
                this.previewData = null;

                const formData = new FormData();
                formData.append('file', file);
                formData.append('program_code', this.activeProgramCode);

                try {
                    const response = await fetch(config.previewUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': config.csrfToken,
                            'Accept': 'application/json',
                        },
                        body: formData,
                    });

                    const data = await response.json();
                    this.previewData = data;

                    if (data.success && data.format_valid !== false && data.content_valid !== false) {
                        this.startRow = data.detected_start_row || '';
                        this.endRow = data.detected_end_row || '';

                        if (!this.targetBeneficiaries && data.total_rows_found > 0) {
                            this.targetBeneficiaries = String(data.total_rows_found);
                        }

                        const detectedMun = data.sheet_metadata?.municipality;
                        if (detectedMun && !this.municipality && this.$refs.municipalitySelect) {
                            const match = Array.from(this.$refs.municipalitySelect.options).find(
                                opt => opt.value.toLowerCase() === detectedMun.toLowerCase()
                            );
                            if (match) {
                                this.municipality = match.value;
                            }
                        }
                    }
                } catch (e) {
                    this.previewData = {
                        success: false,
                        format_valid: false,
                        content_valid: false,
                        message: 'Unable to scan the uploaded file. Please ensure it is a valid Excel (.xlsx, .xls) or CSV file.',
                        missing_fields: [],
                        content_issues: [],
                    };
                } finally {
                    this.isScanning = false;
                }
            },

            onFormSubmit(event) {
                if (!this.canSubmit || this.isSubmitting) {
                    event.preventDefault();
                    return;
                }
                this.isSubmitting = true;
            },
        };
    }
</script>
@endpush
@endsection
