<?php

namespace App\Http\Controllers;

use App\Exports\BeneficiariesExport;
use App\Imports\BeneficiariesImport;
use App\Jobs\ProcessBeneficiaryImportJob;
use App\Models\Beneficiary;
use App\Models\ImportLog;
use App\Models\Program;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Services\BeneficiaryImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportController extends Controller
{
    public function __construct(
        protected BeneficiaryImportService $importService
    ) {}

    public function index(Request $request): View
    {
        $logs = ImportLog::with('user')->latest()->paginate($this->resolvePerPage($request, 10))->withQueryString();
        $bulkThreshold = (int) SystemSetting::get('bulk_import_threshold', 600);

        $enabledProgramCodes = Program::enabledCodes();
        $projectOptions = Project::with('program')
            ->whereHas('program', fn ($q) => $q->whereIn('code', $enabledProgramCodes))
            ->latest()
            ->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'implementation_type' => $p->implementation_type,
                'municipality' => $p->municipality,
                'target_beneficiaries' => $p->target_beneficiaries,
                'year' => $p->year,
                'program' => $p->program->code,
            ])
            ->values();
        $preselectedProject = $request->filled('project') ? Project::with('program')->find($request->input('project')) : null;
        $municipalities = ProjectController::MUNICIPALITIES;
        $implementationTypes = ProjectController::IMPLEMENTATION_TYPES;

        return view('import.index', compact('logs', 'bulkThreshold', 'projectOptions', 'preselectedProject', 'municipalities', 'implementationTypes'));
    }

    /**
     * Download an official blank DOLE TUPAD Annex D Excel template ready for encoding.
     */
    public function downloadTemplate(): BinaryFileResponse
    {
        $emptyQuery = Beneficiary::query()->whereRaw('1 = 0');

        return Excel::download(
            new BeneficiariesExport($emptyQuery, [
                'project_name' => 'TUPAD',
                'municipality' => '',
                'barangay' => '',
            ]),
            'DOLE_TUPAD_Official_Template_Annex_D.xlsx'
        );
    }

    /**
     * Preview rows, strictly validate TUPAD format headers, and check for duplicate previously-imported files.
     */
    public function previewRows(Request $request): JsonResponse
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv', 'mimes:xlsx,xls,csv,txt', 'max:51200'],
            'program_code' => ['nullable', 'string', 'in:TUPAD,SPES,DILP,GIP'],
        ]);

        $file = $request->file('file');
        $programCode = strtoupper((string) $request->input('program_code', 'TUPAD'));
        $realPath = $file->getRealPath();
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());

        try {
            $duplicateMatch = $this->importService->findDuplicateImport($realPath, $originalName);
            $duplicateFilePayload = $duplicateMatch ? [
                'is_duplicate' => true,
                'filename' => $duplicateMatch['log']->original_filename ?: $duplicateMatch['log']->filename,
                'imported_rows' => (int) $duplicateMatch['log']->imported_rows,
                'uploaded_by' => $duplicateMatch['log']->user?->name ?? 'System',
                'uploaded_at' => $duplicateMatch['log']->created_at?->format('M d, Y h:i A') ?? 'earlier',
                'match_reason' => $duplicateMatch['match_reason'],
            ] : null;

            $reader = $this->importService->createSpreadsheetReader($realPath, $ext);
            $spreadsheet = $reader->load($realPath);
            $worksheet = $spreadsheet->getActiveSheet();
            $highestRow = (int) $worksheet->getHighestRow();

            $detection = $this->importService->detectStartRowAndMapping($worksheet, $programCode);
            $startRow = (int) $detection['start_row'];
            $headerRow = $detection['header_row'];
            $columnMap = $detection['column_map'];
            $sheetMetadata = $this->importService->extractAnnexDMetadata($worksheet, $headerRow);

            $formatCheck = $this->importService->validateTupadFormat($headerRow, $columnMap, $programCode);

            if (! $formatCheck['valid']) {
                $rawSheet = $this->importService->extractRawSheetPreview($worksheet, 60);
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);

                return response()->json([
                    'success' => false,
                    'format_valid' => false,
                    'content_valid' => false,
                    'missing_fields' => $formatCheck['missing_fields'],
                    'has_combined_full_name' => $formatCheck['has_combined_full_name'],
                    'detected_required' => $formatCheck['detected_required'],
                    'detected_optional' => $formatCheck['detected_optional'],
                    'sheet_metadata' => $sheetMetadata,
                    'message' => $formatCheck['message'],
                    'duplicate_file' => $duplicateFilePayload,
                    'header_row' => $headerRow,
                    'program_code' => $programCode,
                    'mapped_columns' => $columnMap,
                    'detected_start_row' => null,
                    'detected_end_row' => null,
                    'total_rows_found' => 0,
                    'valid_rows' => 0,
                    'invalid_rows' => 0,
                    'sample_rows' => [],
                    'preview_rows' => [],
                    'preview_rows_truncated' => false,
                    'raw_sheet' => $rawSheet,
                    'content_issues' => [],
                    'filename' => $originalName,
                ]);
            }

            $contentCheck = $this->importService->validateAndPreviewContent(
                $worksheet,
                $columnMap,
                $startRow,
                null,
                $programCode,
                $sheetMetadata,
                true
            );

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            $contentHash = $contentCheck['content_hash'] ?? null;
            if (! $duplicateMatch && $contentHash) {
                $duplicateMatch = $this->importService->findDuplicateImport($realPath, $originalName, $contentHash);
                $duplicateFilePayload = $duplicateMatch ? [
                    'is_duplicate' => true,
                    'filename' => $duplicateMatch['log']->original_filename ?: $duplicateMatch['log']->filename,
                    'imported_rows' => (int) $duplicateMatch['log']->imported_rows,
                    'uploaded_by' => $duplicateMatch['log']->user?->name ?? 'System',
                    'uploaded_at' => $duplicateMatch['log']->created_at?->format('M d, Y h:i A') ?? 'earlier',
                    'match_reason' => $duplicateMatch['match_reason'],
                ] : null;
            } elseif ($duplicateMatch && $contentHash) {
                $rechecked = $this->importService->findDuplicateImport($realPath, $originalName, $contentHash);
                if ($rechecked) {
                    $duplicateMatch = $rechecked;
                    $duplicateFilePayload['match_reason'] = $rechecked['match_reason'];
                }
            }

            if (! $contentCheck['content_valid']) {
                return response()->json([
                    'success' => false,
                    'format_valid' => true,
                    'content_valid' => false,
                    'missing_fields' => [],
                    'has_combined_full_name' => false,
                    'detected_required' => $formatCheck['detected_required'],
                    'detected_optional' => $formatCheck['detected_optional'],
                    'sheet_metadata' => $sheetMetadata,
                    'duplicate_file' => $duplicateFilePayload,
                    'message' => $contentCheck['message'],
                    'detected_start_row' => $startRow,
                    'detected_end_row' => $contentCheck['detected_end_row'],
                    'total_rows_found' => $contentCheck['total_rows_found'],
                    'valid_rows' => $contentCheck['valid_rows'],
                    'invalid_rows' => $contentCheck['invalid_rows'],
                    'sample_rows' => [],
                    'preview_rows' => $contentCheck['preview_rows'] ?? [],
                    'preview_rows_truncated' => $contentCheck['preview_rows_truncated'] ?? false,
                    'raw_sheet' => null,
                    'content_issues' => $contentCheck['content_issues'],
                    'header_row' => $headerRow,
                    'program_code' => $programCode,
                    'mapped_columns' => $columnMap,
                    'filename' => $originalName,
                ]);
            }

            return response()->json([
                'success' => true,
                'format_valid' => true,
                'content_valid' => true,
                'missing_fields' => [],
                'has_combined_full_name' => false,
                'detected_required' => $formatCheck['detected_required'],
                'detected_optional' => $formatCheck['detected_optional'],
                'sheet_metadata' => $sheetMetadata,
                'duplicate_file' => $duplicateFilePayload,
                'detected_start_row' => $startRow,
                'detected_end_row' => $contentCheck['detected_end_row'],
                'total_rows_found' => $contentCheck['total_rows_found'],
                'valid_rows' => $contentCheck['valid_rows'],
                'invalid_rows' => $contentCheck['invalid_rows'],
                'sample_rows' => $contentCheck['sample_rows'],
                'preview_rows' => $contentCheck['preview_rows'] ?? [],
                'preview_rows_truncated' => $contentCheck['preview_rows_truncated'] ?? false,
                'raw_sheet' => null,
                'content_issues' => $contentCheck['content_issues'],
                'header_row' => $headerRow,
                'program_code' => $programCode,
                'column_profile' => $detection['profile'] ?? null,
                'mapped_columns' => $columnMap,
                'filename' => $originalName,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Spreadsheet preview failed', [
                'filename' => $originalName,
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'format_valid' => false,
                'missing_fields' => [],
                'message' => 'Upload Failed: Unable to read the uploaded file. Please ensure it is a valid, uncorrupted Excel (.xlsx, .xls) or CSV file using the official TUPAD template.',
                'detected_start_row' => null,
                'detected_end_row' => null,
                'total_rows_found' => 0,
                'filename' => $originalName,
            ]);
        }
    }

    public function store(Request $request): RedirectResponse
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv', 'mimes:xlsx,xls,csv,txt', 'max:51200'],
            'program_code' => ['required', 'in:TUPAD,SPES,DILP,GIP'],
            'start_row' => ['nullable', 'integer', 'min:1'],
            'end_row' => ['nullable', 'integer', 'min:1'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'new_project_name' => ['nullable', 'string', 'max:200'],
            'implementation_type' => ['nullable', 'string', Rule::in(ProjectController::IMPLEMENTATION_TYPES)],
            'acp_partner_name' => ['nullable', 'string', 'max:200'],
            'municipality' => ['nullable', 'string', 'max:100'],
            'target_beneficiaries' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'implementation_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ], [
            'file.uploaded' => 'The file failed to upload. Please ensure the file is saved and not locked by another application.',
        ]);

        $file = $request->file('file');
        $programCode = strtoupper((string) $request->input('program_code', 'TUPAD'));
        $originalName = $file->getClientOriginalName();
        $realPath = $file->getRealPath();
        $ext = strtolower($file->getClientOriginalExtension());
        $fileHash = is_readable($realPath) ? (hash_file('sha256', $realPath) ?: null) : null;
        $requestedEndRow = $request->filled('end_row') ? (int) $request->input('end_row') : null;

        // 1. Strict Duplicate File Check FIRST (binary SHA-256 content hash & filename before parsing Excel)
        $duplicateMatch = $this->importService->findDuplicateImport($realPath, $originalName);
        if ($duplicateMatch) {
            $prevLog = $duplicateMatch['log'];
            $prevDate = $prevLog->created_at?->format('M d, Y h:i A') ?? 'earlier';
            $prevName = $prevLog->original_filename ?: $prevLog->filename;

            return back()->withInput()->with(
                'error',
                "Upload Blocked — Duplicate File Detected: '{$originalName}' matches previously imported file '{$prevName}' ({$duplicateMatch['match_reason']}, imported on {$prevDate} with {$prevLog->imported_rows} rows). Re-importing an already uploaded file is not allowed."
            );
        }

        // 2. Load the active sheet ONCE (filtered to A–AD and end_row when supplied) and strictly validate TUPAD format & content
        try {
            $reader = $this->importService->createSpreadsheetReader($realPath, $ext, $requestedEndRow);
            $spreadsheet = $reader->load($realPath);
            $worksheet = $spreadsheet->getActiveSheet();
            $detection = $this->importService->detectStartRowAndMapping($worksheet, $programCode);
            $formatCheck = $this->importService->validateTupadFormat(
                $detection['header_row'],
                $detection['column_map'],
                $programCode
            );

            if (! $formatCheck['valid']) {
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);

                return back()->withInput()->with('error', $formatCheck['message']);
            }

            $sheetMetadata = $this->importService->extractAnnexDMetadata($worksheet, $detection['header_row']);
            $effectiveStartRow = $request->filled('start_row') ? (int) $request->input('start_row') : (int) $detection['start_row'];
            $contentCheck = $this->importService->validateAndPreviewContent(
                $worksheet,
                $detection['column_map'],
                $effectiveStartRow,
                $requestedEndRow,
                $programCode,
                $sheetMetadata
            );

            if (! $contentCheck['content_valid']) {
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);

                return back()->withInput()->with('error', $contentCheck['message']);
            }

            $contentHash = $contentCheck['content_hash'] ?? null;
            $contentDuplicateMatch = $contentHash
                ? $this->importService->findDuplicateImport($realPath, $originalName, $contentHash)
                : null;
            if ($contentDuplicateMatch) {
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);

                $prevLog = $contentDuplicateMatch['log'];
                $prevDate = $prevLog->created_at?->format('M d, Y h:i A') ?? 'earlier';
                $prevName = $prevLog->original_filename ?: $prevLog->filename;

                return back()->withInput()->with(
                    'error',
                    "Upload Blocked — Duplicate File Detected: '{$originalName}' matches previously imported file '{$prevName}' ({$contentDuplicateMatch['match_reason']}, imported on {$prevDate} with {$prevLog->imported_rows} rows). Re-importing an already uploaded file is not allowed."
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Spreadsheet store validation failed', [
                'filename' => $originalName,
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return back()->withInput()->with(
                'error',
                'Upload Failed: Unable to read the uploaded file. Please ensure it is a valid, uncorrupted Excel (.xlsx, .xls) or CSV file using the official TUPAD template.'
            );
        }

        $projectId = null;
        $availmentYear = (int) SystemSetting::get('current_fiscal_year', date('Y'));
        if ($request->filled('project_id')) {
            $project = Project::findOrFail($request->input('project_id'));
            if ($project->program->code !== $programCode) {
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);

                return back()->withInput()->with('error', "Selected project belongs to {$project->program->code}, not {$programCode}.");
            }
            $projectId = $project->id;
            if ($project->year) {
                $availmentYear = (int) $project->year;
            }
        } elseif ($request->filled('new_project_name')) {
            $startDate = $request->input('start_date');
            $year = $startDate ? (int) date('Y', strtotime($startDate)) : $availmentYear;
            $availmentYear = $year;

            $implementationType = $request->input('implementation_type');
            $acpPartnerName = $implementationType === ProjectController::ACP_IMPLEMENTATION_TYPE && $request->filled('acp_partner_name')
                ? trim((string) $request->input('acp_partner_name'))
                : null;

            $projectId = Project::create([
                'program_id' => Program::where('code', $programCode)->value('id'),
                'name' => trim($request->input('new_project_name')),
                'implementation_type' => $implementationType,
                'acp_partner_name' => $acpPartnerName,
                'municipality' => $request->input('municipality'),
                'target_beneficiaries' => $request->filled('target_beneficiaries') ? (int) $request->input('target_beneficiaries') : null,
                'start_date' => $startDate,
                'end_date' => $request->input('end_date'),
                'implementation_days' => $request->filled('implementation_days') ? (int) $request->input('implementation_days') : null,
                'year' => $year,
                'created_by' => $request->user()->id,
            ])->id;
        }

        $filePath = $file->storeAs('imports', time().'_'.$originalName);
        $fullPath = storage_path('app/private/'.$filePath);

        if (! file_exists($fullPath)) {
            $fullPath = storage_path('app/'.$filePath);
        }

        $shouldQueueImport = (bool) config('app.import_queue_enabled', false);
        $bulkThreshold = (int) SystemSetting::get('bulk_import_threshold', 600);
        $validRowsCount = (int) ($contentCheck['valid_rows'] ?? 0);

        if ($shouldQueueImport && ($bulkThreshold <= 0 || $validRowsCount >= $bulkThreshold)) {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            $queuedLog = ImportLog::create([
                'user_id' => $request->user()?->id,
                'project_id' => $projectId,
                'filename' => basename($fullPath),
                'original_filename' => $originalName,
                'file_hash' => $fileHash,
                'content_hash' => $contentHash,
                'status' => 'queued',
                'total_rows' => $validRowsCount,
                'imported_rows' => 0,
                'failed_rows' => 0,
                'error_log' => [],
            ]);

            ProcessBeneficiaryImportJob::dispatch(
                $queuedLog->id,
                $fullPath,
                $originalName,
                $fileHash,
                $contentHash,
                $programCode,
                $request->filled('start_row') ? (int) $request->input('start_row') : null,
                $requestedEndRow,
                $projectId,
                $availmentYear,
                $request->user()?->id
            );

            return redirect()->route('import.show', $queuedLog)
                ->with('success', "Large import ({$validRowsCount} rows) has been queued for background processing. Refresh this page shortly to view results.");
        }

        try {
            $importer = new BeneficiariesImport(
                $programCode,
                $request->filled('start_row') ? (int) $request->input('start_row') : null,
                $requestedEndRow,
                $projectId,
                $availmentYear
            );

            $importLog = $importer->import($fullPath, $originalName, $fileHash, $spreadsheet, $contentHash);

            if ($importLog->failed_rows > 0 && $importLog->imported_rows === 0) {
                return redirect()->route('import.show', $importLog)
                    ->with('error', "Import failed. 0 beneficiaries imported, {$importLog->failed_rows} rows had validation errors.");
            }

            if ($importLog->failed_rows > 0) {
                return redirect()->route('import.show', $importLog)
                    ->with('warning', "Import completed with {$importLog->imported_rows} successful and {$importLog->failed_rows} failed rows.");
            }

            return redirect()->route('import.show', $importLog)
                ->with('success', "Successfully imported {$importLog->imported_rows} beneficiaries.");
        } catch (\Throwable $e) {
            Log::error('Synchronous beneficiary import failed', [
                'filename' => $originalName,
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('import.index')
                ->with('error', 'Import failed due to an unexpected file processing error. Please verify your template and try again.');
        }
    }

    public function show(ImportLog $importLog): View
    {
        $importLog->load('user');

        return view('import.show', compact('importLog'));
    }

    public function destroy(ImportLog $importLog): RedirectResponse
    {
        $projectId = $importLog->project_id;
        $fileHash = $importLog->file_hash;
        $contentHash = $importLog->content_hash;
        $originalName = $importLog->original_filename;

        $importLog->delete();

        // Also clear any older superseded logs for the same project + file so the file can be cleanly re-imported
        if ($projectId !== null && ($fileHash || $contentHash || $originalName)) {
            ImportLog::query()
                ->where('project_id', $projectId)
                ->where(function ($query) use ($fileHash, $contentHash, $originalName) {
                    if ($fileHash) {
                        $query->orWhere('file_hash', $fileHash);
                    }
                    if ($contentHash) {
                        $query->orWhere('content_hash', $contentHash);
                    }
                    if ($originalName) {
                        $query->orWhereRaw('LOWER(original_filename) = ?', [mb_strtolower(trim($originalName))]);
                    }
                })
                ->delete();
        }

        return redirect()->route('import.index')
            ->with('success', 'Import history entry deleted successfully. This file can now be re-imported if needed.');
    }
}
