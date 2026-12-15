<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBeneficiaryRequest;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\DilpGroup;
use App\Models\DuplicateFlag;
use App\Models\Program;
use App\Models\Project;
use App\Models\TupadProfile;
use App\Services\DuplicateDetectionService;
use App\Services\EligibilityService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BeneficiaryController extends Controller
{
    public function __construct(
        protected DuplicateDetectionService $duplicateService,
        protected EligibilityService $eligibilityService
    ) {}

    public function index(Request $request): View
    {
        $query = Beneficiary::with([
            'beneficiaryPrograms.program',
            'beneficiaryPrograms.project:id,name,year,implementation_type,acp_partner_name',
            'creator',
            'duplicateFlags' => fn ($q) => $q->activeRecords(),
            'matchedDuplicateFlags' => fn ($q) => $q->activeRecords(),
        ]);

        $this->applyIndexFilters($query, $request);

        // Sorting
        $sortField = $request->input('sort', 'created_at');
        $sortDir = $request->input('dir', 'desc');
        $allowedSorts = ['full_name', 'last_name', 'date_of_birth', 'municipality', 'created_at'];

        if (in_array($sortField, $allowedSorts)) {
            $query->orderBy($sortField, $sortDir === 'asc' ? 'asc' : 'desc');
        }

        $perPage = $this->resolvePerPage($request, 10);
        $beneficiaries = $query->paginate($perPage)->withQueryString();

        // Get filter dropdown datasets
        $programs = Program::enabled()->get();
        $projects = Project::query()
            ->whereIn('program_id', $programs->pluck('id'))
            ->orderByDesc('year')
            ->orderBy('name')
            ->get(['id', 'name', 'year', 'municipality']);
        $availableYears = $this->resolveAvailableYears();
        $municipalities = Beneficiary::distinct()
            ->whereNotNull('municipality')
            ->where('municipality', '!=', '')
            ->pluck('municipality')
            ->sort()
            ->values();

        return view('beneficiaries.index', compact('beneficiaries', 'programs', 'projects', 'availableYears', 'municipalities'));
    }

    /**
     * Shared filter query logic for Beneficiaries Masterlist index & "Select overall" bulk archive.
     *
     * @param  Builder<Beneficiary>  $query
     */
    private function applyIndexFilters(Builder $query, Request $request): void
    {
        // 1. Search by name, government ID, contact number, or address/location
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('government_id_number', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%")
                    ->orWhere('barangay', 'like', "%{$search}%")
                    ->orWhere('municipality', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        // 2. Filter by Program
        if ($programCode = trim((string) $request->input('program'))) {
            $query->whereHas('beneficiaryPrograms.program', function ($q) use ($programCode) {
                $q->where('code', $programCode);
            });
        }

        // 2b. Filter by Year (availment year or linked project year)
        if ($year = trim((string) $request->input('year'))) {
            if (ctype_digit($year)) {
                $yearInt = (int) $year;
                $query->whereHas('beneficiaryPrograms', function ($q) use ($yearInt) {
                    $q->where('availment_year', $yearInt)
                        ->orWhereHas('project', fn ($pq) => $pq->where('year', $yearInt));
                });
            }
        }

        // 2c. Filter by Project / Implementation
        if ($projectId = trim((string) $request->input('project_id'))) {
            if ($projectId === 'unassigned') {
                $query->whereDoesntHave('beneficiaryPrograms', function ($q) {
                    $q->whereNotNull('project_id');
                });
            } elseif (ctype_digit($projectId)) {
                $query->whereHas('beneficiaryPrograms', function ($q) use ($projectId) {
                    $q->where('project_id', (int) $projectId);
                });
            }
        }

        // 3. Filter by Municipality (case-insensitive)
        if ($municipality = trim((string) $request->input('municipality'))) {
            $query->where(function ($q) use ($municipality) {
                $q->where('municipality', $municipality)
                    ->orWhereRaw('LOWER(TRIM(municipality)) = ?', [strtolower($municipality)]);
            });
        }

        // 4. Filter by Barangay (case-insensitive)
        if ($barangay = trim((string) $request->input('barangay'))) {
            $query->where(function ($q) use ($barangay) {
                $q->where('barangay', $barangay)
                    ->orWhereRaw('LOWER(TRIM(barangay)) = ?', [strtolower($barangay)]);
            });
        }

        // 5. Filter by Sector (Senior 60+ honors both flag and DOB age)
        if ($sector = $request->input('sector')) {
            if ($sector === 'senior') {
                $seniorCutoff = Carbon::now()->subYears(60)->endOfDay();
                $query->where(function ($q) use ($seniorCutoff) {
                    $q->where('is_senior_citizen', true)
                        ->orWhere('date_of_birth', '<=', $seniorCutoff);
                });
            } elseif ($sector === 'pwd') {
                $query->where('is_pwd', true);
            } elseif ($sector === 'student') {
                $query->where('is_student', true);
            }
        }

        // 6. Filter by Pending Duplicate Flags
        if ($request->boolean('has_duplicates')) {
            $query->where(function ($q) {
                $q->whereHas('duplicateFlags', fn ($dq) => $dq->activeRecords()->where('status', 'pending'))
                    ->orWhereHas('matchedDuplicateFlags', fn ($mq) => $mq->activeRecords()->where('status', 'pending'));
            });
        }

        // 7. Filter by Date range
        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('created_at', '<=', $dateTo);
        }
    }

    public function create(): View
    {
        $programs = Program::enabled()->get();
        $dilpGroups = DilpGroup::all();
        $municipalities = $this->getBukidnonMunicipalities();

        return view('beneficiaries.create', compact('programs', 'dilpGroups', 'municipalities'));
    }

    /**
     * Check duplicate status via AJAX before submitting form.
     */
    public function checkDuplicate(Request $request): JsonResponse
    {
        try {
            $data = $request->all();
            if (isset($data['first_name'])) {
                $data['first_name'] = trim($data['first_name']);
            }
            if (isset($data['last_name'])) {
                $data['last_name'] = trim($data['last_name']);
            }
            if (isset($data['middle_name'])) {
                $data['middle_name'] = trim($data['middle_name']);
            }

            $dupResult = $this->duplicateService->checkDuplicates($data, $request->input('exclude_id'));
            $householdResult = $this->duplicateService->checkHouseholdDuplicates($data, $request->input('exclude_id'));

            $allFlags = array_merge($dupResult['flags'], $householdResult['flags']);
            $hasDuplicates = count($allFlags) > 0;
            $maxScore = 0;
            foreach ($allFlags as $flag) {
                if (($flag['match_score'] ?? 0) > $maxScore) {
                    $maxScore = $flag['match_score'];
                }
            }

            $isCalamityOverride = filter_var($data['is_calamity_override'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $programCode = strtoupper($data['program_code'] ?? 'TUPAD');
            $availYear = (int) ($data['availment_year'] ?? date('Y'));

            // Check if any match already availed in THIS program in the current year
            $sameYearMatch = null;
            foreach ($dupResult['flags'] as $flag) {
                if (! empty($flag['same_program_current_year']) || isset($flag['matched_fields']['same_program'])) {
                    $sameYearMatch = $flag;
                    break;
                }
            }

            if ($sameYearMatch && ! $isCalamityOverride) {
                return response()->json([
                    'success' => false,
                    'status' => 'same_year_conflict',
                    'code' => 'SAME_YEAR_AVAILMENT_BLOCKED',
                    'message' => "Beneficiary has already availed of {$programCode} for calendar year {$availYear}.",
                    'has_duplicates' => true,
                    'is_same_year_conflict' => true,
                    'existing_beneficiary_id' => $sameYearMatch['matched_beneficiary_id'] ?? null,
                    'existing_beneficiary_name' => $sameYearMatch['matched_beneficiary_name'] ?? ($sameYearMatch['matched_beneficiary'] ? $sameYearMatch['matched_beneficiary']->full_name : null),
                    'existing_dob' => $sameYearMatch['existing_dob'] ?? null,
                    'input_dob' => $sameYearMatch['input_dob'] ?? null,
                    'last_availment' => $sameYearMatch['last_availment'] ?? "{$programCode} {$availYear}",
                    'flags' => $allFlags,
                    'duplicates' => $allFlags,
                    'max_score' => $maxScore,
                    'is_exact' => $dupResult['is_exact'] ?? false,
                    'cross_program_conflicts' => $dupResult['cross_program_conflicts'] ?? [],
                ], 409);
            }

            // Run eligibility checks to catch household limits and all policy restrictions
            $eligibilityErrors = $this->eligibilityService->validateEligibility($data);

            if (! empty($eligibilityErrors)) {
                if (isset($eligibilityErrors['household_limit'])) {
                    $inputAddress = trim($data['address'] ?? '');
                    $inputBarangay = trim($data['barangay'] ?? '');
                    $householdMatches = Beneficiary::with('beneficiaryPrograms.program')
                        ->whereRaw('LOWER(TRIM(barangay)) = ?', [mb_strtolower($inputBarangay)])
                        ->whereRaw('LOWER(TRIM(address)) = ?', [mb_strtolower($inputAddress)])
                        ->get();

                    foreach ($householdMatches as $hm) {
                        $allFlags[] = [
                            'matched_beneficiary' => $hm,
                            'matched_beneficiary_id' => $hm->id,
                            'matched_beneficiary_name' => (string) $hm->full_name,
                            'full_name' => (string) $hm->full_name,
                            'last_name' => (string) $hm->last_name,
                            'first_name' => (string) $hm->first_name,
                            'existing_dob' => $hm->date_of_birth ? $hm->date_of_birth->format('Y-m-d') : null,
                            'date_of_birth' => $hm->date_of_birth ? $hm->date_of_birth->format('Y-m-d') : null,
                            'existing_address' => $hm->address,
                            'address' => $hm->address,
                            'existing_barangay' => $hm->barangay,
                            'barangay' => $hm->barangay,
                            'existing_municipality' => $hm->municipality,
                            'municipality' => $hm->municipality,
                            'input_dob' => $data['date_of_birth'] ?? null,
                            'match_score' => 85,
                            'match_type' => 'high',
                            'is_household_match' => true,
                            'matched_fields' => [
                                'household' => "Household Limit: Same Barangay ({$hm->barangay}) & Address ({$hm->address}) enrolled in {$availYear}",
                            ],
                            'is_exact_name_match' => false,
                            'is_same_name_diff_dob' => false,
                            'is_same_name_diff_identity' => false,
                            'is_returning_beneficiary' => false,
                            'last_availment' => "TUPAD {$availYear}",
                        ];
                    }

                    return response()->json([
                        'success' => false,
                        'status' => 'household_limit_detected',
                        'code' => 'HOUSEHOLD_LIMIT_WARNING',
                        'message' => $eligibilityErrors['household_limit'],
                        'has_duplicates' => true,
                        'is_household_limit' => true,
                        'existing_beneficiary_id' => $householdMatches->first()?->id,
                        'existing_beneficiary_name' => $householdMatches->first()?->full_name,
                        'flags' => $allFlags,
                        'duplicates' => $allFlags,
                        'max_score' => 85,
                        'is_exact' => false,
                        'cross_program_conflicts' => $dupResult['cross_program_conflicts'] ?? [],
                    ], 409);
                }

                $firstMsg = reset($eligibilityErrors);

                return response()->json([
                    'success' => false,
                    'status' => 'eligibility_restriction',
                    'code' => 'ELIGIBILITY_RESTRICTION',
                    'message' => $firstMsg,
                    'has_duplicates' => $hasDuplicates,
                    'is_eligibility_conflict' => true,
                    'eligibility_errors' => array_values($eligibilityErrors),
                    'flags' => $allFlags,
                    'duplicates' => $allFlags,
                    'max_score' => $maxScore,
                    'is_exact' => $dupResult['is_exact'] ?? false,
                    'cross_program_conflicts' => $dupResult['cross_program_conflicts'] ?? [],
                ], 409);
            }

            $isReturning = $dupResult['is_returning_beneficiary'] ?? false;
            $returningMatch = $dupResult['returning_match'] ?? null;
            $isSameNameDiffIdentity = $dupResult['is_same_name_diff_identity'] ?? false;
            $topMatch = $dupResult['top_match'] ?? ($dupResult['flags'][0] ?? null);

            if ($hasDuplicates) {
                $status = 'duplicate_detected';
                $code = 'DUPLICATE_ENTRY';
                $message = 'Potential duplicate beneficiary or household match detected.';

                if ($isReturning) {
                    $status = 'returning_beneficiary_detected';
                    $code = 'RETURNING_BENEFICIARY';
                    $message = 'Existing profile found for returning beneficiary.';
                } elseif ($isSameNameDiffIdentity && $topMatch) {
                    $status = 'same_name_detected';
                    $code = 'SAME_NAME_RECORD';
                    $message = sprintf(
                        'An existing beneficiary named "%s" already exists in the system (DOB: %s vs Entered: %s). Please verify if this is an encoding typo or two distinct individuals.',
                        $topMatch['matched_beneficiary_name'] ?? 'Existing Record',
                        $topMatch['existing_dob'] ?? 'N/A',
                        $topMatch['input_dob'] ?? 'N/A'
                    );
                }

                return response()->json([
                    'success' => false,
                    'status' => $status,
                    'code' => $code,
                    'message' => $message,
                    'has_duplicates' => true,
                    'is_returning_beneficiary' => $isReturning,
                    'is_same_name_diff_identity' => $isSameNameDiffIdentity,
                    'existing_beneficiary_id' => $topMatch ? $topMatch['matched_beneficiary_id'] : null,
                    'existing_beneficiary_name' => $topMatch ? $topMatch['matched_beneficiary_name'] : null,
                    'existing_dob' => $topMatch['existing_dob'] ?? null,
                    'input_dob' => $topMatch['input_dob'] ?? null,
                    'last_availment' => $topMatch['last_availment'] ?? null,
                    'flags' => $allFlags,
                    'duplicates' => $allFlags,
                    'max_score' => $maxScore,
                    'is_exact' => $dupResult['is_exact'] ?? false,
                    'cross_program_conflicts' => $dupResult['cross_program_conflicts'] ?? [],
                ], 409);
            }

            return response()->json([
                'success' => true,
                'has_duplicates' => false,
                'flags' => [],
                'duplicates' => [],
                'max_score' => 0,
                'is_exact' => false,
                'cross_program_conflicts' => [],
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'code' => 'CHECK_DUPLICATE_ERROR',
                'message' => 'An error occurred during duplicate check: '.$e->getMessage(),
            ], 500);
        }
    }

    public function store(StoreBeneficiaryRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $existingBeneficiaryId = $request->input('existing_beneficiary_id');

        // Standardise municipality casing so the dashboard GROUP BY charts don't
        // split "VALENCIA CITY" and "Valencia City" into separate bars.
        if (! empty($data['municipality'])) {
            $data['municipality'] = Beneficiary::canonicalMunicipality($data['municipality']);
        }

        // Handle Linking to Existing Master Profile
        if (! empty($existingBeneficiaryId)) {
            $beneficiary = Beneficiary::findOrFail($existingBeneficiaryId);

            // 1. Eligibility Check for existing beneficiary
            $eligibilityErrors = $this->eligibilityService->validateEligibility($data, $beneficiary);
            if (! empty($eligibilityErrors)) {
                if ($request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'status' => 'eligibility_failed',
                        'message' => reset($eligibilityErrors),
                        'errors' => $eligibilityErrors,
                    ], 422);
                }

                return back()->withErrors($eligibilityErrors)->withInput();
            }

            DB::beginTransaction();
            try {
                // Update master profile with any updated details
                $beneficiary->update([
                    'contact_number' => $data['contact_number'] ?? $beneficiary->contact_number,
                    'address' => $data['address'] ?? $beneficiary->address,
                    'barangay' => $data['barangay'] ?? $beneficiary->barangay,
                    'municipality' => $data['municipality'] ?? $beneficiary->municipality,
                    'province' => $data['province'] ?? ($beneficiary->province ?? 'Bukidnon'),
                    'district' => $data['district'] ?? $beneficiary->district,
                    'civil_status' => $data['civil_status'] ?? $beneficiary->civil_status,
                    'is_senior_citizen' => filter_var($data['is_senior_citizen'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'is_pwd' => filter_var($data['is_pwd'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'is_student' => filter_var($data['is_student'] ?? ($data['is_enrolled'] ?? ($data['is_graduating_student'] ?? false)), FILTER_VALIDATE_BOOLEAN),
                    'is_government_employee' => filter_var($data['is_government_employee'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'is_graduating_college' => filter_var($data['is_graduating_student'] ?? ($data['is_graduating_college'] ?? false), FILTER_VALIDATE_BOOLEAN),
                ]);

                // Attach new BeneficiaryProgram record directly to master profile
                $program = Program::where('code', $data['program_code'])->firstOrFail();

                $beneficiaryProgram = BeneficiaryProgram::create([
                    'beneficiary_id' => $beneficiary->id,
                    'program_id' => $program->id,
                    'availment_year' => $data['availment_year'],
                    'enrollment_type' => $data['enrollment_type'] ?? null,
                    'dilp_group_id' => $data['dilp_group_id'] ?? null,
                    'internship_duration' => $data['internship_duration'] ?? null,
                    'is_calamity_override' => filter_var($data['is_calamity_override'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'calamity_remarks' => $data['calamity_remarks'] ?? null,
                    'status' => 'approved',
                ]);

                // Save TUPAD profile if program is TUPAD
                if ($program->code === 'TUPAD') {
                    TupadProfile::create([
                        'beneficiary_program_id' => $beneficiaryProgram->id,
                        'project_location_barangay' => $data['project_location_barangay'] ?? $data['barangay'],
                        'project_location_municipality' => $data['project_location_municipality'] ?? $data['municipality'],
                        'project_location_province' => $data['project_location_province'] ?? ($data['province'] ?? 'Bukidnon'),
                        'project_location_district' => $data['project_location_district'] ?? ($data['district'] ?? null),
                        'epayment_account_no' => $data['epayment_account_no'] ?? null,
                        'beneficiary_type' => $data['beneficiary_type'] ?? null,
                        'occupation' => $data['occupation'] ?? null,
                        'average_monthly_income' => $data['average_monthly_income'] ?? null,
                        'dependent_name' => $data['dependent_name'] ?? $data['dependent'] ?? null,
                        'dependent_relationship' => $data['dependent_relationship'] ?? $data['relationship_dependent'] ?? null,
                        'interested_in_employment' => filter_var($data['interested_in_employment'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'employment_interest_detail' => $data['employment_interest_detail'] ?? null,
                        'skills_training_needed' => $data['skills_training_needed'] ?? null,
                    ]);
                }

                AuditLog::log([
                    'action' => 'link_program',
                    'model_type' => Beneficiary::class,
                    'model_id' => $beneficiary->id,
                    'description' => "Linked {$data['availment_year']} {$program->code} availment to existing Beneficiary {$beneficiary->full_name} (ID: {$beneficiary->id})",
                ]);

                DB::commit();

                if ($request->wantsJson()) {
                    return response()->json([
                        'success' => true,
                        'message' => "Successfully linked {$data['availment_year']} {$program->code} availment to returning beneficiary {$beneficiary->full_name}.",
                        'beneficiary_id' => $beneficiary->id,
                        'beneficiary' => $beneficiary,
                        'redirect_url' => route('beneficiaries.show', $beneficiary),
                    ], 200);
                }

                return redirect()->route('beneficiaries.show', $beneficiary)
                    ->with('success', "Successfully linked {$data['availment_year']} {$program->code} availment to returning beneficiary {$beneficiary->full_name}.");
            } catch (\Throwable $e) {
                DB::rollBack();
                report($e);

                if ($request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'An error occurred while linking program: '.$e->getMessage(),
                    ], 500);
                }

                return back()->with('error', 'Failed to link program: '.$e->getMessage())->withInput();
            }
        }

        // 1. Eligibility Check
        $confirmOverride = $request->boolean('confirm_override')
            || $request->boolean('override_duplicate')
            || filter_var($request->input('confirm_override', 0), FILTER_VALIDATE_BOOLEAN)
            || filter_var($request->input('override_duplicate', 0), FILTER_VALIDATE_BOOLEAN);
        $isLogForReview = $request->boolean('log_for_review')
            || filter_var($request->input('log_for_review', 0), FILTER_VALIDATE_BOOLEAN);

        if (! empty($eligibilityErrors)) {
            $isHousehold = isset($eligibilityErrors['household_limit']);
            $isSameYear = isset($eligibilityErrors['availment_year']);

            // If user explicitly chose to log for review or override with permission:
            if (($isLogForReview || $confirmOverride) && ($isHousehold || $isSameYear)) {
                AuditLog::log([
                    'action' => $confirmOverride ? 'override_duplicate' : 'flag_for_review',
                    'model_type' => Beneficiary::class,
                    'description' => $confirmOverride
                        ? 'Reviewer approved registration despite warning. Remarks: '.($request->input('override_remarks') ?? 'Verified separate unit')
                        : 'Registration queued in Duplicate Resolution Console for review',
                ]);
            } else {
                if ($request->wantsJson()) {
                    if ($isHousehold || $isSameYear) {
                        return response()->json([
                            'success' => false,
                            'status' => $isHousehold ? 'household_limit_detected' : 'same_year_conflict',
                            'code' => $isHousehold ? 'HOUSEHOLD_LIMIT_WARNING' : 'SAME_YEAR_AVAILMENT_BLOCKED',
                            'message' => reset($eligibilityErrors),
                            'is_household_limit' => $isHousehold,
                            'is_same_year_conflict' => $isSameYear,
                            'has_duplicates' => true,
                            'errors' => $eligibilityErrors,
                        ], 409);
                    }

                    return response()->json([
                        'success' => false,
                        'status' => 'eligibility_failed',
                        'message' => reset($eligibilityErrors),
                        'errors' => $eligibilityErrors,
                    ], 422);
                }

                return back()->withErrors($eligibilityErrors)->withInput();
            }
        }

        // 2. Pre-Save Duplicate Check (Combines identity & household checks)
        $dupResult = $this->duplicateService->checkDuplicates($data);
        $householdResult = $this->duplicateService->checkHouseholdDuplicates($data);
        $allFlags = array_merge($dupResult['flags'], $householdResult['flags']);

        $hasDuplicates = count($allFlags) > 0;

        if ($hasDuplicates && ! $confirmOverride && ! $isLogForReview) {
            $maxScore = 0;
            foreach ($allFlags as $flag) {
                if (($flag['match_score'] ?? 0) > $maxScore) {
                    $maxScore = $flag['match_score'];
                }
            }

            $isReturning = $dupResult['is_returning_beneficiary'] ?? false;
            $returningMatch = $dupResult['returning_match'] ?? null;

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'status' => $isReturning ? 'returning_beneficiary_detected' : 'duplicate_detected',
                    'code' => $isReturning ? 'RETURNING_BENEFICIARY' : 'DUPLICATE_ENTRY',
                    'message' => $isReturning ? 'Existing profile found for returning beneficiary.' : 'Potential duplicate beneficiary or household match detected.',
                    'duplicates' => $allFlags,
                    'flags' => $allFlags,
                    'max_score' => $maxScore,
                    'is_exact' => $dupResult['is_exact'] ?? false,
                    'is_returning_beneficiary' => $isReturning,
                    'existing_beneficiary_id' => $returningMatch ? $returningMatch['matched_beneficiary_id'] : null,
                    'last_availment' => $returningMatch['last_availment'] ?? null,
                ], 409);
            }

            return back()->withInput()->with('duplicate_flags', $allFlags);
        }

        // 3. Save Record inside DB Transaction
        DB::beginTransaction();
        try {
            // Build full name
            $fullName = Beneficiary::buildFullName(
                $data['first_name'],
                $data['middle_name'] ?? null,
                $data['last_name'],
                $data['suffix'] ?? null
            );

            // Auto set demographic flags
            $dob = Carbon::parse($data['date_of_birth']);
            $age = $dob->age;
            $isSenior = $age >= 60 || filter_var($data['is_senior_citizen'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $beneficiary = Beneficiary::create([
                'full_name' => $fullName,
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'suffix' => $data['suffix'] ?? null,
                'date_of_birth' => $data['date_of_birth'],
                'sex' => $data['sex'],
                'civil_status' => $data['civil_status'] ?? null,
                'government_id_type' => $data['government_id_type'] ?? null,
                'government_id_number' => $data['government_id_number'] ?? null,
                'contact_number' => $data['contact_number'] ?? null,
                'address' => $data['address'] ?? null,
                'barangay' => $data['barangay'],
                'municipality' => $data['municipality'],
                'province' => $data['province'] ?? 'Bukidnon',
                'district' => $data['district'] ?? null,
                'is_senior_citizen' => $isSenior,
                'is_pwd' => filter_var($data['is_pwd'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'is_student' => filter_var($data['is_student'] ?? ($data['is_enrolled'] ?? ($data['is_graduating_student'] ?? false)), FILTER_VALIDATE_BOOLEAN),
                'is_government_employee' => filter_var($data['is_government_employee'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'is_graduating_college' => filter_var($data['is_graduating_student'] ?? ($data['is_graduating_college'] ?? ($data['graduating_college_student'] ?? false)), FILTER_VALIDATE_BOOLEAN),
                'created_by' => auth()->id(),
            ]);

            // Link Program - if registered with duplicate flag or logged for review, set status to 'pending'
            $program = Program::where('code', $data['program_code'])->firstOrFail();
            $enrollmentStatus = ($hasDuplicates && ! $confirmOverride) ? 'pending' : 'approved';

            $beneficiaryProgram = BeneficiaryProgram::create([
                'beneficiary_id' => $beneficiary->id,
                'program_id' => $program->id,
                'availment_year' => $data['availment_year'],
                'enrollment_type' => $data['enrollment_type'] ?? null,
                'dilp_group_id' => $data['dilp_group_id'] ?? null,
                'internship_duration' => $data['internship_duration'] ?? null,
                'is_calamity_override' => filter_var($data['is_calamity_override'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'calamity_remarks' => $data['calamity_remarks'] ?? null,
                'status' => $enrollmentStatus,
            ]);

            // Save TUPAD profile if program is TUPAD
            if ($program->code === 'TUPAD') {
                TupadProfile::create([
                    'beneficiary_program_id' => $beneficiaryProgram->id,
                    'project_location_barangay' => $data['project_location_barangay'] ?? $data['barangay'],
                    'project_location_municipality' => $data['project_location_municipality'] ?? $data['municipality'],
                    'project_location_province' => $data['project_location_province'] ?? ($data['province'] ?? 'Bukidnon'),
                    'project_location_district' => $data['project_location_district'] ?? ($data['district'] ?? null),
                    'epayment_account_no' => $data['epayment_account_no'] ?? null,
                    'beneficiary_type' => $data['beneficiary_type'] ?? null,
                    'occupation' => $data['occupation'] ?? null,
                    'average_monthly_income' => $data['average_monthly_income'] ?? null,
                    'dependent_name' => $data['dependent_name'] ?? $data['dependent'] ?? null,
                    'dependent_relationship' => $data['dependent_relationship'] ?? $data['relationship_dependent'] ?? null,
                    'interested_in_employment' => filter_var($data['interested_in_employment'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'employment_interest_detail' => $data['employment_interest_detail'] ?? null,
                    'skills_training_needed' => $data['skills_training_needed'] ?? null,
                ]);
            }

            // Save duplicate flags if any duplicates exist or if logged for review
            if ($hasDuplicates) {
                $flagStatus = $confirmOverride ? 'overridden' : 'pending';
                $flagRemarks = $confirmOverride ? ($request->input('override_remarks') ?? 'Duplicate Override Approved') : 'Queued for Duplicate Review';
                $reviewerId = $confirmOverride ? auth()->id() : null;

                $this->duplicateService->recordDuplicateFlags($beneficiary, $allFlags, $flagStatus, $flagRemarks, $reviewerId);
            }

            AuditLog::log([
                'action' => 'create',
                'model_type' => Beneficiary::class,
                'model_id' => $beneficiary->id,
                'description' => "Registered new beneficiary {$beneficiary->full_name} for {$program->code} ({$data['availment_year']})".($hasDuplicates ? ' (Flagged Duplicates)' : ''),
            ]);

            DB::commit();

            $redirectUrl = ($hasDuplicates || $isLogForReview) ? route('duplicates.index') : route('beneficiaries.show', $beneficiary);
            $successMsg = ($hasDuplicates || $isLogForReview)
                ? ($confirmOverride ? "Beneficiary {$beneficiary->full_name} registered and override approved." : "Beneficiary {$beneficiary->full_name} registered and sent to Duplicate Resolution Console for review.")
                : 'Beneficiary registered successfully.';

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMsg,
                    'beneficiary_id' => $beneficiary->id,
                    'beneficiary' => $beneficiary,
                    'redirect_url' => $redirectUrl,
                ], 201);
            }

            return redirect($redirectUrl)->with('success', $successMsg);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'An error occurred while saving beneficiary: '.$e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Failed to save beneficiary: '.$e->getMessage())->withInput();
        }
    }

    public function show(Beneficiary $beneficiary): View
    {
        $beneficiary->load([
            'beneficiaryPrograms.program',
            'beneficiaryPrograms.tupadProfile',
            'beneficiaryPrograms.dilpGroup',
            'creator',
        ]);

        // Search bidirectionally for duplicate flags: where beneficiary is EITHER candidate OR matched record
        $duplicateFlags = DuplicateFlag::activeRecords()
            ->with(['beneficiary', 'matchedBeneficiary'])
            ->where(function ($query) use ($beneficiary) {
                $query->where('beneficiary_id', $beneficiary->id)
                    ->orWhere('matched_beneficiary_id', $beneficiary->id);
            })
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('match_score')
            ->get();

        $pendingFlags = $duplicateFlags->where('status', 'pending')->values();

        // Attach bidirectional collection to relationship so existing blade bindings work seamlessly
        $beneficiary->setRelation('duplicateFlags', $duplicateFlags);

        return view('beneficiaries.show', compact('beneficiary', 'duplicateFlags', 'pendingFlags'));
    }

    public function edit(Beneficiary $beneficiary): View
    {
        $programs = Program::enabled()->get();
        $dilpGroups = DilpGroup::all();
        $municipalities = $this->getBukidnonMunicipalities();
        $beneficiary->load(['beneficiaryPrograms.program', 'beneficiaryPrograms.tupadProfile', 'beneficiaryPrograms.dilpGroup']);

        return view('beneficiaries.edit', compact('beneficiary', 'programs', 'dilpGroups', 'municipalities'));
    }

    public function storeAvailment(Request $request, Beneficiary $beneficiary): RedirectResponse|JsonResponse
    {
        return app(AvailmentController::class)->store($request, $beneficiary);
    }

    public function updateAvailment(Request $request, BeneficiaryProgram $availment): RedirectResponse|JsonResponse
    {
        return app(AvailmentController::class)->update($request, $availment);
    }

    public function destroyAvailment(BeneficiaryProgram $availment): RedirectResponse|JsonResponse
    {
        return app(AvailmentController::class)->destroy($availment);
    }

    public function update(Request $request, Beneficiary $beneficiary): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['required', 'date'],
            'sex' => ['required', 'in:Male,Female'],
            'civil_status' => ['nullable', 'string', 'max:50'],
            'government_id_type' => ['nullable', 'string', 'max:50'],
            'government_id_number' => ['nullable', 'string', 'max:100'],
            'contact_number' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'barangay' => ['required', 'string', 'max:100'],
            'municipality' => ['required', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:50'],
            'is_senior_citizen' => ['nullable', 'boolean'],
            'is_pwd' => ['nullable', 'boolean'],
            'is_student' => ['nullable', 'boolean'],
            'is_government_employee' => ['nullable', 'boolean'],
            'is_graduating_college' => ['nullable', 'boolean'],
            // TUPAD / Additional Details fields
            'type_of_beneficiary' => ['nullable', 'string', 'max:100'],
            'monthly_income' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'dependent' => ['nullable', 'string', 'max:150'],
            'relationship_dependent' => ['nullable', 'string', 'max:100'],
        ]);

        // Standardise municipality casing (see store()).
        if (! empty($data['municipality'])) {
            $data['municipality'] = Beneficiary::canonicalMunicipality($data['municipality']);
        }

        $fullName = Beneficiary::buildFullName(
            $data['first_name'],
            $data['middle_name'] ?? null,
            $data['last_name'],
            $data['suffix'] ?? null
        );

        $beneficiary->update([
            'full_name' => $fullName,
            'first_name' => $data['first_name'],
            'middle_name' => $data['middle_name'] ?? null,
            'last_name' => $data['last_name'],
            'suffix' => $data['suffix'] ?? null,
            'date_of_birth' => $data['date_of_birth'],
            'sex' => $data['sex'],
            'civil_status' => $data['civil_status'] ?? null,
            'government_id_type' => $data['government_id_type'] ?? null,
            'government_id_number' => $data['government_id_number'] ?? null,
            'contact_number' => $data['contact_number'] ?? null,
            'address' => $data['address'] ?? null,
            'barangay' => $data['barangay'],
            'municipality' => $data['municipality'],
            'province' => $data['province'] ?? 'Bukidnon',
            'district' => $data['district'] ?? null,
            'is_senior_citizen' => filter_var($data['is_senior_citizen'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'is_pwd' => filter_var($data['is_pwd'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'is_student' => filter_var($data['is_student'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'is_government_employee' => filter_var($data['is_government_employee'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'is_graduating_college' => filter_var($data['is_graduating_college'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ]);

        // Update TUPAD profile fields if any are submitted
        $tupadFields = array_filter([
            'project_location_barangay' => $data['barangay'] ?? null,
            'project_location_municipality' => $data['municipality'] ?? null,
            'project_location_province' => $data['province'] ?? 'Bukidnon',
            'project_location_district' => $data['district'] ?? null,
            'beneficiary_type' => $data['type_of_beneficiary'] ?? null,
            'average_monthly_income' => $data['monthly_income'] ?? null,
            'occupation' => $data['occupation'] ?? null,
            'dependent_name' => $data['dependent'] ?? null,
            'dependent_relationship' => $data['relationship_dependent'] ?? null,
        ], fn ($v) => $v !== null);

        if (! empty($tupadFields)) {
            // Find the most recent TupadProfile for this beneficiary across all availments
            $latestTupadProfile = TupadProfile::whereHas('beneficiaryProgram', function ($q) use ($beneficiary) {
                $q->where('beneficiary_id', $beneficiary->id);
            })->latest()->first();

            if ($latestTupadProfile) {
                $latestTupadProfile->update($tupadFields);
            } else {
                $bp = $beneficiary->beneficiaryPrograms()->latest()->first();
                if ($bp) {
                    $tupadFields['beneficiary_program_id'] = $bp->id;
                    TupadProfile::create($tupadFields);
                }
            }
        }

        // Synchronize pending duplicate flags address detail if modified
        $pendingFlags = DuplicateFlag::where(function ($q) use ($beneficiary) {
            $q->where('beneficiary_id', $beneficiary->id)
                ->orWhere('matched_beneficiary_id', $beneficiary->id);
        })->where('household_match_flag', true)->get();

        foreach ($pendingFlags as $pFlag) {
            $mf = $pFlag->matched_fields ?? [];
            if (isset($mf['household_address'])) {
                $mf['household_address'] = $pFlag->getHouseholdAddressDetail();
                $pFlag->update(['matched_fields' => $mf]);
            }
        }

        // Re-scan edited beneficiary so any newly introduced duplicate collision updates automatically
        $this->duplicateService->scanBeneficiariesForDuplicates([(int) $beneficiary->id]);

        AuditLog::log([
            'action' => 'update',
            'model_type' => Beneficiary::class,
            'model_id' => $beneficiary->id,
            'description' => "Updated details for beneficiary {$beneficiary->full_name}",
        ]);

        return redirect()->route('beneficiaries.show', $beneficiary)->with('success', 'Beneficiary updated successfully.');
    }

    public function destroy(Beneficiary $beneficiary): RedirectResponse
    {
        $name = $beneficiary->full_name;
        $id = $beneficiary->id;

        $beneficiary->delete();

        AuditLog::log([
            'action' => 'archive',
            'model_type' => Beneficiary::class,
            'model_id' => $id,
            'description' => "Archived beneficiary {$name} (Soft Deleted)",
        ]);

        return redirect()->route('beneficiaries.index')->with('success', "Beneficiary {$name} has been archived. You can view or restore it in the Archives page.");
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        if ($request->boolean('delete_all_matching')) {
            $query = Beneficiary::query();
            $this->applyIndexFilters($query, $request);

            $count = $query->count();
            $query->delete();

            AuditLog::log([
                'action' => 'bulk_archive_all',
                'model_type' => Beneficiary::class,
                'model_id' => null,
                'description' => "Archived all {$count} matching beneficiaries from database",
            ]);

            return redirect()->route('beneficiaries.index')->with('success', "Successfully archived all {$count} matching beneficiaries.");
        }

        $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:beneficiaries,id'],
        ]);

        $ids = $request->input('ids');
        $count = count($ids);

        Beneficiary::whereIn('id', $ids)->delete();

        AuditLog::log([
            'action' => 'bulk_archive',
            'model_type' => Beneficiary::class,
            'model_id' => null,
            'description' => "Archived {$count} beneficiaries from database",
        ]);

        return redirect()->route('beneficiaries.index')->with('success', "Successfully archived {$count} selected beneficiaries.");
    }

    /**
     * Dedicated Archives / Trash Page for soft-deleted beneficiaries and deleted projects.
     */
    public function archived(Request $request): View
    {
        $activeTab = $request->input('tab') === 'projects' ? 'projects' : 'beneficiaries';
        $perPage = $this->resolvePerPage($request, 10);
        $programs = Program::enabled()->get();
        $enabledProgramIds = $programs->pluck('id');

        $archivedBeneficiariesCount = Beneficiary::onlyTrashed()->count();
        $archivedProjectsCount = Project::onlyTrashed()
            ->whereIn('program_id', $enabledProgramIds)
            ->count();

        $beneficiaries = $this->archivedFilterQuery($request)
            ->with([
                'beneficiaryPrograms' => fn ($q) => $q->withTrashed()->with([
                    'program',
                    'project' => fn ($pq) => $pq->withTrashed()->select(['id', 'name', 'year', 'deleted_at']),
                ]),
                'creator',
            ])
            ->latest('deleted_at')
            ->paginate($perPage)
            ->withQueryString();

        $archivedProjectsQuery = Project::onlyTrashed()
            ->with('program')
            ->withCount([
                'beneficiaryPrograms as archived_enrollments_count' => fn ($q) => $q->withTrashed(),
                'beneficiaryPrograms as archived_beneficiaries_count' => fn ($q) => $q->withTrashed()
                    ->whereHas('beneficiary', fn ($bq) => $bq->onlyTrashed()),
                'beneficiaryPrograms as kept_active_beneficiaries_count' => fn ($q) => $q->withTrashed()
                    ->whereHas('beneficiary'),
            ])
            ->whereIn('program_id', $enabledProgramIds);

        if ($activeTab === 'projects') {
            if ($search = trim((string) $request->input('search'))) {
                $archivedProjectsQuery->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('municipality', 'like', "%{$search}%")
                        ->orWhere('implementation_type', 'like', "%{$search}%")
                        ->orWhere('acp_partner_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('year', 'like', "%{$search}%");
                });
            }

            if ($programCode = trim((string) $request->input('program'))) {
                $archivedProjectsQuery->whereHas('program', fn ($q) => $q->where('code', $programCode));
            }

            if ($year = trim((string) $request->input('year'))) {
                if (ctype_digit($year)) {
                    $archivedProjectsQuery->where('year', (int) $year);
                }
            }

            if ($municipality = trim((string) $request->input('municipality'))) {
                $archivedProjectsQuery->where(function ($q) use ($municipality) {
                    $q->where('municipality', $municipality)
                        ->orWhereRaw('LOWER(TRIM(municipality)) = ?', [strtolower($municipality)]);
                });
            }
        }

        $archivedProjects = $archivedProjectsQuery
            ->latest('deleted_at')
            ->paginate($perPage, ['*'], 'projects_page')
            ->withQueryString();

        $projects = Project::withTrashed()
            ->whereIn('program_id', $enabledProgramIds)
            ->orderByDesc('year')
            ->orderBy('name')
            ->get(['id', 'name', 'year', 'municipality', 'deleted_at']);

        $availableYears = $this->resolveAvailableYears(includeTrashed: true);

        $beneficiaryMunicipalities = Beneficiary::onlyTrashed()
            ->distinct()
            ->whereNotNull('municipality')
            ->where('municipality', '!=', '')
            ->pluck('municipality');

        $projectMunicipalities = Project::onlyTrashed()
            ->whereIn('program_id', $enabledProgramIds)
            ->distinct()
            ->whereNotNull('municipality')
            ->where('municipality', '!=', '')
            ->pluck('municipality');

        $municipalities = ($activeTab === 'projects' ? $projectMunicipalities : $beneficiaryMunicipalities)
            ->unique()
            ->sort()
            ->values();

        return view('beneficiaries.archived', compact(
            'activeTab',
            'beneficiaries',
            'archivedProjects',
            'archivedBeneficiariesCount',
            'archivedProjectsCount',
            'programs',
            'projects',
            'availableYears',
            'municipalities'
        ));
    }

    /**
     * Restore an archived (soft-deleted) beneficiary.
     */
    public function restore(int|string $id): RedirectResponse
    {
        $beneficiary = Beneficiary::onlyTrashed()->findOrFail($id);
        $name = $beneficiary->full_name;

        $beneficiary->restore();
        $this->restoreEnrollmentsForRestoredBeneficiaries([(int) $beneficiary->id]);

        $scan = $this->duplicateService->scanBeneficiariesForDuplicates([(int) $beneficiary->id]);
        $flaggedCount = $scan['new_flags'] + $scan['updated_flags'];

        AuditLog::log([
            'action' => 'restore',
            'model_type' => Beneficiary::class,
            'model_id' => $beneficiary->id,
            'description' => "Restored archived beneficiary {$name}".($flaggedCount > 0 ? " ({$flaggedCount} duplicate flag(s) detected)" : ''),
        ]);

        $message = "Beneficiary {$name} restored successfully to active registry.";
        if ($flaggedCount > 0) {
            $message .= " {$flaggedCount} duplicate flag(s) detected and queued for review.";
        }

        return redirect()->route('beneficiaries.archived')->with('success', $message);
    }

    /**
     * Bulk restore archived beneficiaries — either the explicitly selected IDs,
     * or every archived record matching the current Archives filters when
     * "Select overall" was used.
     */
    public function bulkRestore(Request $request): RedirectResponse
    {
        if ($request->boolean('restore_all_matching')) {
            $restoredIds = $this->archivedFilterQuery($request)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $count = ! empty($restoredIds)
                ? Beneficiary::onlyTrashed()->whereIn('id', $restoredIds)->restore()
                : 0;

            if (! empty($restoredIds)) {
                $this->restoreEnrollmentsForRestoredBeneficiaries($restoredIds);
            }

            $scan = ! empty($restoredIds)
                ? $this->duplicateService->scanBeneficiariesForDuplicates($restoredIds)
                : ['new_flags' => 0, 'updated_flags' => 0];
            $flaggedCount = $scan['new_flags'] + $scan['updated_flags'];

            AuditLog::log([
                'action' => 'bulk_restore_all',
                'model_type' => Beneficiary::class,
                'model_id' => null,
                'description' => "Restored all {$count} matching archived beneficiaries to active registry".($flaggedCount > 0 ? " ({$flaggedCount} duplicate flag(s) detected)" : ''),
            ]);

            $message = "Successfully restored all {$count} matching archived beneficiaries to active registry.";
            if ($flaggedCount > 0) {
                $message .= " {$flaggedCount} duplicate flag(s) detected and queued in Duplicate Flags.";
            }

            return redirect()->route('beneficiaries.archived')->with('success', $message);
        }

        $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        $restoredIds = Beneficiary::onlyTrashed()
            ->whereIn('id', $request->input('ids'))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $count = ! empty($restoredIds)
            ? Beneficiary::onlyTrashed()->whereIn('id', $restoredIds)->restore()
            : 0;

        if (! empty($restoredIds)) {
            $this->restoreEnrollmentsForRestoredBeneficiaries($restoredIds);
        }

        $scan = ! empty($restoredIds)
            ? $this->duplicateService->scanBeneficiariesForDuplicates($restoredIds)
            : ['new_flags' => 0, 'updated_flags' => 0];
        $flaggedCount = $scan['new_flags'] + $scan['updated_flags'];

        AuditLog::log([
            'action' => 'bulk_restore',
            'model_type' => Beneficiary::class,
            'model_id' => null,
            'description' => "Restored {$count} archived beneficiaries to active registry".($flaggedCount > 0 ? " ({$flaggedCount} duplicate flag(s) detected)" : ''),
        ]);

        $message = "Successfully restored {$count} beneficiaries to active registry.";
        if ($flaggedCount > 0) {
            $message .= " {$flaggedCount} duplicate flag(s) detected and queued in Duplicate Flags.";
        }

        return redirect()->route('beneficiaries.archived')->with('success', $message);
    }

    /**
     * Permanently delete (force delete) a single archived beneficiary.
     */
    public function forceDelete(int|string $id): RedirectResponse
    {
        $beneficiary = Beneficiary::onlyTrashed()->findOrFail($id);
        $name = $beneficiary->full_name;

        // Delete dependent records first to maintain relational integrity
        $beneficiary->beneficiaryPrograms()->withTrashed()->forceDelete();
        $beneficiary->duplicateFlags()->delete();
        $beneficiary->matchedDuplicateFlags()->delete();

        $beneficiary->forceDelete();
        $this->clearOrphanedDuplicateFlagsIfEmpty();

        AuditLog::log([
            'action' => 'permanent_delete',
            'model_type' => Beneficiary::class,
            'model_id' => (int) $id,
            'description' => "Permanently deleted beneficiary {$name} from database",
        ]);

        return redirect()->route('beneficiaries.archived')->with('success', "Beneficiary {$name} has been permanently deleted from the database.");
    }

    /**
     * Bulk permanently delete (force delete) archived beneficiaries — either the
     * explicitly selected IDs, or every archived record matching the current
     * Archives filters when "Select overall" was used.
     */
    public function bulkForceDelete(Request $request): RedirectResponse
    {
        if ($request->boolean('delete_all_matching')) {
            $beneficiaries = $this->archivedFilterQuery($request)->get();
            $count = $this->purgeArchivedBeneficiaries($beneficiaries);

            AuditLog::log([
                'action' => 'bulk_permanent_delete_all',
                'model_type' => Beneficiary::class,
                'model_id' => null,
                'description' => "Permanently deleted all {$count} matching archived beneficiaries from database",
            ]);

            return redirect()->route('beneficiaries.archived')->with('success', "Successfully permanently deleted all {$count} matching archived beneficiaries from the database.");
        }

        $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        $beneficiaries = Beneficiary::onlyTrashed()->whereIn('id', $request->input('ids'))->get();
        $count = $this->purgeArchivedBeneficiaries($beneficiaries);

        AuditLog::log([
            'action' => 'bulk_permanent_delete',
            'model_type' => Beneficiary::class,
            'model_id' => null,
            'description' => "Permanently deleted {$count} archived beneficiaries from database",
        ]);

        return redirect()->route('beneficiaries.archived')->with('success', "Successfully permanently deleted {$count} beneficiaries from the database.");
    }

    /**
     * Archived (soft-deleted) beneficiaries scoped to the Archives page filters
     * (search / program / municipality). Shared by the "Select overall" bulk
     * restore and permanent-delete actions.
     */
    private function archivedFilterQuery(Request $request): Builder
    {
        $query = Beneficiary::onlyTrashed();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('government_id_number', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%")
                    ->orWhere('barangay', 'like', "%{$search}%")
                    ->orWhere('municipality', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        if ($programCode = trim((string) $request->input('program'))) {
            $query->whereHas('beneficiaryPrograms', function ($q) use ($programCode) {
                $q->withTrashed()->whereHas('program', fn ($pq) => $pq->where('code', $programCode));
            });
        }

        if ($year = trim((string) $request->input('year'))) {
            if (ctype_digit($year)) {
                $yearInt = (int) $year;
                $query->whereHas('beneficiaryPrograms', function ($q) use ($yearInt) {
                    $q->withTrashed()->where(function ($sub) use ($yearInt) {
                        $sub->where('availment_year', $yearInt)
                            ->orWhereHas('project', fn ($pq) => $pq->withTrashed()->where('year', $yearInt));
                    });
                });
            }
        }

        if ($projectId = trim((string) $request->input('project_id'))) {
            if ($projectId === 'unassigned') {
                $query->whereDoesntHave('beneficiaryPrograms', function ($q) {
                    $q->withTrashed()->whereNotNull('project_id');
                });
            } elseif (ctype_digit($projectId)) {
                $query->whereHas('beneficiaryPrograms', function ($q) use ($projectId) {
                    $q->withTrashed()->where('project_id', (int) $projectId);
                });
            }
        }

        if ($municipality = trim((string) $request->input('municipality'))) {
            $query->where(function ($q) use ($municipality) {
                $q->where('municipality', $municipality)
                    ->orWhereRaw('LOWER(TRIM(municipality)) = ?', [strtolower($municipality)]);
            });
        }

        return $query;
    }

    /**
     * Collect distinct implementation/availment years for filter dropdowns.
     *
     * @return Collection<int, int>
     */
    private function resolveAvailableYears(bool $includeTrashed = false): Collection
    {
        $availmentQuery = $includeTrashed ? BeneficiaryProgram::withTrashed() : BeneficiaryProgram::query();
        $availmentYears = $availmentQuery
            ->whereNotNull('availment_year')
            ->distinct()
            ->pluck('availment_year');

        $projectQuery = $includeTrashed ? Project::withTrashed() : Project::query();
        $projectYears = $projectQuery
            ->whereNotNull('year')
            ->distinct()
            ->pluck('year');

        return $availmentYears
            ->merge($projectYears)
            ->map(fn ($y) => (int) $y)
            ->filter(fn (int $y) => $y > 0)
            ->unique()
            ->sortDesc()
            ->values();
    }

    /**
     * When restoring individual beneficiaries from Archives, ensure they do not
     * return to the active Masterlist without any active program record if their
     * enrollments were archived alongside a deleted project.
     *
     * @param  array<int, int>  $beneficiaryIds
     */
    private function restoreEnrollmentsForRestoredBeneficiaries(array $beneficiaryIds): void
    {
        if (empty($beneficiaryIds)) {
            return;
        }

        // First restore any trashed enrollments whose project is active or unassigned
        BeneficiaryProgram::onlyTrashed()
            ->whereIn('beneficiary_id', $beneficiaryIds)
            ->where(function ($q) {
                $q->whereNull('project_id')
                    ->orWhereHas('project');
            })
            ->restore();

        // For any restored beneficiary who still has zero active enrollments (because their project is still archived),
        // restore their latest enrollment as unassigned so their program badge & history remain visible cleanly.
        $hasActiveIds = BeneficiaryProgram::query()
            ->whereIn('beneficiary_id', $beneficiaryIds)
            ->distinct()
            ->pluck('beneficiary_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $missingActiveIds = array_values(array_diff($beneficiaryIds, $hasActiveIds));
        foreach ($missingActiveIds as $benId) {
            $latestTrashed = BeneficiaryProgram::onlyTrashed()
                ->where('beneficiary_id', $benId)
                ->latest('id')
                ->first();

            if ($latestTrashed) {
                $latestTrashed->project_id = null;
                $latestTrashed->save();
                $latestTrashed->restore();
            }
        }
    }

    /**
     * Force-delete a set of archived beneficiaries and their dependent records.
     *
     * @param  Collection<int, Beneficiary>  $beneficiaries
     * @return int Number of records purged
     */
    private function purgeArchivedBeneficiaries($beneficiaries): int
    {
        foreach ($beneficiaries as $beneficiary) {
            $beneficiary->beneficiaryPrograms()->withTrashed()->forceDelete();
            $beneficiary->duplicateFlags()->delete();
            $beneficiary->matchedDuplicateFlags()->delete();
            $beneficiary->forceDelete();
        }

        $this->clearOrphanedDuplicateFlagsIfEmpty();

        return $beneficiaries->count();
    }

    /**
     * When all beneficiaries (including archived records) have been permanently
     * purged, remove any leftover orphaned duplicate flags (e.g. null candidate rows).
     */
    private function clearOrphanedDuplicateFlagsIfEmpty(): void
    {
        if (Beneficiary::withTrashed()->count() === 0) {
            DuplicateFlag::query()->delete();
        }
    }

    private function getBukidnonMunicipalities(): array
    {
        return Beneficiary::BUKIDNON_MUNICIPALITIES;
    }
}
