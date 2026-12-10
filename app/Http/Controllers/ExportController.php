<?php

namespace App\Http\Controllers;

use App\Exports\BeneficiariesExport;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Program;
use App\Models\Project;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /**
     * Interactive Report Generator & Export Center (Panelist: Mark Ian Mukara).
     */
    public function index(Request $request): View
    {
        $programs = Program::enabled()->get();
        $projects = Project::query()
            ->when(Program::isTupadOnly(), fn ($q) => $q->whereHas('program', fn ($pq) => $pq->where('code', 'TUPAD')))
            ->orderByDesc('year')
            ->orderBy('name')
            ->get(['id', 'name', 'municipality', 'year']);
        $municipalities = Beneficiary::distinct()->whereNotNull('municipality')->where('municipality', '!=', '')->pluck('municipality')->sort()->values();

        // Selected municipality's barangays for dependent dropdown
        $selectedMunicipality = trim((string) $request->input('municipality'));
        $barangays = [];
        if ($selectedMunicipality) {
            $barangays = Beneficiary::where(function ($q) use ($selectedMunicipality) {
                $q->where('municipality', $selectedMunicipality)
                    ->orWhereRaw('LOWER(TRIM(municipality)) = ?', [strtolower($selectedMunicipality)])
                    ->orWhere('municipality', 'LIKE', '%'.$selectedMunicipality.'%');
            })
                ->distinct()
                ->whereNotNull('barangay')
                ->where('barangay', '!=', '')
                ->pluck('barangay')
                ->sort()
                ->values();
        }

        // Live preview of filtered query (paginated using per_page filter, default 10)
        $query = $this->getFilteredQuery($request);
        $totalCount = (clone $query)->count();
        $previewPerPage = $this->resolvePerPage($request, 10);
        $previewBeneficiaries = (clone $query)->paginate($previewPerPage)->withQueryString();

        // Summary metrics for the filtered set
        $maleCount = (clone $query)->where('sex', 'Male')->count();
        $femaleCount = (clone $query)->where('sex', 'Female')->count();
        $exactDuplicateCount = (clone $query)->whereHas('duplicateFlags', fn ($q) => $q->activeRecords()->where('match_score', '>=', 100))->count();
        $highRiskCount = (clone $query)->whereHas('duplicateFlags', fn ($q) => $q->activeRecords()->whereBetween('match_score', [85, 99]))->count();

        return view('exports.index', compact(
            'programs',
            'projects',
            'municipalities',
            'barangays',
            'totalCount',
            'previewBeneficiaries',
            'maleCount',
            'femaleCount',
            'exactDuplicateCount',
            'highRiskCount'
        ));
    }

    /**
     * Dependent dynamic dropdown API for barangays based on municipality.
     */
    public function getBarangaysByMunicipality(Request $request): JsonResponse
    {
        $municipality = trim((string) $request->input('municipality'));
        if (! $municipality) {
            return response()->json([]);
        }

        $barangays = Beneficiary::where(function ($q) use ($municipality) {
            $q->where('municipality', $municipality)
                ->orWhereRaw('LOWER(TRIM(municipality)) = ?', [strtolower($municipality)])
                ->orWhere('municipality', 'LIKE', '%'.$municipality.'%');
        })
            ->distinct()
            ->whereNotNull('barangay')
            ->where('barangay', '!=', '')
            ->pluck('barangay')
            ->sort()
            ->values();

        return response()->json($barangays);
    }

    /**
     * Export filtered beneficiaries to Excel (.xlsx) in official DOLE TUPAD Annex D format (ALL CAPS).
     */
    public function exportExcel(Request $request): BinaryFileResponse
    {
        $query = $this->getFilteredQuery($request);
        $count = (clone $query)->count();

        $projectName = null;
        if ($projectId = $request->input('project_id')) {
            $projectName = Project::whereKey($projectId)->value('name');
        }

        $metadata = [
            'municipality' => trim((string) $request->input('municipality')) ?: null,
            'barangay' => trim((string) $request->input('barangay')) ?: null,
            'project_name' => $projectName ? 'TUPAD — '.$projectName : 'TUPAD',
        ];

        AuditLog::log([
            'action' => 'export_excel',
            'description' => "Exported {$count} beneficiaries to TUPAD Annex D Excel (.xlsx)",
        ]);

        $fileName = 'dole_beneficiaries_export_'.date('Y-m-d_His').'.xlsx';

        return Excel::download(new BeneficiariesExport($query, $metadata), $fileName);
    }

    /**
     * Export filtered beneficiaries to CSV in official TUPAD Annex D column layout (ALL CAPS).
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $beneficiaries = $this->getFilteredQuery($request)->get();

        AuditLog::log([
            'action' => 'export_csv',
            'description' => 'Exported '.$beneficiaries->count().' beneficiaries to CSV',
        ]);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="dole_beneficiaries_export_'.date('Y-m-d_His').'.csv"',
        ];

        $upper = static function (?string $value, string $fallback = ''): string {
            $trimmed = trim((string) ($value ?? ''));

            return $trimmed === '' ? $fallback : mb_strtoupper($trimmed, 'UTF-8');
        };

        $callback = function () use ($beneficiaries, $upper) {
            $file = fopen('php://output', 'w');
            fputcsv($file, [
                'NO.',
                'LAST NAME',
                'FIRST NAME',
                'MIDDLE NAME',
                'EXTENSION NAME',
                'BIRTHDATE (YYYY/MM/DD)',
                'BARANGAY',
                'CITY/MUNICIPALITY',
                'PROVINCE',
                'DISTRICT',
                'TYPE OF ID',
                'ID NO.',
                'CONTACT NO.',
                'E-PAYMENT / ACCOUNT NO.',
                'TYPE OF BENEFICIARY',
                'OCCUPATION',
                'SEX',
                'CIVIL STATUS',
                'AGE',
                'AVERAGE MONTHLY INCOME',
                'DEPENDENT',
                'RELATIONSHIP TO DEPENDENT',
                'INTERESTED IN WAGE EMPLOYMENT OR SELF-EMPLOYMENT?',
                'SKILLS TRAINING NEEDED',
                'YEAR - PROJECT NAME',
            ]);

            $rowNum = 0;
            foreach ($beneficiaries as $b) {
                $rowNum++;
                $tupadProgram = $b->beneficiaryPrograms
                    ->first(fn ($bp) => strtoupper((string) $bp->program?->code) === 'TUPAD')
                    ?? $b->beneficiaryPrograms->first();
                $profile = $tupadProgram?->tupadProfile;

                $employmentInterest = 'NO';
                if ($profile?->interested_in_employment) {
                    $detail = trim((string) ($profile->employment_interest_detail ?? ''));
                    $employmentInterest = $detail !== '' ? 'YES - '.$upper($detail) : 'YES';
                }

                fputcsv($file, [
                    $rowNum,
                    $upper($b->last_name),
                    $upper($b->first_name),
                    $upper($b->middle_name),
                    $upper($b->suffix),
                    $b->date_of_birth ? $b->date_of_birth->format('Y/m/d') : '',
                    $upper($profile?->project_location_barangay ?: $b->barangay),
                    $upper($profile?->project_location_municipality ?: $b->municipality),
                    $upper($profile?->project_location_province ?: ($b->province ?: 'BUKIDNON')),
                    $upper($profile?->project_location_district ?: $b->district),
                    $upper($b->government_id_type, 'N/A'),
                    $upper($b->government_id_number, 'N/A'),
                    $upper($b->contact_number, 'N/A'),
                    $upper($profile?->epayment_account_no, 'N/A'),
                    $upper($profile?->beneficiary_type),
                    $upper($profile?->occupation),
                    $upper($b->sex),
                    $upper($b->civil_status),
                    $b->age ?? '',
                    $upper($profile?->average_monthly_income),
                    $upper($profile?->dependent_name),
                    $upper($profile?->dependent_relationship),
                    $employmentInterest,
                    $upper($profile?->skills_training_needed, 'N/A'),
                    BeneficiariesExport::formatYearProjectLabel($b, true),
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export filtered beneficiaries to PDF.
     */
    public function exportPdf(Request $request)
    {
        // Increase memory and execution limits for DomPDF rendering
        ini_set('memory_limit', '512M');
        set_time_limit(180);

        // Limit query to 250 records for optimal PDF rendering performance
        $beneficiaries = $this->getFilteredQuery($request)->take(250)->get();

        AuditLog::log([
            'action' => 'export_pdf',
            'description' => 'Exported '.$beneficiaries->count().' beneficiaries to PDF',
        ]);

        // Prepare Base64 logo for optimal DomPDF rendering without file path resolution issues
        $logoPath = public_path('logo dole.png');
        if (! file_exists($logoPath)) {
            $logoPath = public_path('dole-logo.png');
        }
        $logoSrc = file_exists($logoPath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath))
            : null;

        $pdf = Pdf::loadView('exports.beneficiaries_pdf', compact('beneficiaries', 'logoSrc'))
            ->setPaper('a4', 'landscape')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'sans-serif');

        return $pdf->download('dole_beneficiaries_report_'.date('Y-m-d').'.pdf');
    }

    /**
     * Centralized Multi-Category Filter Query Builder (Panelist: Mark Ian Mukara).
     */
    protected function getFilteredQuery(Request $request)
    {
        $query = Beneficiary::with([
            'beneficiaryPrograms.program',
            'beneficiaryPrograms.tupadProfile',
            'beneficiaryPrograms.project',
            'duplicateFlags' => fn ($q) => $q->activeRecords(),
        ]);

        // 1. Search Query (Name, ID, Contact)
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('government_id_number', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%");
            });
        }

        // 2. Sex Filter (Male, Female)
        if ($sex = $request->input('sex')) {
            if (in_array(ucfirst($sex), ['Male', 'Female'])) {
                $query->where('sex', ucfirst($sex));
            }
        }

        // 3. Municipality Filter
        if ($municipality = trim((string) $request->input('municipality'))) {
            $query->where(function ($q) use ($municipality) {
                $q->where('municipality', $municipality)
                    ->orWhereRaw('LOWER(TRIM(municipality)) = ?', [strtolower($municipality)])
                    ->orWhere('municipality', 'LIKE', '%'.$municipality.'%');
            });
        }

        // 4. Barangay Filter (Dependent Dropdown)
        if ($barangay = trim((string) $request->input('barangay'))) {
            $query->where(function ($q) use ($barangay) {
                $q->where('barangay', $barangay)
                    ->orWhereRaw('LOWER(TRIM(barangay)) = ?', [strtolower($barangay)]);
            });
        }

        // 5. Age Range Filter (18-30, 31-50, 51-59, 60+ / Senior)
        if ($ageRange = $request->input('age_range')) {
            $now = Carbon::now();
            if ($ageRange === '18-30') {
                $query->whereBetween('date_of_birth', [
                    $now->copy()->subYears(30)->startOfDay(),
                    $now->copy()->subYears(18)->endOfDay(),
                ]);
            } elseif ($ageRange === '31-50') {
                $query->whereBetween('date_of_birth', [
                    $now->copy()->subYears(50)->startOfDay(),
                    $now->copy()->subYears(31)->endOfDay(),
                ]);
            } elseif ($ageRange === '51-59' || $ageRange === '51+') {
                $query->where('date_of_birth', '<=', $now->copy()->subYears(51)->endOfDay());
            } elseif ($ageRange === '60+' || $ageRange === 'senior') {
                $query->where(function ($q) use ($now) {
                    $q->where('date_of_birth', '<=', $now->copy()->subYears(60)->endOfDay())
                        ->orWhere('is_senior_citizen', true);
                });
            }
        }

        // 6. Duplication Risk Level Filter (Exact Match, High Risk, Moderate Risk, Low Risk, Clean)
        if ($riskLevel = $request->input('risk_level')) {
            if ($riskLevel === 'exact' || $riskLevel === 'exact_match') {
                $query->whereHas('duplicateFlags', function ($q) {
                    $q->activeRecords()->where('match_score', '>=', 100);
                });
            } elseif ($riskLevel === 'high' || $riskLevel === 'high_risk') {
                $query->whereHas('duplicateFlags', function ($q) {
                    $q->activeRecords()->whereBetween('match_score', [85, 99]);
                });
            } elseif ($riskLevel === 'moderate' || $riskLevel === 'moderate_risk') {
                $query->whereHas('duplicateFlags', function ($q) {
                    $q->activeRecords()->whereBetween('match_score', [70, 84]);
                });
            } elseif ($riskLevel === 'low' || $riskLevel === 'low_risk') {
                $query->where(function ($q) {
                    $q->whereHas('duplicateFlags', function ($dq) {
                        $dq->activeRecords()->where('match_score', '<', 70);
                    })->orWhereDoesntHave('duplicateFlags', fn ($dq) => $dq->activeRecords());
                });
            } elseif ($riskLevel === 'clean') {
                $query->whereDoesntHave('duplicateFlags', fn ($dq) => $dq->activeRecords())
                    ->whereDoesntHave('matchedDuplicateFlags', fn ($mq) => $mq->activeRecords());
            }
        }

        // 7. Program & Implementation / Project Filter
        if ($programCode = $request->input('program')) {
            $query->whereHas('beneficiaryPrograms.program', function ($q) use ($programCode) {
                $q->where('code', $programCode);
            });
        }

        if ($projectId = $request->input('project_id')) {
            $query->whereHas('beneficiaryPrograms', function ($q) use ($projectId) {
                $q->where('project_id', $projectId);
            });
        }

        // 8. Sector Filter (Senior, PWD, Student)
        if ($sector = $request->input('sector')) {
            if ($sector === 'senior') {
                $query->where('is_senior_citizen', true);
            } elseif ($sector === 'pwd') {
                $query->where('is_pwd', true);
            } elseif ($sector === 'student') {
                $query->where('is_student', true);
            }
        }

        // 9. Date Range Filter
        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        // Alphabetical Sorting by Last Name, then First Name (Panelist: Glaiza Mae Libe)
        $query->orderBy('last_name', 'asc')->orderBy('first_name', 'asc');

        return $query;
    }
}
