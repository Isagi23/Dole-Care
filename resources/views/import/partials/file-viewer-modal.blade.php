{{-- Attached Excel / CSV Content Viewer Modal --}}
<div x-show="showFileViewer"
     x-transition.opacity
     @keydown.escape.window="if (showFileViewer) showFileViewer = false"
     style="display: none;"
     class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 sm:p-5 backdrop-blur-xs">
    <div class="flex max-h-[90vh] w-full max-w-6xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
         @click.away="showFileViewer = false">

        {{-- Modal Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/90 px-5 py-3.5">
            <div class="flex items-center gap-3 min-w-0">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-800 text-white shadow-2xs">
                    <svg class="h-4.5 w-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 01-1.125-1.125M3.375 19.5h7.5c.621 0 1.125-.504 1.125-1.125m-9.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-7.5A1.125 1.125 0 0112 18.375m9.75-12.75c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125m19.5 0v1.5c0 .621-.504 1.125-1.125 1.125M2.25 5.625v1.5c0 .621.504 1.125 1.125 1.125m0 0h17.25m-17.25 0h7.5c.621 0 1.125.504 1.125 1.125M3.375 8.25c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125m17.25-3.75h-7.5c-.621 0-1.125.504-1.125 1.125m8.625-1.125c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h4 class="text-sm font-black text-slate-900 truncate"
                        x-text="previewData?.filename || $data.selectedFile?.name || 'File Content Preview'"></h4>
                    <div class="mt-0.5 flex flex-wrap items-center gap-2 text-[11px] font-medium text-slate-500">
                        <template x-if="(previewData?.preview_rows || []).length > 0">
                            <span class="tabular-nums">
                                <strong class="text-slate-800" x-text="(previewData?.total_rows_found || previewData.preview_rows.length).toLocaleString()"></strong> beneficiary row(s)
                            </span>
                        </template>
                        <template x-if="(previewData?.valid_rows || 0) > 0">
                            <span class="rounded-full bg-emerald-100 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold text-emerald-800 tabular-nums"
                                  x-text="previewData.valid_rows.toLocaleString() + ' Valid'"></span>
                        </template>
                        <template x-if="(previewData?.invalid_rows || 0) > 0">
                            <span class="rounded-full bg-rose-100 border border-rose-200 px-2 py-0.5 text-[10px] font-bold text-rose-800 tabular-nums"
                                  x-text="previewData.invalid_rows.toLocaleString() + ' Issues'"></span>
                        </template>
                        <template x-if="previewData?.sheet_metadata?.municipality">
                            <span class="rounded-full bg-blue-50 border border-blue-200 px-2 py-0.5 text-[10px] font-bold text-blue-800"
                                  x-text="previewData.sheet_metadata.municipality"></span>
                        </template>
                        <template x-if="previewData?.header_row && previewData.header_row !== '—'">
                            <span class="tabular-nums" x-text="'Header Row ' + previewData.header_row"></span>
                        </template>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <template x-if="previewData?.download_url">
                    <a :href="previewData.download_url"
                       class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-[11px] font-extrabold text-emerald-800 hover:bg-emerald-100 transition">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                        </svg>
                        <span>Download File</span>
                    </a>
                </template>
                <button type="button" @click="showFileViewer = false"
                        class="rounded-lg border border-slate-200 bg-white p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800 transition cursor-pointer"
                        title="Close file viewer">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Async Loading State (for Projects Page View File) --}}
        <template x-if="Boolean($data.isLoadingViewer)">
            <div class="flex flex-1 flex-col items-center justify-center gap-3 px-6 py-16 text-xs font-bold text-blue-800">
                <svg class="h-6 w-6 animate-spin text-blue-700" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>Loading file contents...</span>
            </div>
        </template>

        {{-- Async Error Banner --}}
        <template x-if="!Boolean($data.isLoadingViewer) && Boolean($data.viewerError)">
            <div class="px-6 py-12 text-center text-xs font-semibold text-rose-700" x-text="$data.viewerError"></div>
        </template>

        {{-- Search & Filter Toolbar (Parsed Beneficiary Rows Mode) --}}
        <template x-if="(previewData?.preview_rows || []).length > 0">
            <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-200 bg-white px-5 py-2.5">
                <div class="flex flex-wrap items-center gap-2 flex-1 min-w-[220px]">
                    <div class="relative flex-1 max-w-sm">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                        </svg>
                        <input type="text" x-model="viewerSearch" @input="viewerPage = 1"
                               placeholder="Search name, barangay, ID number, contact, or row #..."
                               class="h-8.5 w-full rounded-lg border border-slate-300 bg-slate-50/70 pl-8.5 pr-3 text-xs font-medium text-slate-900 placeholder-slate-400 focus:border-blue-700 focus:bg-white focus:outline-none">
                    </div>

                    <div class="flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-bold">
                        <button type="button" @click="viewerFilter = 'all'; viewerPage = 1"
                                :class="viewerFilter === 'all' ? 'bg-blue-800 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                class="rounded-md px-2.5 py-1 transition cursor-pointer">
                            All
                        </button>
                        <button type="button" @click="viewerFilter = 'valid'; viewerPage = 1"
                                :class="viewerFilter === 'valid' ? 'bg-emerald-700 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                class="rounded-md px-2.5 py-1 transition cursor-pointer">
                            Valid
                        </button>
                        <template x-if="(previewData?.invalid_rows || 0) > 0">
                            <button type="button" @click="viewerFilter = 'invalid'; viewerPage = 1"
                                    :class="viewerFilter === 'invalid' ? 'bg-rose-700 text-white shadow-2xs' : 'text-rose-700 hover:text-rose-900'"
                                    class="rounded-md px-2.5 py-1 transition cursor-pointer">
                                Issues (<span x-text="previewData.invalid_rows"></span>)
                            </button>
                        </template>
                    </div>
                </div>

                <span class="text-[11px] font-semibold text-slate-500 tabular-nums"
                      x-text="filteredViewerRows.length === 0 ? '0 matching rows' : ('Showing ' + (((viewerPage - 1) * viewerPerPage) + 1) + '–' + Math.min(viewerPage * viewerPerPage, filteredViewerRows.length) + ' of ' + filteredViewerRows.length.toLocaleString() + ' rows')"></span>
            </div>
        </template>

        {{-- Raw Sheet Notice (when Annex D format failed) --}}
        <template x-if="(previewData?.preview_rows || []).length === 0 && (previewData?.raw_sheet?.rows || []).length > 0">
            <div class="border-b border-amber-200 bg-amber-50 px-5 py-2.5 text-[11px] font-semibold text-amber-900">
                Showing raw spreadsheet preview (first <span x-text="previewData.raw_sheet.rows.length"></span> non-empty rows) because the official DOLE TUPAD Annex D header structure was not detected.
            </div>
        </template>

        {{-- Scrollable Table Body --}}
        <div x-show="!Boolean($data.isLoadingViewer) && !Boolean($data.viewerError)" class="flex-1 overflow-auto bg-white">
            {{-- Mode 1: Parsed Annex D Beneficiary Table --}}
            <template x-if="(previewData?.preview_rows || []).length > 0">
                <table class="w-full border-collapse text-left text-xs">
                    <thead class="sticky top-0 z-10 border-b border-slate-200 bg-slate-100/95 text-[10px] font-extrabold uppercase tracking-wider text-slate-600 backdrop-blur-xs">
                        <tr>
                            <th class="px-3 py-2.5 whitespace-nowrap">Row</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">No.</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">Last Name</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">First Name</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">Middle Name</th>
                            <th class="px-2.5 py-2.5 whitespace-nowrap">Ext</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">Birthdate</th>
                            <th class="px-2.5 py-2.5 whitespace-nowrap">Sex</th>
                            <th class="px-2.5 py-2.5 whitespace-nowrap">Civil Status</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">Barangay</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">City / Municipality</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">ID Number</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">Contact</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">Dependent</th>
                            <th class="px-3 py-2.5 whitespace-nowrap">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-[11px]">
                        <template x-for="r in paginatedViewerRows" :key="r.row">
                            <tr :class="r.status === 'invalid' ? 'bg-rose-50/60 hover:bg-rose-50' : 'hover:bg-blue-50/40'">
                                <td class="px-3 py-2 font-mono text-[10px] text-slate-400 tabular-nums" x-text="r.row"></td>
                                <td class="px-3 py-2 font-semibold text-slate-500 tabular-nums" x-text="r.no || '—'"></td>
                                <td class="px-3 py-2 font-bold text-slate-900 whitespace-nowrap" x-text="r.last_name || '—'"></td>
                                <td class="px-3 py-2 font-semibold text-slate-800 whitespace-nowrap" x-text="r.first_name || '—'"></td>
                                <td class="px-3 py-2 text-slate-600 whitespace-nowrap" x-text="r.middle_name || '—'"></td>
                                <td class="px-2.5 py-2 text-slate-600 whitespace-nowrap" x-text="r.extension || '—'"></td>
                                <td class="px-3 py-2 text-slate-700 tabular-nums whitespace-nowrap" x-text="r.birthdate || '—'"></td>
                                <td class="px-2.5 py-2 text-slate-700 whitespace-nowrap" x-text="r.sex || '—'"></td>
                                <td class="px-2.5 py-2 text-slate-600 whitespace-nowrap" x-text="r.civil_status || '—'"></td>
                                <td class="px-3 py-2 text-slate-700 whitespace-nowrap" x-text="r.barangay || '—'"></td>
                                <td class="px-3 py-2 text-slate-700 whitespace-nowrap" x-text="r.municipality || '—'"></td>
                                <td class="px-3 py-2 text-slate-600 tabular-nums whitespace-nowrap" x-text="r.id_number || '—'"></td>
                                <td class="px-3 py-2 text-slate-600 tabular-nums whitespace-nowrap" x-text="r.contact || '—'"></td>
                                <td class="px-3 py-2 text-slate-600 whitespace-nowrap max-w-[180px] truncate" :title="r.dependent" x-text="r.dependent || '—'"></td>
                                <td class="px-3 py-2 whitespace-nowrap">
                                    <template x-if="r.status === 'valid'">
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold text-emerald-800">Valid</span>
                                    </template>
                                    <template x-if="r.status !== 'valid'">
                                        <span class="inline-flex items-center rounded-full bg-rose-100 border border-rose-200 px-2 py-0.5 text-[10px] font-bold text-rose-800"
                                              :title="r.issue"
                                              x-text="r.issue || 'Invalid'"></span>
                                    </template>
                                </td>
                            </tr>
                        </template>
                        <template x-if="paginatedViewerRows.length === 0">
                            <tr>
                                <td colspan="15" class="px-5 py-10 text-center text-xs font-semibold text-slate-400">
                                    No rows match your search or filter.
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </template>

            {{-- Mode 2: Raw Sheet Grid Preview (for invalid-format files) --}}
            <template x-if="(previewData?.preview_rows || []).length === 0 && (previewData?.raw_sheet?.rows || []).length > 0">
                <table class="w-full border-collapse text-left text-xs">
                    <thead class="sticky top-0 z-10 border-b border-slate-200 bg-slate-100 text-[10px] font-extrabold uppercase tracking-wider text-slate-600">
                        <tr>
                            <th class="px-3 py-2 whitespace-nowrap border-r border-slate-200">Row</th>
                            <template x-for="col in (previewData?.raw_sheet?.columns || [])" :key="col">
                                <th class="px-3 py-2 whitespace-nowrap border-r border-slate-200/70" x-text="'Col ' + col"></th>
                            </template>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-[11px]">
                        <template x-for="rowItem in (previewData?.raw_sheet?.rows || [])" :key="rowItem.row">
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-1.5 font-mono text-[10px] text-slate-400 border-r border-slate-200 tabular-nums" x-text="rowItem.row"></td>
                                <template x-for="col in (previewData?.raw_sheet?.columns || [])" :key="rowItem.row + '-' + col">
                                    <td class="px-3 py-1.5 text-slate-700 border-r border-slate-100 max-w-[240px] truncate"
                                        :title="rowItem.cells[col] || ''"
                                        x-text="rowItem.cells[col] || ''"></td>
                                </template>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </template>

            {{-- Empty Fallback --}}
            <template x-if="(previewData?.preview_rows || []).length === 0 && (previewData?.raw_sheet?.rows || []).length === 0">
                <div class="px-6 py-12 text-center text-xs font-semibold text-slate-500">
                    No readable rows were found in the attached file.
                </div>
            </template>
        </div>

        {{-- Modal Footer: Pagination & Close --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/90 px-5 py-3">
            <div class="text-[11px] font-medium text-slate-500">
                <template x-if="previewData?.preview_rows_truncated">
                    <span class="font-semibold text-amber-800">Showing first 2,000 rows in preview (all rows will still be processed on import).</span>
                </template>
                <template x-if="!previewData?.preview_rows_truncated && (previewData?.preview_rows || []).length > 0">
                    <span>Verify names, birthdates, and locations before importing.</span>
                </template>
            </div>

            <div class="flex items-center gap-2">
                <template x-if="(previewData?.preview_rows || []).length > 0 && viewerTotalPages > 1">
                    <div class="flex items-center gap-1.5 mr-2">
                        <button type="button" @click="if (viewerPage > 1) viewerPage--" :disabled="viewerPage <= 1"
                                class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100 transition cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                            &larr; Prev
                        </button>
                        <span class="px-1.5 text-[11px] font-bold text-slate-600 tabular-nums"
                              x-text="'Page ' + viewerPage + ' of ' + viewerTotalPages"></span>
                        <button type="button" @click="if (viewerPage < viewerTotalPages) viewerPage++" :disabled="viewerPage >= viewerTotalPages"
                                class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100 transition cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                            Next &rarr;
                        </button>
                    </div>
                </template>

                <button type="button" @click="showFileViewer = false"
                        class="rounded-xl bg-blue-800 px-4 py-1.5 text-xs font-extrabold text-white hover:bg-blue-900 transition cursor-pointer">
                    Close Preview
                </button>
            </div>
        </div>
    </div>
</div>
