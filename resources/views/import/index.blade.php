@extends('layouts.app')
@section('title', 'Import Data')
@section('page-title', 'Import Beneficiary Masterlists')
@section('page-subtitle', 'Upload official TUPAD Excel or CSV masterlists with strict format verification and duplicate file protection')

@section('content')
<div class="space-y-6">
    {{-- Primary Focal Point: Upload & Project Assignment Workbench --}}
    <div class="gov-card p-6" x-data="importPreviewHandler({
        projects: @js($projectOptions),
        initialChosen: '{{ $preselectedProject?->id }}',
        initialProgram: '{{ $preselectedProject?->program?->code ?? 'TUPAD' }}'
    })">
        <div class="mb-5 flex flex-col gap-3 border-b border-slate-200/80 pb-3.5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-base font-extrabold text-slate-900">Upload Masterlist &amp; Assign Project</h3>
                <p class="text-xs font-medium text-slate-500">Upload an official TUPAD Excel/CSV file with separate Last Name, First Name, Middle Name, Extension, and Birthdate columns.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('import.template') }}"
                   class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-[11px] font-extrabold text-emerald-800 hover:bg-emerald-100 transition shadow-2xs">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                    </svg>
                    <span>Download Official TUPAD Template (.xlsx)</span>
                </a>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-[11px] font-semibold text-slate-600">
                    <svg class="h-3.5 w-3.5 text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
                    </svg>
                    Strict Format Verification
                </span>
            </div>
        </div>

        <form x-ref="importForm" action="{{ route('import.store') }}" method="POST" enctype="multipart/form-data" @submit.prevent="openConfirmModal()">
            @csrf

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 items-start">
                {{-- Left Column (5 cols): Step 1 — Program, File & Strict Verification --}}
                <div class="lg:col-span-5 space-y-4">
                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                        @if(\App\Models\Program::isTupadOnly())
                            <input type="hidden" name="program_code" id="import-program" value="TUPAD">
                            <div class="sm:col-span-3 flex flex-col justify-end">
                                <div class="mb-1.5 flex items-center justify-between">
                                    <label for="import-file" class="block text-xs font-bold text-slate-700 truncate">Official TUPAD Excel / CSV File *</label>
                                    <span class="rounded-md bg-blue-100 px-2 py-0.5 text-[10px] font-extrabold text-blue-800">TUPAD Program</span>
                                </div>
                                <div @dragover.prevent="isDragging = true"
                                     @dragleave.prevent="isDragging = false"
                                     @drop.prevent="onFileDropped($event)"
                                     :class="isDragging ? 'border-blue-600 bg-blue-50/70 ring-2 ring-blue-200' : 'border-slate-300 bg-white'"
                                     class="rounded-xl border p-2.5 transition">
                                    {{-- Hidden real form input synced via DataTransfer --}}
                                    <input type="file" name="file" id="import-file" x-ref="fileInput" accept=".xlsx,.xls,.csv" required class="sr-only" tabindex="-1">
                                    {{-- Picker input reset after each pick so re-selecting the exact same file always triggers duplicate-attached detection --}}
                                    <input type="file" x-ref="pickerInput" accept=".xlsx,.xls,.csv" @change="onPickerChanged($event)" class="hidden">
                                    <div class="flex items-center gap-3">
                                        <button type="button" @click="$refs.pickerInput.click()"
                                                class="shrink-0 rounded-lg bg-blue-700 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-blue-800 transition cursor-pointer">
                                            Choose File
                                        </button>
                                        <span class="text-xs font-medium text-slate-600 truncate" x-text="selectedFile ? selectedFile.name : 'No file chosen (.xlsx, .xls, .csv)'"></span>
                                    </div>
                                    <p class="mt-1.5 text-[10px] font-medium text-slate-400">Drag &amp; drop an official TUPAD Excel/CSV file here or click Choose File.</p>
                                </div>
                            </div>
                        @else
                            <div class="sm:col-span-1 flex flex-col justify-end">
                                <label for="import-program" class="mb-1.5 block text-xs font-bold text-slate-700 truncate">Target Program *</label>
                                <select name="program_code" id="import-program" x-model="programCode" @change="onProgramOrFileChange()" required
                                        class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-900 focus:border-blue-700 focus:outline-none">
                                    @foreach(\App\Models\Program::enabledCodes() as $code)
                                        <option value="{{ $code }}">{{ $code }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="sm:col-span-2 flex flex-col justify-end">
                                <label for="import-file" class="mb-1.5 block text-xs font-bold text-slate-700 truncate">Excel / CSV Masterlist File *</label>
                                <div @dragover.prevent="isDragging = true"
                                     @dragleave.prevent="isDragging = false"
                                     @drop.prevent="onFileDropped($event)"
                                     :class="isDragging ? 'border-blue-600 bg-blue-50/70 ring-2 ring-blue-200' : 'border-slate-300 bg-white'"
                                     class="rounded-xl border p-1.5 transition">
                                    <input type="file" name="file" id="import-file" x-ref="fileInput" accept=".xlsx,.xls,.csv" required @change="onFileSelected($event)"
                                           class="w-full text-xs text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-700 file:px-3 file:py-1 file:text-xs file:font-bold file:text-white hover:file:bg-blue-800 cursor-pointer">
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- Currently Attached File Pill + View / Remove Actions --}}
                    <div x-show="selectedFile" x-transition style="display: none;"
                         class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs">
                        <div class="flex items-center gap-2 min-w-0">
                            <svg class="h-4 w-4 shrink-0 text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13"/>
                            </svg>
                            <span class="font-bold text-slate-800 truncate" x-text="selectedFile ? selectedFile.name : ''"></span>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" x-show="!isScanning && hasViewableFile" style="display: none;" @click="openFileViewer()"
                                    class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-[10px] font-extrabold text-blue-800 hover:bg-blue-100 transition cursor-pointer">
                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.25">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <span>View File</span>
                            </button>
                            <button type="button" @click="clearSelectedFile()"
                                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[10px] font-bold text-slate-600 hover:bg-rose-50 hover:border-rose-300 hover:text-rose-700 transition cursor-pointer">
                                Remove
                            </button>
                        </div>
                    </div>

                    {{-- Duplicate File Already Attached Notification (Client-Side) --}}
                    <div x-show="duplicateAttachedNotice" x-transition style="display: none;"
                         class="rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-950 flex items-start gap-2.5 shadow-2xs">
                        <svg class="h-4 w-4 shrink-0 text-amber-600 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                        </svg>
                        <div class="flex-1">
                            <p class="font-extrabold text-amber-950">File Already Attached</p>
                            <p class="mt-0.5 text-[11px] font-medium text-amber-900" x-text="duplicateAttachedNotice"></p>
                        </div>
                        <button type="button" @click="duplicateAttachedNotice = ''" class="text-amber-600 hover:text-amber-900 cursor-pointer" aria-label="Dismiss notice">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    {{-- Required TUPAD Format Policy Notice --}}
                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-[11px] text-slate-600 flex items-start gap-2">
                        <span class="mt-0.5 inline-flex shrink-0 rounded-md bg-blue-100 px-1.5 py-0.5 text-[10px] font-extrabold text-blue-800" x-text="programCode"></span>
                        <p class="leading-relaxed" x-text="programParserHint"></p>
                    </div>

                    {{-- Scanning Loading State --}}
                    <div x-show="isScanning" x-transition style="display: none;" class="rounded-xl border border-blue-200 bg-blue-50/90 p-3.5 text-xs text-blue-900 flex items-center gap-3">
                        <svg class="h-5 w-5 animate-spin text-blue-700 shrink-0" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <div>
                            <p class="font-bold text-blue-950">Validating TUPAD Annex D Format &amp; Content...</p>
                            <p class="text-[11px] text-blue-700 font-medium">Checking DOLE Annex D columns, beneficiary row content, and duplicate uploads.</p>
                        </div>
                    </div>

                    {{-- STRICT FORMAT / CONTENT ERROR BOX (Blocks Upload) --}}
                    <div x-show="!isScanning && previewData !== null && (previewData.format_valid === false || previewData.content_valid === false)" x-transition style="display: none;"
                         class="rounded-xl border border-rose-300 bg-rose-50/90 p-4 space-y-3 shadow-2xs">
                        <div class="flex items-start gap-2.5">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-rose-600 text-white mt-0.5">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </span>
                            <div>
                                <p class="text-xs font-black text-rose-950"
                                   x-text="previewData?.format_valid === false ? 'Invalid TUPAD Annex D Format — Upload Blocked' : 'Invalid File Content — Upload Blocked'"></p>
                                <p class="mt-1 text-[11px] font-semibold text-rose-900 leading-relaxed" x-text="previewData?.message"></p>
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

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <a href="{{ route('import.template') }}" class="text-[11px] font-extrabold text-blue-800 underline hover:text-blue-950">
                                Download Official TUPAD Template (.xlsx) &rarr;
                            </a>
                            <button type="button" @click="clearSelectedFile()"
                                    class="rounded-lg border border-rose-300 bg-white px-3 py-1 text-[11px] font-bold text-rose-800 hover:bg-rose-100 transition cursor-pointer">
                                Choose Another File
                            </button>
                        </div>
                    </div>

                    {{-- Auto-Detection Verification Box (Valid TUPAD Format & Content, Not Duplicate) --}}
                    <div x-show="!isScanning && previewData !== null && previewData.format_valid !== false && previewData.content_valid !== false && !previewData.duplicate_file && previewData.success" x-transition style="display: none;"
                         class="rounded-xl border border-emerald-300 bg-emerald-50/80 p-4 space-y-3">
                        <div class="flex items-center justify-between border-b border-emerald-200/80 pb-2">
                            <div class="flex items-center gap-2">
                                <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-white">
                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/>
                                    </svg>
                                </span>
                                <span class="font-extrabold text-emerald-950 text-xs">Official TUPAD Annex D Format &amp; Content Verified</span>
                            </div>
                            <span class="rounded-full bg-emerald-100 border border-emerald-300 px-2.5 py-0.5 text-[10px] font-extrabold text-emerald-900 tabular-nums"
                                  x-text="(previewData?.valid_rows > 0) ? (previewData.valid_rows + ' Valid Beneficiaries') : ((previewData?.total_rows_found > 0) ? (previewData.total_rows_found + ' Beneficiaries Found') : 'Rows Auto-Mapped')">
                            </span>
                        </div>

                        <div class="rounded-lg bg-white p-2.5 border border-emerald-200/80 text-xs space-y-2">
                            <div>
                                <p class="font-bold text-slate-900 flex items-center gap-1.5 tabular-nums">
                                    <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                                    <span>Rows <span class="text-emerald-700 font-extrabold" x-text="startRow || '1'"></span> to <span class="text-emerald-700 font-extrabold" x-text="endRow || '(End of Sheet)'"></span></span>
                                    <template x-if="previewData?.sheet_metadata?.municipality">
                                        <span class="ml-1 rounded bg-blue-50 border border-blue-200 px-1.5 py-0.5 text-[10px] font-semibold text-blue-800"
                                              x-text="previewData.sheet_metadata.municipality"></span>
                                    </template>
                                </p>
                                <p class="text-[11px] text-slate-500 font-medium mt-0.5 truncate" x-text="'File: ' + (previewData?.filename || '') + (previewData?.header_row && previewData.header_row !== '—' ? ' (Header row: ' + previewData.header_row + ')' : '')"></p>
                            </div>

                            {{-- Verified Required Columns Badges --}}
                            <template x-if="previewData?.detected_required && Object.keys(previewData.detected_required).length > 0">
                                <div class="flex flex-wrap gap-1 pt-1 border-t border-slate-100">
                                    <template x-for="[label, col] in Object.entries(previewData.detected_required)" :key="label">
                                        <span class="inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-900">
                                            <span>&#10003;</span>
                                            <span x-text="label + ' (' + col + ')'"></span>
                                        </span>
                                    </template>
                                    <template x-if="previewData?.detected_optional && Object.keys(previewData.detected_optional).length > 0">
                                        <span class="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700"
                                              x-text="'+' + Object.keys(previewData.detected_optional).length + ' Annex D Profile Columns'"></span>
                                    </template>
                                </div>
                            </template>

                            {{-- Sample Parsed Content Preview (First 3 Rows) --}}
                            <template x-if="(previewData?.sample_rows || []).length > 0">
                                <div class="pt-1.5 border-t border-slate-100 space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Content Preview (First 3 Rows Read):</p>
                                        <button type="button" @click="openFileViewer()"
                                                class="text-[10px] font-extrabold text-blue-700 hover:text-blue-900 hover:underline cursor-pointer">
                                            View Full File &rarr;
                                        </button>
                                    </div>
                                    <div class="space-y-1">
                                        <template x-for="sample in (previewData?.sample_rows || [])" :key="sample.row">
                                            <div class="flex flex-wrap items-center justify-between gap-1 rounded-md bg-slate-50 px-2 py-1 text-[10px] text-slate-700">
                                                <span class="font-semibold text-slate-900" x-text="'#' + sample.row + ' ' + sample.full_name"></span>
                                                <span class="tabular-nums text-slate-500" x-text="sample.birthdate + ' · ' + sample.sex + ' · ' + sample.civil_status + ' · ' + sample.location"></span>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            {{-- Partial Content Warnings (if some rows have bad dates/names) --}}
                            <template x-if="(previewData?.invalid_rows || 0) > 0">
                                <div class="rounded-lg border border-amber-200 bg-amber-50 p-2 text-[11px] text-amber-900 space-y-1">
                                    <p class="font-semibold" x-text="previewData.invalid_rows + ' row(s) have content issues and will be skipped/logged:'"></p>
                                    <ul class="space-y-0.5 text-[10px]">
                                        <template x-for="issue in (previewData?.content_issues || []).slice(0, 3)" :key="'warn-' + issue.row">
                                            <li x-text="'Row ' + issue.row + ' (' + issue.name + '): ' + issue.reason"></li>
                                        </template>
                                    </ul>
                                </div>
                            </template>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="flex flex-col justify-end">
                                <label class="mb-1 block text-[11px] font-bold text-slate-700 truncate">Start Row *</label>
                                <input type="number" name="start_row" x-model="startRow" min="1" required
                                       class="h-9 w-full rounded-lg border border-slate-300 bg-white px-3 text-xs font-bold text-slate-900 tabular-nums focus:border-emerald-600 focus:outline-none">
                            </div>
                            <div class="flex flex-col justify-end">
                                <label class="mb-1 block text-[11px] font-bold text-slate-700 truncate">End Row <span class="text-slate-400 font-normal">(optional)</span></label>
                                <input type="number" name="end_row" x-model="endRow" min="1" placeholder="Auto (End of Sheet)"
                                       class="h-9 w-full rounded-lg border border-slate-300 bg-white px-3 text-xs font-bold text-slate-900 tabular-nums focus:border-emerald-600 focus:outline-none">
                            </div>
                        </div>

                        @if($bulkThreshold > 0)
                        <div x-show="(previewData?.total_rows_found || 0) >= {{ $bulkThreshold }}"
                             class="rounded-lg border border-amber-300 bg-amber-50 p-2.5 text-[11px] font-semibold text-amber-900 flex items-start gap-2">
                            <svg class="h-4 w-4 shrink-0 text-amber-600 mt-px" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                            <span>Large file (&ge; {{ number_format($bulkThreshold) }} rows): <span class="font-extrabold">fast bulk mode</span> inserts rows in batch and runs duplicate detection at the end.</span>
                        </div>
                        @endif
                    </div>

                    {{-- Strictly Blocked Duplicate File Alert (Server-Side Content & Filename Match) --}}
                    <div x-show="!isScanning && previewData?.duplicate_file" x-transition style="display: none;"
                         class="rounded-xl border border-rose-300 bg-rose-50 p-4 space-y-2.5 shadow-2xs">
                        <div class="flex items-start gap-2.5">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-rose-600 text-white mt-0.5 text-[11px] font-bold">&#10005;</span>
                            <div class="text-xs text-rose-950">
                                <p class="font-black">Upload Blocked &mdash; File Already Imported</p>
                                <p class="mt-0.5 text-[11px] font-medium leading-relaxed text-rose-900">
                                    This file matches <strong x-text="previewData?.duplicate_file?.filename"></strong>
                                    (detected by <strong x-text="previewData?.duplicate_file?.match_reason"></strong>), which was already imported on
                                    <strong x-text="previewData?.duplicate_file?.uploaded_at"></strong>
                                    by <strong x-text="previewData?.duplicate_file?.uploaded_by"></strong>
                                    (<span class="tabular-nums" x-text="previewData?.duplicate_file?.imported_rows"></span> rows imported).
                                    Re-importing an already uploaded file is not allowed.
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center justify-end pt-1">
                            <button type="button" @click="clearSelectedFile()"
                                    class="rounded-lg border border-rose-300 bg-white px-3 py-1 text-[11px] font-bold text-rose-800 hover:bg-rose-100 transition cursor-pointer">
                                Choose Another File
                            </button>
                        </div>
                    </div>

                    {{-- Idle Helper (when no file selected yet) --}}
                    <div x-show="!isScanning && previewData === null" class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 p-4 text-xs text-slate-600">
                        <p class="font-bold text-slate-800">Ready to Validate TUPAD Annex D Masterlist</p>
                        <p class="mt-1 text-[11px] leading-relaxed text-slate-500">
                            Once you choose an Excel or CSV file, the system reads both its <strong>DOLE Annex D format</strong> (<strong>First Name</strong>, <strong>Middle Name</strong>, <strong>Last Name</strong>, <strong>Extension</strong>, <strong>Birthdate</strong>, <strong>Barangay</strong>, <strong>City/Municipality</strong>, and <strong>Sex</strong>) and its <strong>beneficiary row content</strong> before enabling upload.
                        </p>
                    </div>
                </div>

                {{-- Right Column (7 cols): Step 2 — Project / Implementation Details --}}
                <div class="lg:col-span-7 rounded-xl border border-slate-200/90 bg-slate-50/70 p-4 space-y-3.5">
                    <div>
                        <label class="mb-1.5 block text-xs font-bold text-slate-700">Project / Implementation Assignment</label>
                        <select name="project_id" x-model="chosen"
                                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-900 focus:border-blue-700 focus:outline-none">
                            <option value="">+ Create a new project from this upload...</option>
                            <template x-for="p in filteredProjects" :key="p.id">
                                <option :value="p.id" x-text="p.name + (p.year ? ' (' + p.year + ')' : '')" :selected="String(p.id) === String(chosen)"></option>
                            </template>
                        </select>
                    </div>

                    {{-- New Project Metadata Fields --}}
                    <div x-show="!chosen" class="space-y-3.5 pt-0.5">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="flex flex-col justify-end">
                                <div class="mb-1.5 flex items-center justify-between gap-2">
                                    <label for="new-project-name" class="block text-xs font-bold text-slate-700 truncate">Project / Implementation Name</label>
                                    <span x-show="autoFilledFromFilename" class="shrink-0 rounded border border-blue-200 bg-blue-50 px-1.5 py-0.5 text-[10px] font-bold text-blue-700">Auto-filled</span>
                                </div>
                                <input type="text" name="new_project_name" id="new-project-name" maxlength="200"
                                       x-model="newProjectName"
                                       @input="userEditedProjectName = true; autoFilledFromFilename = false"
                                       placeholder="e.g. TUPAD Valencia Batch 1"
                                       class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-xs font-semibold text-slate-900 focus:border-blue-700 focus:outline-none">
                            </div>

                            <div class="flex flex-col justify-end">
                                <label class="mb-1.5 block text-xs font-bold text-slate-700 truncate">Type of Implementation</label>
                                <select name="implementation_type" x-model="implementationType"
                                        class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-900 focus:border-blue-700 focus:outline-none cursor-pointer">
                                    <option value="">Select implementation type...</option>
                                    @foreach($implementationTypes ?? [] as $type)
                                        <option value="{{ $type }}" @selected(old('implementation_type') === $type)>{{ $type }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div x-show="implementationType === '{{ \App\Http\Controllers\ProjectController::ACP_IMPLEMENTATION_TYPE }}'"
                             x-transition
                             style="display: none;"
                             class="rounded-xl border border-blue-200 bg-blue-50/60 p-3">
                            <label for="import-acp-partner-name" class="mb-1.5 block text-xs font-bold text-blue-950 truncate">
                                ACP / Co-Partner / Third-Party Name
                            </label>
                            <input type="text" id="import-acp-partner-name" name="acp_partner_name" value="{{ old('acp_partner_name') }}" maxlength="200"
                                   placeholder="e.g. LGU Malaybalay City, Barangay Sumpong, or Partner Organization"
                                   class="h-10 w-full rounded-xl border border-blue-200 bg-white px-3.5 text-xs font-semibold text-slate-900 placeholder-slate-400 focus:border-blue-700 focus:outline-none">
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="flex flex-col justify-end min-w-0">
                                <label class="mb-1.5 block text-xs font-bold text-slate-700 truncate">Municipality</label>
                                <select name="municipality" x-ref="municipalitySelect"
                                        class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-900 focus:border-blue-700 focus:outline-none">
                                    <option value="">Select town...</option>
                                    @foreach($municipalities ?? [] as $mun)
                                        <option value="{{ $mun }}">{{ $mun }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="flex flex-col justify-end min-w-0">
                                <label class="mb-1.5 block text-xs font-bold text-slate-700 truncate">Target Beneficiaries</label>
                                <input type="number" name="target_beneficiaries" x-model="targetBeneficiaries" min="1" max="100000"
                                       placeholder="e.g. 500"
                                       class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs font-bold text-slate-900 tabular-nums focus:border-blue-700 focus:outline-none">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="flex flex-col justify-end min-w-0">
                                <label class="mb-1.5 block text-xs font-bold text-slate-700 truncate">Start Date</label>
                                <input type="date" name="start_date" x-model="projectStartDate" @change="syncProjectDaysFromDates()"
                                       class="h-10 w-full rounded-xl border border-slate-300 bg-white px-2.5 text-xs font-medium text-slate-900 tabular-nums focus:border-blue-700 focus:outline-none">
                            </div>

                            <div class="flex flex-col justify-end min-w-0">
                                <label class="mb-1.5 block text-xs font-bold text-slate-700 truncate">End Date</label>
                                <input type="date" name="end_date" x-model="projectEndDate" @change="syncProjectDaysFromDates()"
                                       class="h-10 w-full rounded-xl border border-slate-300 bg-white px-2.5 text-xs font-medium text-slate-900 tabular-nums focus:border-blue-700 focus:outline-none">
                            </div>

                            <div class="flex flex-col justify-end min-w-0">
                                <label class="mb-1.5 block text-xs font-bold text-slate-700 truncate">Days of Implementation</label>
                                <input type="number" name="implementation_days" x-model="implementationDays"
                                       @input="daysManuallyEdited = implementationDays !== ''"
                                       min="1" max="365" placeholder="e.g. 10"
                                       class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs font-bold text-slate-900 tabular-nums focus:border-blue-700 focus:outline-none">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Workbench Footer Bar --}}
            <div class="mt-5 flex flex-col gap-3 border-t border-slate-200/80 pt-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs font-medium text-slate-500">
                    Strictly verifies official TUPAD headers, trims whitespace, normalizes <span class="font-semibold text-slate-700">"N/A"</span> values, and runs year-aware duplicate detection.
                </p>
                <button type="submit" id="btn-submit-import"
                        :disabled="!canProceedWithImport"
                        class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-blue-700 px-6 py-2.5 text-sm font-extrabold text-white shadow-xs transition hover:bg-blue-800 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/></svg>
                    <span>Start Import Process</span>
                </button>
            </div>
        </form>

        {{-- Upload Confirmation Prompt Modal (Cancel / Proceed) --}}
        <div x-show="showConfirmModal" x-transition.opacity style="display: none;"
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl" @click.away="if (!isSubmitting) showConfirmModal = false">
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-100 text-blue-700">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                        </svg>
                    </div>
                    <div>
                        <h4 class="text-base font-extrabold text-slate-900">Confirm Masterlist Import</h4>
                        <p class="mt-0.5 text-xs text-slate-500">Please double-check the verified TUPAD file and project details before proceeding.</p>
                    </div>
                </div>

                <dl class="mt-4 space-y-2 rounded-xl border border-slate-200/80 bg-slate-50 p-3.5 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <dt class="font-semibold text-slate-500">Selected File</dt>
                        <dd class="font-bold text-slate-900 truncate max-w-[230px]" x-text="selectedFile ? selectedFile.name : 'No file selected'"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="font-semibold text-slate-500">Target Program</dt>
                        <dd class="font-extrabold text-blue-800" x-text="programCode"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="font-semibold text-slate-500">Project</dt>
                        <dd class="font-bold text-slate-900 truncate max-w-[230px]" x-text="selectedProjectLabel"></dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="font-semibold text-slate-500">Detected Rows</dt>
                        <dd class="font-bold text-emerald-700 tabular-nums" x-text="(previewData?.total_rows_found ? previewData.total_rows_found + ' beneficiaries' : 'Auto-detect on import') + (startRow ? ' (Row ' + startRow + (endRow ? '–' + endRow : '+') + ')' : '')"></dd>
                    </div>
                </dl>

                <p class="mt-3 text-[11px] text-slate-500">
                    If you chose the wrong file, click <strong>Cancel</strong> and pick another file — only the currently selected file will be imported.
                </p>

                <div class="mt-5 flex items-center justify-end gap-2.5 border-t border-slate-100 pt-4">
                    <button type="button" @click="showConfirmModal = false" :disabled="isSubmitting"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="button" @click="confirmAndSubmit()" :disabled="isSubmitting"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-blue-700 px-5 py-2 text-xs font-extrabold text-white shadow-xs hover:bg-blue-800 transition cursor-pointer disabled:opacity-60">
                        <span x-text="isSubmitting ? 'Importing...' : 'Yes, Proceed with Import'"></span>
                    </button>
                </div>
            </div>
        </div>

        @include('import.partials.file-viewer-modal')
    </div>

    {{-- Secondary Section: Full-Width Import History Logs --}}
    <div class="gov-card p-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 pb-3">
            <div>
                <h3 class="text-base font-extrabold text-slate-900">Import Logs &amp; History</h3>
                <p class="text-xs font-medium text-slate-500">Audit trail of uploaded Excel and CSV masterlist batches</p>
            </div>
            @include('partials.per-page-select')
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-4 py-3 font-bold">Filename</th>
                        <th class="px-4 py-3 font-bold">Uploaded By</th>
                        <th class="px-4 py-3 font-bold">Imported / Failed</th>
                        <th class="px-4 py-3 font-bold">Status</th>
                        <th class="px-4 py-3 text-right font-bold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/80 text-xs font-medium bg-white">
                    @forelse($logs as $log)
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="px-4 py-3 font-bold text-slate-900">{{ $log->original_filename ?: $log->filename }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $log->user?->name ?? 'System' }}</td>
                            <td class="px-4 py-3 font-semibold tabular-nums">
                                <span class="font-extrabold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">{{ $log->imported_rows }}</span> /
                                <span class="font-extrabold text-rose-700 bg-rose-50 px-2 py-0.5 rounded border border-rose-200">{{ $log->failed_rows }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase
                                    {{ $log->status === 'completed' ? 'bg-emerald-100 text-emerald-900 border border-emerald-200' : 'bg-amber-100 text-amber-900 border border-amber-200' }}">
                                    {{ $log->status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-3">
                                    <a href="{{ route('import.show', $log) }}" class="font-extrabold text-blue-800 hover:text-blue-950 hover:underline">
                                        View Details
                                    </a>
                                    <form action="{{ route('import.destroy', $log) }}" method="POST" data-confirm="Are you sure you want to delete this import history log?" data-confirm-title="Delete Import Log" data-confirm-btn="Yes, Delete Log" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="font-extrabold text-red-600 hover:text-red-800 hover:underline cursor-pointer">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500 font-semibold">No import logs recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="mt-4">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
    function importPreviewHandler(config = {}) {
        return {
            programCode: config.initialProgram || 'TUPAD',
            projects: config.projects || [],
            chosen: config.initialChosen || '',
            newProjectName: '',
            userEditedProjectName: false,
            autoFilledFromFilename: false,
            implementationType: @js(old('implementation_type', '')),
            targetBeneficiaries: '',
            projectStartDate: '',
            projectEndDate: '',
            implementationDays: '',
            daysManuallyEdited: false,
            isScanning: false,
            isDragging: false,
            previewData: null,
            startRow: '',
            endRow: '',
            selectedFile: null,
            attachedFileSignature: null,
            duplicateAttachedNotice: '',
            allowDuplicateFile: false,
            showConfirmModal: false,
            isSubmitting: false,
            showFileViewer: false,
            viewerSearch: '',
            viewerFilter: 'all',
            viewerPage: 1,
            viewerPerPage: 50,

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

            get filteredProjects() {
                return this.projects.filter(p => p.program === this.programCode);
            },

            syncProjectDaysFromDates() {
                if (this.daysManuallyEdited || !this.projectStartDate || !this.projectEndDate) return;
                const start = new Date(this.projectStartDate + 'T00:00:00');
                const end = new Date(this.projectEndDate + 'T00:00:00');
                const diff = Math.round((end - start) / 86400000);
                if (diff >= 0 && diff < 365) {
                    this.implementationDays = String(diff + 1);
                }
            },

            get canProceedWithImport() {
                if (!this.selectedFile || this.isScanning) return false;
                if (this.previewData && (this.previewData.format_valid === false || this.previewData.content_valid === false)) return false;
                if (this.previewData && this.previewData.duplicate_file) return false;
                return true;
            },

            get programParserHint() {
                if (this.programCode === 'SPES') {
                    return 'SPES-specific column profile active: reads SPES columns only (Name, DOB, Sex, Classification/Student/OSY, School) and enforces age 15–30 + student/OSY/graduating rules.';
                }
                if (this.programCode === 'GIP') {
                    return 'GIP-specific column profile active: reads GIP columns only (Name, DOB, Education, Internship Duration) and enforces the 1-year (12-month) / once-in-a-lifetime cap.';
                }
                return 'Strict DOLE TUPAD Annex D format & content validation active: verifies separated First/Middle/Last/Extension Name, Birthdate, Barangay, City/Municipality, Sex, and actual beneficiary row content.';
            },

            get selectedProjectLabel() {
                if (this.chosen) {
                    const match = this.projects.find(p => String(p.id) === String(this.chosen));
                    return match ? match.name : 'Selected Project';
                }
                return this.newProjectName.trim() ? ('New: ' + this.newProjectName.trim()) : 'No project assigned';
            },

            fileSignature(file) {
                if (!file) return null;
                return `${file.name}|${file.size}|${file.lastModified}`;
            },

            syncInputFiles(file) {
                const input = this.$refs.fileInput;
                if (!input) return;
                try {
                    const dt = new DataTransfer();
                    if (file) dt.items.add(file);
                    input.files = dt.files;
                } catch (err) {
                    if (!file) input.value = '';
                }
            },

            clearSelectedFile() {
                this.selectedFile = null;
                this.attachedFileSignature = null;
                this.previewData = null;
                this.startRow = '';
                this.endRow = '';
                this.duplicateAttachedNotice = '';
                this.allowDuplicateFile = false;
                this.syncInputFiles(null);
                if (this.$refs.fileInput) {
                    this.$refs.fileInput.value = '';
                }
            },

            handleIncomingFile(file) {
                if (!file) {
                    this.clearSelectedFile();
                    return;
                }

                const nextSig = this.fileSignature(file);
                if (this.attachedFileSignature && nextSig === this.attachedFileSignature) {
                    this.duplicateAttachedNotice = `File Already Attached: "${file.name}" has already been selected. Please choose a different file.`;
                    this.syncInputFiles(this.selectedFile);
                    return;
                }

                this.duplicateAttachedNotice = '';
                this.allowDuplicateFile = false;
                this.selectedFile = file;
                this.attachedFileSignature = nextSig;
                this.syncInputFiles(file);

                if (!this.chosen && (!this.userEditedProjectName || !this.newProjectName.trim())) {
                    const derivedName = this.extractProjectNameFromFilename(file.name);
                    if (derivedName) {
                        this.newProjectName = derivedName;
                        this.autoFilledFromFilename = true;
                    }
                }

                this.triggerScan();
            },

            onPickerChanged(event) {
                const files = event.target.files;
                if (!files || files.length === 0) {
                    return;
                }
                const pickedFile = files[0];
                event.target.value = '';
                this.handleIncomingFile(pickedFile);
            },

            onFileSelected(event) {
                const files = event.target.files;
                if (!files || files.length === 0) {
                    this.clearSelectedFile();
                    return;
                }
                this.handleIncomingFile(files[0]);
            },

            onFileDropped(event) {
                this.isDragging = false;
                const files = event.dataTransfer?.files;
                if (!files || files.length === 0) return;
                this.handleIncomingFile(files[0]);
            },

            openConfirmModal() {
                if (!this.selectedFile) {
                    const fileInput = document.getElementById('import-file');
                    if (fileInput) {
                        fileInput.reportValidity();
                    }
                    return;
                }
                if (!this.canProceedWithImport) {
                    return;
                }
                this.showConfirmModal = true;
            },

            confirmAndSubmit() {
                this.isSubmitting = true;
                this.$refs.importForm.submit();
            },

            extractProjectNameFromFilename(filename) {
                if (!filename) return '';
                const withoutExt = filename.replace(/\.(xlsx|xls|csv)$/i, '');
                return withoutExt.replace(/[_]+/g, ' ').replace(/\s+/g, ' ').trim();
            },

            onProgramOrFileChange() {
                if (this.chosen) {
                    const stillMatches = this.filteredProjects.some(p => String(p.id) === String(this.chosen));
                    if (!stillMatches) {
                        this.chosen = '';
                    }
                }
                if (this.selectedFile) {
                    this.triggerScan();
                }
            },

            async triggerScan() {
                if (!this.selectedFile) return;

                this.isScanning = true;

                const formData = new FormData();
                formData.append('file', this.selectedFile);
                formData.append('program_code', this.programCode);
                formData.append('_token', '{{ csrf_token() }}');

                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                    || document.querySelector('input[name="_token"]')?.value
                    || '{{ csrf_token() }}';

                try {
                    const response = await fetch('{{ route("import.preview-rows") }}', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: formData
                    });

                    let data = null;
                    try {
                        const text = await response.text();
                        if (text) {
                            data = JSON.parse(text);
                        }
                    } catch (parseErr) {
                        console.warn('Preview response parse note:', parseErr);
                    }

                    if (data && data.success && data.format_valid !== false && data.content_valid !== false) {
                        this.previewData = data;
                        this.startRow = data.detected_start_row || 3;
                        this.endRow = data.detected_end_row || '';
                        if (!this.targetBeneficiaries && data.total_rows_found > 0) {
                            this.targetBeneficiaries = data.total_rows_found;
                        }
                        if (!this.chosen && data.sheet_metadata?.municipality && this.$refs.municipalitySelect && !this.$refs.municipalitySelect.value) {
                            this.$refs.municipalitySelect.value = data.sheet_metadata.municipality;
                        }
                    } else {
                        this.previewData = {
                            success: false,
                            format_valid: data?.format_valid ?? false,
                            content_valid: data?.content_valid ?? false,
                            missing_fields: data?.missing_fields || [],
                            content_issues: data?.content_issues || [],
                            has_combined_full_name: data?.has_combined_full_name || false,
                            detected_required: data?.detected_required || {},
                            detected_optional: data?.detected_optional || {},
                            sheet_metadata: data?.sheet_metadata || null,
                            duplicate_file: data?.duplicate_file || null,
                            total_rows_found: data?.total_rows_found || 0,
                            valid_rows: data?.valid_rows || 0,
                            invalid_rows: data?.invalid_rows || 0,
                            filename: this.selectedFile.name,
                            header_row: data?.header_row || '—',
                            message: data?.message || 'Upload Failed: The uploaded file does not follow the required DOLE TUPAD Annex D format.',
                        };
                        this.startRow = '';
                        this.endRow = '';
                    }
                } catch (err) {
                    console.error('Scan preview error:', err);
                    this.previewData = {
                        success: false,
                        format_valid: false,
                        missing_fields: [],
                        total_rows_found: 0,
                        filename: this.selectedFile.name,
                        header_row: '—',
                        message: 'Connection error during format scan. Please try selecting the file again.',
                    };
                    this.startRow = '';
                    this.endRow = '';
                } finally {
                    this.isScanning = false;
                }
            }
        };
    }
</script>
@endpush
@endsection
