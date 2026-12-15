<?php

namespace App\Http\Controllers;

use App\Imports\BeneficiariesImport;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\DuplicateFlag;
use App\Models\Program;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Services\BeneficiaryImportService;
use App\Services\DuplicateDetectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProjectController extends Controller
{
    public function __construct(
        protected BeneficiaryImportService $importService,
        protected DuplicateDetectionService $duplicateService
    ) {}

    /**
     * Official list of Bukidnon Municipalities & Cities.
     */
    public const MUNICIPALITIES = [
        'Baungon',
        'Cabanglasan',
        'Damulog',
        'Dangcagan',
        'Don Carlos',
        'Impasugong',
        'Kadingilan',
        'Kalilangan',
        'Kibawe',
        'Kitaotao',
        'Lantapan',
        'Libona',
        'Malaybalay City',
        'Malitbog',
        'Manolo Fortich',
        'Maramag',
        'Pangantucan',
        'Quezon',
        'San Fernando',
        'Sumilao',
        'Talakag',
        'Valencia City',
    ];

    /**
     * Standard DOLE Implementation Type options.
     */
    public const ACP_IMPLEMENTATION_TYPE = 'ACP / Co-Partner (LGU)';

    public const IMPLEMENTATION_TYPES = [
        'Direct Implementation',
        self::ACP_IMPLEMENTATION_TYPE,
    ];

    public function index(Request $request): View
    {
        $programs = Program::enabled()->withCount([
            'projects',
            'beneficiaryPrograms as beneficiaries_count' => fn ($q) => $q->forActiveBeneficiaries(),
            'beneficiaryPrograms as unassigned_count' => fn ($q) => $q->forActiveBeneficiaries()->whereNull('project_id'),
        ])->orderByRaw("CASE code WHEN 'TUPAD' THEN 1 WHEN 'SPES' THEN 2 WHEN 'DILP' THEN 3 WHEN 'GIP' THEN 4 ELSE 5 END")->get();

        $enabledProgramIds = $programs->pluck('id');

        $selected = $request->filled('program')
            ? $programs->firstWhere('code', strtoupper((string) $request->input('program')))
            : (Program::isTupadOnly() ? $programs->first() : null);

        $totalProjectsCount = Project::whereIn('program_id', $enabledProgramIds)->count();
        $totalAssignedBeneficiaries = BeneficiaryProgram::forActiveBeneficiaries()
            ->whereIn('program_id', $enabledProgramIds)
            ->whereNotNull('project_id')
            ->count();

        $availableYears = Project::whereIn('program_id', $enabledProgramIds)
            ->whereNotNull('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn ($y) => (int) $y)
            ->values();

        $projects = Project::with('program')
            ->withCount([
                'beneficiaryPrograms' => fn ($q) => $q->forActiveBeneficiaries(),
            ])
            ->whereIn('program_id', $enabledProgramIds)
            ->when($selected, fn ($q) => $q->where('program_id', $selected->id))
            ->when(
                $request->filled('year') && ctype_digit((string) $request->input('year')),
                fn ($q) => $q->where('year', (int) $request->input('year'))
            )
            ->when($request->input('search'), function ($q, $s) {
                $q->where(function ($sub) use ($s) {
                    $sub->where('name', 'like', "%{$s}%")
                        ->orWhere('implementation_type', 'like', "%{$s}%")
                        ->orWhere('acp_partner_name', 'like', "%{$s}%")
                        ->orWhere('municipality', 'like', "%{$s}%")
                        ->orWhere('year', 'like', "%{$s}%")
                        ->orWhere('description', 'like', "%{$s}%");
                });
            })
            ->latest()
            ->paginate($this->resolvePerPage($request, 10))
            ->withQueryString();

        return view('projects.index', compact('programs', 'selected', 'projects', 'availableYears', 'totalProjectsCount', 'totalAssignedBeneficiaries'));
    }

    public function create(Request $request): View
    {
        $programs = Program::enabled()->orderByRaw("CASE code WHEN 'TUPAD' THEN 1 WHEN 'SPES' THEN 2 WHEN 'DILP' THEN 3 WHEN 'GIP' THEN 4 ELSE 5 END")->get();
        $municipalities = self::MUNICIPALITIES;
        $implementationTypes = self::IMPLEMENTATION_TYPES;

        return view('projects.create', [
            'programs' => $programs,
            'municipalities' => $municipalities,
            'implementationTypes' => $implementationTypes,
            'bulkThreshold' => (int) SystemSetting::get('bulk_import_threshold', 600),
            'selectedProgramId' => $programs->firstWhere('code', strtoupper((string) $request->input('program')))?->id ?? $programs->first()?->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'program_id' => ['required', 'exists:programs,id'],
            'name' => ['required', 'string', 'max:200'],
            'implementation_type' => ['required', 'string', Rule::in(self::IMPLEMENTATION_TYPES)],
            'acp_partner_name' => ['nullable', 'required_if:implementation_type,'.self::ACP_IMPLEMENTATION_TYPE, 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'municipality' => ['required', 'string', 'max:100'],
            'target_beneficiaries' => ['required', 'integer', 'min:1', 'max:100000'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'implementation_days' => ['required', 'integer', 'min:1', 'max:365'],
            'file' => ['nullable', 'file', 'extensions:xlsx,xls,csv', 'mimes:xlsx,xls,csv,txt', 'max:51200'],
            'start_row' => ['nullable', 'integer', 'min:1'],
            'end_row' => ['nullable', 'integer', 'min:1'],
        ], [
            'acp_partner_name.required_if' => 'Please specify the ACP / Co-Partner / Third-Party Name when selecting ACP / Co-Partner (LGU).',
            'file.uploaded' => 'The file failed to upload. Please ensure the file is saved and not locked by another application.',
        ]);

        $projectData = collect($data)->only([
            'program_id',
            'name',
            'implementation_type',
            'acp_partner_name',
            'description',
            'municipality',
            'target_beneficiaries',
            'year',
            'start_date',
            'end_date',
            'implementation_days',
        ])->all();

        $projectData['acp_partner_name'] = ($projectData['implementation_type'] ?? null) === self::ACP_IMPLEMENTATION_TYPE
            ? (filled($projectData['acp_partner_name'] ?? null) ? trim((string) $projectData['acp_partner_name']) : null)
            : null;

        if (! $request->hasFile('file')) {
            $project = Project::create($projectData + ['created_by' => $request->user()->id]);

            return redirect()->route('projects.show', $project)->with('success', 'Project created successfully.');
        }

        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $file = $request->file('file');
        $program = Program::findOrFail($projectData['program_id']);
        $programCode = strtoupper((string) $program->code);
        $originalName = $file->getClientOriginalName();
        $realPath = $file->getRealPath();
        $ext = strtolower($file->getClientOriginalExtension());
        $fileHash = is_readable($realPath) ? (hash_file('sha256', $realPath) ?: null) : null;
        $requestedEndRow = $request->filled('end_row') ? (int) $request->input('end_row') : null;

        // 1. Strict Duplicate File Check BEFORE creating the project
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

        // 2. Load the active sheet ONCE and strictly validate TUPAD Annex D format & content BEFORE creating the project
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
            return back()->withInput()->with(
                'error',
                'Upload Failed: Unable to read the uploaded file ('.$e->getMessage().'). Please use the official TUPAD Excel/CSV template.'
            );
        }

        // Auto-fill target_beneficiaries from verified sheet row count if left blank
        if (empty($projectData['target_beneficiaries']) && ($contentCheck['total_rows_found'] ?? 0) > 0) {
            $projectData['target_beneficiaries'] = (int) $contentCheck['total_rows_found'];
        }

        $project = Project::create($projectData + ['created_by' => $request->user()->id]);
        $availmentYear = (int) ($project->year ?: SystemSetting::get('current_fiscal_year', date('Y')));

        $filePath = $file->storeAs('imports', time().'_'.$originalName);
        $fullPath = storage_path('app/private/'.$filePath);
        if (! file_exists($fullPath)) {
            $fullPath = storage_path('app/'.$filePath);
        }

        try {
            $importer = new BeneficiariesImport(
                $programCode,
                $request->filled('start_row') ? (int) $request->input('start_row') : null,
                $requestedEndRow,
                $project->id,
                $availmentYear
            );

            $importLog = $importer->import($fullPath, $originalName, $fileHash, $spreadsheet, $contentHash);

            if ($importLog->failed_rows > 0 && $importLog->imported_rows === 0) {
                return redirect()->route('projects.show', $project)
                    ->with('error', "Project created, but 0 beneficiaries were imported ({$importLog->failed_rows} rows had validation errors).");
            }

            if ($importLog->failed_rows > 0) {
                return redirect()->route('projects.show', $project)
                    ->with('warning', "Project created with {$importLog->imported_rows} imported beneficiaries ({$importLog->failed_rows} rows failed validation).");
            }

            return redirect()->route('projects.show', $project)
                ->with('success', "Project created and {$importLog->imported_rows} beneficiaries imported successfully.");
        } catch (\Throwable $e) {
            return redirect()->route('projects.show', $project)
                ->with('error', 'Project created, but Excel import failed: '.$e->getMessage());
        }
    }

    public function edit(Project $project): View
    {
        $project->load('program');
        $programs = Program::enabled()->orderByRaw("CASE code WHEN 'TUPAD' THEN 1 WHEN 'SPES' THEN 2 WHEN 'DILP' THEN 3 WHEN 'GIP' THEN 4 ELSE 5 END")->get();
        $municipalities = self::MUNICIPALITIES;
        $implementationTypes = self::IMPLEMENTATION_TYPES;

        return view('projects.edit', compact('project', 'programs', 'municipalities', 'implementationTypes'));
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'program_id' => ['required', 'exists:programs,id'],
            'name' => ['required', 'string', 'max:200'],
            'implementation_type' => ['nullable', 'string', Rule::in(self::IMPLEMENTATION_TYPES)],
            'acp_partner_name' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'municipality' => ['nullable', 'string', 'max:100'],
            'target_beneficiaries' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'implementation_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $data['acp_partner_name'] = ($data['implementation_type'] ?? null) === self::ACP_IMPLEMENTATION_TYPE
            ? (filled($data['acp_partner_name'] ?? null) ? trim((string) $data['acp_partner_name']) : null)
            : null;

        $project->update($data);

        return redirect()->route('projects.show', $project)->with('success', 'Project details and implementation dates updated successfully.');
    }

    public function show(Request $request, Project $project): View
    {
        $project->load('program');

        // Extract distinct barangays with counts for beneficiaries enrolled in this project
        $availableBarangays = Beneficiary::whereIn('id', function ($query) use ($project) {
            $query->select('beneficiary_id')
                ->from('beneficiary_programs')
                ->where('project_id', $project->id)
                ->whereNull('deleted_at');
        })
            ->whereNotNull('barangay')
            ->where('barangay', '!=', '')
            ->select('barangay')
            ->selectRaw('count(*) as count')
            ->groupBy('barangay')
            ->orderBy('barangay')
            ->get();

        $selectedBarangay = $request->input('barangay');
        $selectedStatus = $request->input('status');

        $statusCounts = [
            'all' => $project->beneficiaryPrograms()->forActiveBeneficiaries()->count(),
            'approved' => $project->beneficiaryPrograms()->forActiveBeneficiaries()->where('status', 'approved')->count(),
            'pending' => $project->beneficiaryPrograms()->forActiveBeneficiaries()->where('status', 'pending')->count(),
        ];

        $members = $project->beneficiaryPrograms()
            ->with(['beneficiary', 'program'])
            ->when($selectedStatus, fn ($q, $status) => $q->where('status', $status))
            ->whereHas('beneficiary', function ($q) use ($request, $selectedBarangay) {
                if ($selectedBarangay) {
                    $trimmedBrgy = trim((string) $selectedBarangay);
                    $q->where(function ($bq) use ($trimmedBrgy) {
                        $bq->where('barangay', $trimmedBrgy)
                            ->orWhereRaw('LOWER(TRIM(barangay)) = ?', [strtolower($trimmedBrgy)]);
                    });
                }

                if ($search = trim((string) $request->input('search'))) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('full_name', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('government_id_number', 'like', "%{$search}%")
                            ->orWhere('contact_number', 'like', "%{$search}%")
                            ->orWhere('barangay', 'like', "%{$search}%")
                            ->orWhere('municipality', 'like', "%{$search}%");
                    });
                }
            })
            ->latest()
            ->paginate($this->resolvePerPage($request, 10))
            ->withQueryString();

        return view('projects.show', compact('project', 'members', 'availableBarangays', 'selectedBarangay', 'selectedStatus', 'statusCounts'));
    }

    public function destroy(Project $project): RedirectResponse
    {
        $projectId = $project->id;
        $projectName = $project->name;
        $archivedBeneficiariesCount = 0;
        $keptActiveCount = 0;
        $archivedEnrollmentsCount = 0;

        DB::transaction(function () use ($project, &$archivedBeneficiariesCount, &$keptActiveCount, &$archivedEnrollmentsCount): void {
            $projectBeneficiaryIds = $project->beneficiaryPrograms()
                ->distinct()
                ->pluck('beneficiary_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            // Soft-delete all active enrollments linked to this project
            $archivedEnrollmentsCount = $project->beneficiaryPrograms()->delete();

            if (! empty($projectBeneficiaryIds)) {
                // Safeguard: keep returning beneficiaries active if they still belong to another active project/enrollment
                $sharedBeneficiaryIds = BeneficiaryProgram::query()
                    ->whereIn('beneficiary_id', $projectBeneficiaryIds)
                    ->distinct()
                    ->pluck('beneficiary_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                $exclusiveBeneficiaryIds = array_values(array_diff($projectBeneficiaryIds, $sharedBeneficiaryIds));
                $keptActiveCount = count($sharedBeneficiaryIds);

                if (! empty($exclusiveBeneficiaryIds)) {
                    $archivedBeneficiariesCount = Beneficiary::whereIn('id', $exclusiveBeneficiaryIds)->delete();
                }
            }

            // Soft-delete the project (ImportLogs remain linked for restore, while duplicate-file check sees project as inactive)
            $project->delete();
        });

        AuditLog::log([
            'action' => 'archive',
            'model_type' => Project::class,
            'model_id' => $projectId,
            'description' => "Archived project '{$projectName}' ({$archivedEnrollmentsCount} enrollment(s) archived, {$archivedBeneficiariesCount} exclusive beneficiary(ies) archived, {$keptActiveCount} returning beneficiary(ies) kept active)",
        ]);

        $details = [];
        if ($archivedBeneficiariesCount > 0) {
            $details[] = "{$archivedBeneficiariesCount} exclusive beneficiary record(s) moved to Archives";
        }
        if ($keptActiveCount > 0) {
            $details[] = "{$keptActiveCount} returning beneficiary record(s) kept active in other project(s)";
        }
        $detailSuffix = ! empty($details) ? ' ('.implode('; ', $details).')' : '';

        return redirect()->route('projects.index')
            ->with('success', "Project '{$projectName}' moved to Archives{$detailSuffix}. You can restore or permanently delete it in Archives, and its Excel file can now be re-imported.");
    }

    /**
     * Restore a soft-deleted project along with its archived enrollments and exclusive beneficiaries.
     */
    public function restore(int|string $id): RedirectResponse
    {
        $project = Project::onlyTrashed()->findOrFail($id);
        $projectName = $project->name;
        $restoredEnrollmentsCount = 0;
        $restoredBeneficiaryIds = [];

        DB::transaction(function () use ($project, &$restoredEnrollmentsCount, &$restoredBeneficiaryIds): void {
            $project->restore();

            $trashedBeneficiaryIds = BeneficiaryProgram::onlyTrashed()
                ->where('project_id', $project->id)
                ->distinct()
                ->pluck('beneficiary_id')
                ->map(fn ($beneficiaryId) => (int) $beneficiaryId)
                ->all();

            $restoredEnrollmentsCount = BeneficiaryProgram::onlyTrashed()
                ->where('project_id', $project->id)
                ->restore();

            if (! empty($trashedBeneficiaryIds)) {
                $restoredBeneficiaryIds = Beneficiary::onlyTrashed()
                    ->whereIn('id', $trashedBeneficiaryIds)
                    ->pluck('id')
                    ->map(fn ($beneficiaryId) => (int) $beneficiaryId)
                    ->all();

                if (! empty($restoredBeneficiaryIds)) {
                    Beneficiary::onlyTrashed()->whereIn('id', $restoredBeneficiaryIds)->restore();
                }
            }
        });

        $flaggedCount = 0;
        if (! empty($restoredBeneficiaryIds)) {
            $scan = $this->duplicateService->scanBeneficiariesForDuplicates($restoredBeneficiaryIds);
            $flaggedCount = $scan['new_flags'] + $scan['updated_flags'];
        }

        $restoredBeneficiariesCount = count($restoredBeneficiaryIds);

        AuditLog::log([
            'action' => 'restore',
            'model_type' => Project::class,
            'model_id' => $project->id,
            'description' => "Restored archived project '{$projectName}' ({$restoredEnrollmentsCount} enrollment(s) and {$restoredBeneficiariesCount} beneficiary(ies) restored)".($flaggedCount > 0 ? " ({$flaggedCount} duplicate flag(s) detected)" : ''),
        ]);

        $message = "Project '{$projectName}' restored successfully ({$restoredBeneficiariesCount} archived beneficiary record(s) and {$restoredEnrollmentsCount} enrollment link(s) restored).";
        if ($flaggedCount > 0) {
            $message .= " {$flaggedCount} duplicate flag(s) detected and queued in Duplicate Flags.";
        }

        return redirect()->route('beneficiaries.archived', ['tab' => 'projects'])
            ->with('success', $message);
    }

    /**
     * Permanently delete a soft-deleted project, its enrollment links, import logs,
     * and any archived beneficiaries who belong exclusively to it.
     */
    public function forceDelete(int|string $id): RedirectResponse
    {
        $project = Project::onlyTrashed()->findOrFail($id);
        $projectId = $project->id;
        $projectName = $project->name;
        $purgedBeneficiariesCount = 0;
        $keptSharedCount = 0;
        $purgedEnrollmentsCount = 0;

        DB::transaction(function () use ($project, &$purgedBeneficiariesCount, &$keptSharedCount, &$purgedEnrollmentsCount): void {
            $projectBeneficiaryIds = BeneficiaryProgram::withTrashed()
                ->where('project_id', $project->id)
                ->distinct()
                ->pluck('beneficiary_id')
                ->map(fn ($beneficiaryId) => (int) $beneficiaryId)
                ->all();

            // Permanently remove all enrollment links belonging to this deleted project
            $purgedEnrollmentsCount = BeneficiaryProgram::withTrashed()
                ->where('project_id', $project->id)
                ->forceDelete();

            if (! empty($projectBeneficiaryIds)) {
                // Safeguard: preserve beneficiaries who still have enrollments in other active or archived projects
                $stillLinkedIds = BeneficiaryProgram::withTrashed()
                    ->whereIn('beneficiary_id', $projectBeneficiaryIds)
                    ->distinct()
                    ->pluck('beneficiary_id')
                    ->map(fn ($beneficiaryId) => (int) $beneficiaryId)
                    ->all();

                $keptSharedCount = count($stillLinkedIds);
                $exclusiveIds = array_values(array_diff($projectBeneficiaryIds, $stillLinkedIds));

                if (! empty($exclusiveIds)) {
                    $toPurge = Beneficiary::onlyTrashed()->whereIn('id', $exclusiveIds)->get();
                    foreach ($toPurge as $beneficiary) {
                        $beneficiary->duplicateFlags()->delete();
                        $beneficiary->matchedDuplicateFlags()->delete();
                        $beneficiary->forceDelete();
                    }
                    $purgedBeneficiariesCount = $toPurge->count();
                }
            }

            if (Beneficiary::withTrashed()->count() === 0) {
                DuplicateFlag::query()->delete();
            }

            // Clear associated import logs so the project's Excel file can be re-imported cleanly
            $legacyLog = $project->resolveLatestImportLog();
            $project->importLogs()->delete();
            if ($legacyLog && $legacyLog->exists) {
                $legacyLog->delete();
            }

            $project->forceDelete();
        });

        AuditLog::log([
            'action' => 'permanent_delete',
            'model_type' => Project::class,
            'model_id' => $projectId,
            'description' => "Permanently deleted archived project '{$projectName}' ({$purgedEnrollmentsCount} enrollment(s) and {$purgedBeneficiariesCount} exclusive beneficiary(ies) purged; {$keptSharedCount} shared beneficiary(ies) preserved)",
        ]);

        $message = "Project '{$projectName}' and {$purgedBeneficiariesCount} exclusive archived beneficiary record(s) have been permanently deleted.";
        if ($keptSharedCount > 0) {
            $message .= " {$keptSharedCount} shared beneficiary record(s) in other project(s) were preserved.";
        }

        return redirect()->route('beneficiaries.archived', ['tab' => 'projects'])
            ->with('success', $message);
    }

    /**
     * Return parsed spreadsheet content for the project's uploaded Excel/CSV file (or enrolled masterlist fallback).
     */
    public function filePreview(Project $project): JsonResponse
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $project->load('program');
        $programCode = strtoupper((string) ($project->program?->code ?? 'TUPAD'));
        $importLog = $project->resolveLatestImportLog();
        $filePath = $importLog?->resolvedFilePath();

        if ($importLog && $filePath) {
            $originalName = $importLog->original_filename ?: basename($filePath);
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

            try {
                $reader = $this->importService->createSpreadsheetReader($filePath, $ext);
                $spreadsheet = $reader->load($filePath);
                $worksheet = $spreadsheet->getActiveSheet();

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
                        'success' => true,
                        'source' => 'uploaded_file',
                        'filename' => $originalName,
                        'uploaded_at' => $importLog->created_at?->format('M d, Y h:i A'),
                        'download_url' => route('projects.file-download', $project),
                        'header_row' => $headerRow,
                        'sheet_metadata' => $sheetMetadata,
                        'total_rows_found' => 0,
                        'valid_rows' => 0,
                        'invalid_rows' => 0,
                        'preview_rows' => [],
                        'preview_rows_truncated' => false,
                        'raw_sheet' => $rawSheet,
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

                return response()->json([
                    'success' => true,
                    'source' => 'uploaded_file',
                    'filename' => $originalName,
                    'uploaded_at' => $importLog->created_at?->format('M d, Y h:i A'),
                    'download_url' => route('projects.file-download', $project),
                    'header_row' => $headerRow,
                    'sheet_metadata' => $sheetMetadata,
                    'total_rows_found' => $contentCheck['total_rows_found'],
                    'valid_rows' => $contentCheck['valid_rows'],
                    'invalid_rows' => $contentCheck['invalid_rows'],
                    'preview_rows' => $contentCheck['preview_rows'] ?? [],
                    'preview_rows_truncated' => $contentCheck['preview_rows_truncated'] ?? false,
                    'raw_sheet' => null,
                ]);
            } catch (\Throwable) {
                // Fall back to enrolled masterlist view if stored file cannot be parsed
            }
        }

        // Fallback: build spreadsheet-style preview from active enrolled beneficiaries in this project
        $maxRows = 2000;
        $totalActive = $project->beneficiaryPrograms()->forActiveBeneficiaries()->count();
        $records = $project->beneficiaryPrograms()
            ->forActiveBeneficiaries()
            ->with(['beneficiary', 'tupadProfile'])
            ->orderBy('id')
            ->limit($maxRows)
            ->get();

        $previewRows = [];
        foreach ($records as $index => $bp) {
            $b = $bp->beneficiary;
            if (! $b) {
                continue;
            }
            $profile = $bp->tupadProfile;
            $previewRows[] = [
                'row' => $index + 1,
                'no' => (string) ($index + 1),
                'last_name' => (string) ($b->last_name ?? ''),
                'first_name' => (string) ($b->first_name ?? ''),
                'middle_name' => (string) ($b->middle_name ?? ''),
                'extension' => (string) ($b->suffix ?? ''),
                'birthdate' => $b->date_of_birth?->format('Y-m-d') ?? '',
                'sex' => (string) ($b->sex ?? ''),
                'civil_status' => (string) ($b->civil_status ?? ''),
                'barangay' => (string) ($b->barangay ?? ''),
                'municipality' => (string) ($b->municipality ?? ''),
                'id_type' => (string) ($b->government_id_type ?? ''),
                'id_number' => (string) ($b->government_id_number ?? ''),
                'contact' => (string) ($b->contact_number ?? ''),
                'dependent' => (string) ($profile?->dependent_name ?? ''),
                'status' => 'valid',
                'issue' => null,
            ];
        }

        return response()->json([
            'success' => true,
            'source' => 'enrolled_roster',
            'filename' => $project->name.' (Enrolled Masterlist)',
            'uploaded_at' => $project->created_at?->format('M d, Y h:i A'),
            'download_url' => null,
            'header_row' => '—',
            'sheet_metadata' => [
                'municipality' => $project->municipality,
            ],
            'total_rows_found' => $totalActive,
            'valid_rows' => count($previewRows),
            'invalid_rows' => 0,
            'preview_rows' => $previewRows,
            'preview_rows_truncated' => $totalActive > $maxRows,
            'raw_sheet' => null,
        ]);
    }

    /**
     * Download the original uploaded Excel/CSV file associated with a project.
     */
    public function downloadFile(Project $project): BinaryFileResponse
    {
        $importLog = $project->resolveLatestImportLog();
        $filePath = $importLog?->resolvedFilePath();

        if (! $importLog || ! $filePath) {
            abort(404, 'Original uploaded file is not available for this project.');
        }

        return response()->download($filePath, $importLog->original_filename ?: basename($filePath));
    }
}
