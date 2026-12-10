<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\DuplicateFlag;
use App\Models\Program;
use App\Models\Project;
use Carbon\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $currentYear = (int) date('Y');
        $isTupadOnly = Program::isTupadOnly();
        $tupadProgramId = $isTupadOnly ? Program::where('code', 'TUPAD')->value('id') : null;

        // Top Summary Cards Metrics
        $totalBeneficiaries = Beneficiary::count();
        $totalDuplicates = DuplicateFlag::activeRecords()->count();
        $pendingDuplicates = DuplicateFlag::activeRecords()->where('status', 'pending')->count();
        $overriddenCount = DuplicateFlag::activeRecords()->whereIn('status', ['overridden', 'resolved_not_duplicate', 'resolved_duplicate'])->count();
        $resolvedDuplicates = $overriddenCount;

        // TUPAD Implementations / Projects Summary
        $implementationsQuery = Project::with('program')
            ->withCount([
                'beneficiaryPrograms' => fn ($q) => $q->forActiveBeneficiaries(),
                'beneficiaryPrograms as approved_count' => fn ($q) => $q->forActiveBeneficiaries()->where('status', 'approved'),
                'beneficiaryPrograms as pending_count' => fn ($q) => $q->forActiveBeneficiaries()->where('status', 'pending'),
            ]);

        if ($isTupadOnly && $tupadProgramId) {
            $implementationsQuery->where('program_id', $tupadProgramId);
        }

        $totalImplementations = (clone $implementationsQuery)->count();
        $recentImplementations = (clone $implementationsQuery)->latest()->take(6)->get();
        $totalAssignedBeneficiaries = BeneficiaryProgram::forActiveBeneficiaries()
            ->whereNotNull('project_id')
            ->when($isTupadOnly && $tupadProgramId, fn ($q) => $q->where('program_id', $tupadProgramId))
            ->count();

        $implementationTypeCounts = Project::query()
            ->when($isTupadOnly && $tupadProgramId, fn ($q) => $q->where('program_id', $tupadProgramId))
            ->selectRaw("COALESCE(NULLIF(TRIM(implementation_type), ''), 'Unspecified') as impl_type, COUNT(*) as total")
            ->groupBy('impl_type')
            ->orderByDesc('total')
            ->pluck('total', 'impl_type')
            ->map(fn ($total) => (int) $total)
            ->toArray();

        // 1. Duplicate Status Breakdown (Pie / Donut Chart)
        $cleanRecords = Beneficiary::whereDoesntHave('duplicateFlags', fn ($q) => $q->activeRecords())
            ->whereDoesntHave('matchedDuplicateFlags', fn ($q) => $q->activeRecords())
            ->count();

        $highConfidencePending = DuplicateFlag::activeRecords()
            ->where('match_score', '>=', 75)
            ->where('status', 'pending')
            ->count();

        $mediumConfidencePending = DuplicateFlag::activeRecords()
            ->where('match_score', '<', 75)
            ->where('status', 'pending')
            ->count();

        $duplicateStatusBreakdown = [
            'Clean Records (Passed)' => $cleanRecords,
            'High-Confidence Duplicates (Blocked)' => $highConfidencePending,
            'Medium-Confidence Warnings (Pending Validation)' => $mediumConfidencePending,
            'Resolved / Overridden Records' => $resolvedDuplicates,
        ];

        $pendingRiskBands = [
            'exact' => DuplicateFlag::activeRecords()->where('status', 'pending')->where('match_score', '>=', 100)->count(),
            'high' => DuplicateFlag::activeRecords()->where('status', 'pending')->whereBetween('match_score', [85, 99])->count(),
            'moderate' => DuplicateFlag::activeRecords()->where('status', 'pending')->whereBetween('match_score', [70, 84])->count(),
            'low' => DuplicateFlag::activeRecords()->where('status', 'pending')->where('match_score', '<', 70)->count(),
        ];

        // 2. Program Distribution (Pie / Donut Chart)
        $rawProgramStats = BeneficiaryProgram::forActiveBeneficiaries()
            ->selectRaw('programs.code, COUNT(*) as total')
            ->join('programs', 'programs.id', '=', 'beneficiary_programs.program_id')
            ->groupBy('programs.code')
            ->pluck('total', 'code')
            ->map(fn ($total) => (int) $total)
            ->toArray();

        // Explicit ordered map keyed by program code — only enabled programs in TUPAD-only mode.
        if ($isTupadOnly) {
            $programDistribution = [
                'TUPAD' => $rawProgramStats['TUPAD'] ?? 0,
            ];
        } else {
            $programDistribution = [
                'TUPAD' => $rawProgramStats['TUPAD'] ?? 0,
                'SPES' => $rawProgramStats['SPES'] ?? 0,
                'DILP' => $rawProgramStats['DILP'] ?? 0,
                'GIP' => $rawProgramStats['GIP'] ?? 0,
            ];
        }

        // 3. Registration & Duplicate Trends (Monthly Combined Bar/Line Graph)
        $monthlyRegistrations = array_fill(1, 12, 0);
        Beneficiary::whereYear('created_at', $currentYear)
            ->select('created_at')
            ->get()
            ->groupBy(fn ($b) => (int) $b->created_at->format('n'))
            ->each(function ($group, $month) use (&$monthlyRegistrations) {
                $monthlyRegistrations[$month] = $group->count();
            });

        $monthlyDuplicates = array_fill(1, 12, 0);
        DuplicateFlag::activeRecords()
            ->whereYear('created_at', $currentYear)
            ->select('created_at')
            ->get()
            ->groupBy(fn ($flag) => (int) $flag->created_at->format('n'))
            ->each(function ($group, $month) use (&$monthlyDuplicates) {
                $monthlyDuplicates[$month] = $group->count();
            });

        $trendMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $trendRegistrations = array_values($monthlyRegistrations);
        $trendDuplicates = array_values($monthlyDuplicates);

        // 4. Municipal Breakdown Stats
        $standardMunicipalities = Beneficiary::BUKIDNON_MUNICIPALITIES;

        // Group with UPPER(TRIM()) at the database so mixed-case / padded rows
        // aggregate into one bucket, then re-key onto canonical Bukidnon
        // spellings for display and to merge with $standardMunicipalities.
        $rawMunicipalBeneficiaries = $this->canonicaliseMunicipalityCounts(
            Beneficiary::selectRaw('UPPER(TRIM(municipality)) as municipality_name, COUNT(*) as total')
                ->whereNotNull('municipality')
                ->where('municipality', '!=', '')
                ->groupBy('municipality_name')
                ->pluck('total', 'municipality_name')
                ->toArray()
        );

        $rawMunicipalDuplicates = $this->canonicaliseMunicipalityCounts(
            DuplicateFlag::activeRecords()
                ->join('beneficiaries', 'beneficiaries.id', '=', 'duplicate_flags.beneficiary_id')
                ->whereNull('beneficiaries.deleted_at')
                ->whereNotNull('beneficiaries.municipality')
                ->where('beneficiaries.municipality', '!=', '')
                ->selectRaw('UPPER(TRIM(beneficiaries.municipality)) as municipality_name, COUNT(*) as total')
                ->groupBy('municipality_name')
                ->pluck('total', 'municipality_name')
                ->toArray()
        );

        // Build sorted associative arrays and chart arrays
        $allMunicipalities = array_unique(array_merge($standardMunicipalities, array_keys($rawMunicipalBeneficiaries), array_keys($rawMunicipalDuplicates)));
        sort($allMunicipalities);

        $municipalLabels = [];
        $municipalBeneficiaryCounts = [];
        $municipalDuplicateCounts = [];

        foreach ($allMunicipalities as $muni) {
            $municipalLabels[] = $muni;
            $municipalBeneficiaryCounts[] = $rawMunicipalBeneficiaries[$muni] ?? 0;
            $municipalDuplicateCounts[] = $rawMunicipalDuplicates[$muni] ?? 0;
        }

        // "Duplicates by Municipality" donut: drop empty municipalities, rank by
        // volume, keep the leading slices and fold the long tail into "Others" so
        // the legend stays readable regardless of how many LGUs have flags.
        $duplicateSliceLimit = 6;
        $rankedDuplicateMunicipalities = collect($rawMunicipalDuplicates)
            ->map(fn ($count) => (int) $count)
            ->filter(fn ($count) => $count > 0)
            ->sortDesc();

        $municipalDuplicateDistribution = $rankedDuplicateMunicipalities
            ->take($duplicateSliceLimit)
            ->toArray();

        $othersDuplicateTotal = $rankedDuplicateMunicipalities
            ->slice($duplicateSliceLimit)
            ->sum();

        if ($othersDuplicateTotal > 0) {
            $municipalDuplicateDistribution['Others'] = $othersDuplicateTotal;
        }

        // Top 8 municipalities for compact bar chart — canonicalise, then rank
        $geographicStats = $this->canonicaliseMunicipalityCounts(
            Beneficiary::selectRaw('UPPER(TRIM(municipality)) as municipality_name, COUNT(*) as total')
                ->whereNotNull('municipality')
                ->where('municipality', '!=', '')
                ->groupBy('municipality_name')
                ->pluck('total', 'municipality_name')
                ->toArray()
        );
        arsort($geographicStats);
        $geographicStats = array_slice($geographicStats, 0, 8, true);

        if (empty($geographicStats)) {
            $geographicStats = [
                'Malaybalay City' => 0,
                'Valencia City' => 0,
                'Manolo Fortich' => 0,
                'Maramag' => 0,
                'Quezon' => 0,
                'Don Carlos' => 0,
                'Lantapan' => 0,
                'Baungon' => 0,
            ];
        }

        // Recent Lists for Activity Feeds
        $recentBeneficiaries = Beneficiary::with('creator')
            ->latest()
            ->take(8)
            ->get();

        $recentDuplicates = DuplicateFlag::activeRecords()
            ->with(['beneficiary', 'matchedBeneficiary'])
            ->where('status', 'pending')
            ->latest()
            ->take(6)
            ->get();

        // Last 30 days daily registrations & duplicates (Asia/Manila) for the Activity Chart
        $today = Carbon::today();
        $thirtyDaysAgo = $today->copy()->subDays(29);
        $priorWindowStart = $today->copy()->subDays(59);
        $priorWindowEnd = $today->copy()->subDays(30)->endOfDay();

        $dailyBuckets = [];
        for ($i = 0; $i < 30; $i++) {
            $day = $thirtyDaysAgo->copy()->addDays($i);
            $key = $day->format('Y-m-d');
            $dailyBuckets[$key] = [
                'dateKey' => $key,
                'label' => $day->format('M j'),
                'fullDate' => $day->format('M d, Y'),
                'registrations' => 0,
                'duplicates' => 0,
            ];
        }

        Beneficiary::where('created_at', '>=', $thirtyDaysAgo->copy()->startOfDay())
            ->select('created_at')
            ->get()
            ->each(function (Beneficiary $b) use (&$dailyBuckets): void {
                $key = $b->created_at?->format('Y-m-d');
                if ($key && isset($dailyBuckets[$key])) {
                    $dailyBuckets[$key]['registrations']++;
                }
            });

        DuplicateFlag::activeRecords()
            ->where('created_at', '>=', $thirtyDaysAgo->copy()->startOfDay())
            ->select('created_at')
            ->get()
            ->each(function (DuplicateFlag $flag) use (&$dailyBuckets): void {
                $key = $flag->created_at?->format('Y-m-d');
                if ($key && isset($dailyBuckets[$key])) {
                    $dailyBuckets[$key]['duplicates']++;
                }
            });

        $dailyActivity = array_values($dailyBuckets);

        // 30-day delta helper for KPI trend indicators
        $calcDelta = static function (int $current, int $previous): ?int {
            if ($previous === 0) {
                return $current > 0 ? 100 : null;
            }

            return (int) round((($current - $previous) / $previous) * 100);
        };

        $recentBenCount = Beneficiary::where('created_at', '>=', $thirtyDaysAgo->copy()->startOfDay())->count();
        $priorBenCount = Beneficiary::whereBetween('created_at', [$priorWindowStart->copy()->startOfDay(), $priorWindowEnd])->count();

        $recentDupCount = DuplicateFlag::activeRecords()->where('status', 'pending')->where('created_at', '>=', $thirtyDaysAgo->copy()->startOfDay())->count();
        $priorDupCount = DuplicateFlag::activeRecords()->where('status', 'pending')->whereBetween('created_at', [$priorWindowStart->copy()->startOfDay(), $priorWindowEnd])->count();

        $recentProjCount = Project::query()
            ->when($isTupadOnly && $tupadProgramId, fn ($q) => $q->where('program_id', $tupadProgramId))
            ->where('created_at', '>=', $thirtyDaysAgo->copy()->startOfDay())
            ->count();
        $priorProjCount = Project::query()
            ->when($isTupadOnly && $tupadProgramId, fn ($q) => $q->where('program_id', $tupadProgramId))
            ->whereBetween('created_at', [$priorWindowStart->copy()->startOfDay(), $priorWindowEnd])
            ->count();

        $kpiDeltas = [
            'beneficiaries' => $calcDelta($recentBenCount, $priorBenCount),
            'pendingDuplicates' => $calcDelta($recentDupCount, $priorDupCount),
            'implementations' => $calcDelta($recentProjCount, $priorProjCount),
            'cleanShare' => $totalBeneficiaries > 0 ? (int) round(($cleanRecords / $totalBeneficiaries) * 100) : 100,
        ];

        $recentAuditLogs = AuditLog::with('user')
            ->latest('created_at')
            ->take(5)
            ->get();

        return view('dashboard', compact(
            'totalBeneficiaries',
            'cleanRecords',
            'totalImplementations',
            'recentImplementations',
            'totalAssignedBeneficiaries',
            'implementationTypeCounts',
            'totalDuplicates',
            'pendingDuplicates',
            'overriddenCount',
            'resolvedDuplicates',
            'duplicateStatusBreakdown',
            'pendingRiskBands',
            'programDistribution',
            'trendMonths',
            'trendRegistrations',
            'trendDuplicates',
            'dailyActivity',
            'kpiDeltas',
            'geographicStats',
            'municipalLabels',
            'municipalBeneficiaryCounts',
            'municipalDuplicateCounts',
            'municipalDuplicateDistribution',
            'recentBeneficiaries',
            'recentDuplicates',
            'recentAuditLogs'
        ));
    }

    /**
     * Collapse a raw "municipality => count" map onto canonical Bukidnon names,
     * summing any buckets that merge together (e.g. "VALENCIA CITY" +
     * "Valencia City") and dropping blanks.
     *
     * @param  array<string, int|string>  $rawCounts
     * @return array<string, int>
     */
    private function canonicaliseMunicipalityCounts(array $rawCounts): array
    {
        $merged = [];

        foreach ($rawCounts as $name => $count) {
            $canonical = Beneficiary::canonicalMunicipality((string) $name);

            if ($canonical === null) {
                continue;
            }

            $merged[$canonical] = ($merged[$canonical] ?? 0) + (int) $count;
        }

        ksort($merged);

        return $merged;
    }
}
