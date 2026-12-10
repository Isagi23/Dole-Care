@extends('layouts.app')
@section('title', \App\Models\Program::isTupadOnly() ? 'TUPAD Overview' : 'Overview Dashboard')
@section('page-title', 'Overview')
@section('page-subtitle', 'DOLE Bukidnon Field Office operational overview')

@push('vite')
    @vite(['resources/js/dashboard.tsx'])
@endpush

@section('content')
@php
    $user = auth()->user();
    $firstName = explode(' ', trim((string) $user->name))[0] ?: 'Staff';
    $canEdit = $user->hasAnyRole(['Admin', 'Encoder']);
    $isAdmin = $user->hasRole('Admin');
    $currentYear = (int) date('Y');
    $isTupadOnly = \App\Models\Program::isTupadOnly();

    $monthlyActivity = [];
    foreach ($trendMonths as $idx => $monthLabel) {
        $monthlyActivity[] = [
            'label' => $monthLabel,
            'fullDate' => $monthLabel . ' ' . $currentYear,
            'registrations' => (int) ($trendRegistrations[$idx] ?? 0),
            'duplicates' => (int) ($trendDuplicates[$idx] ?? 0),
        ];
    }

    $statusBreakdown = [
        [
            'key' => 'clean',
            'label' => 'Verified Clean',
            'value' => (int) ($duplicateStatusBreakdown['Clean Records (Passed)'] ?? $cleanRecords ?? 0),
            'color' => '#0038A8',
        ],
        [
            'key' => 'high',
            'label' => 'High-Risk Flagged',
            'value' => (int) ($duplicateStatusBreakdown['High-Confidence Duplicates (Blocked)'] ?? 0),
            'color' => '#CE1126',
        ],
        [
            'key' => 'medium',
            'label' => 'Pending Review',
            'value' => (int) ($duplicateStatusBreakdown['Medium-Confidence Warnings (Pending Validation)'] ?? 0),
            'color' => '#D99B00',
        ],
        [
            'key' => 'resolved',
            'label' => 'Resolved',
            'value' => (int) ($duplicateStatusBreakdown['Resolved / Overridden Records'] ?? 0),
            'color' => '#94A3B8',
        ],
    ];

    $timelineProjects = $recentImplementations->map(function ($project) {
        return [
            'id' => (int) $project->id,
            'name' => (string) $project->name,
            'municipality' => (string) ($project->municipality ?? ''),
            'year' => (int) $project->year,
            'implementationType' => (string) ($project->implementation_type ?? 'Direct Implementation'),
            'acpPartnerName' => $project->acp_partner_name ? (string) $project->acp_partner_name : null,
            'startDate' => $project->start_date ? $project->start_date->format('Y-m-d') : null,
            'endDate' => $project->end_date ? $project->end_date->format('Y-m-d') : null,
            'implementationDays' => $project->effectiveImplementationDays(),
            'enrolled' => (int) ($project->beneficiary_programs_count ?? 0),
            'target' => (int) ($project->target_beneficiaries ?? 0),
            'url' => route('projects.show', $project),
        ];
    })->values()->all();

    $recentDuplicateItems = $recentDuplicates->map(function ($flag) {
        return [
            'id' => (int) $flag->id,
            'score' => (int) $flag->match_score,
            'isHousehold' => (bool) $flag->household_match_flag,
            'beneficiaryName' => (string) ($flag->beneficiary?->full_name ?? 'Unknown'),
            'matchedName' => (string) ($flag->matchedBeneficiary?->full_name ?? 'Existing Record'),
            'dateLabel' => $flag->created_at ? $flag->created_at->format('M j') : '',
            'url' => route('duplicates.index', ['status' => 'pending']),
        ];
    })->values()->all();

    $recentActivityItems = $recentAuditLogs->map(function ($log) {
        $actorName = (string) ($log->user?->name ?? 'System');
        $parts = preg_split('/\s+/', trim($actorName)) ?: ['SY'];
        $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : substr($parts[0], 1, 1)));

        return [
            'id' => (int) $log->id,
            'actorName' => $actorName,
            'actorInitials' => $initials ?: 'SY',
            'action' => (string) $log->action,
            'description' => (string) ($log->description ?? $log->action),
            'timeAgo' => $log->created_at ? $log->created_at->diffForHumans(null, true, true) : '',
            'timestampPht' => $log->created_at ? $log->created_at->timezone(config('app.timezone'))->format('M d, Y h:i A') . ' PHT' : '',
        ];
    })->values()->all();

    $municipalBreakdown = [];
    foreach ($municipalLabels as $idx => $muni) {
        $municipalBreakdown[] = [
            'municipality' => (string) $muni,
            'beneficiaries' => (int) ($municipalBeneficiaryCounts[$idx] ?? 0),
            'duplicates' => (int) ($municipalDuplicateCounts[$idx] ?? 0),
        ];
    }

    $municipalDuplicateDist = [];
    foreach ($municipalDuplicateDistribution as $muni => $count) {
        $municipalDuplicateDist[] = [
            'name' => (string) $muni,
            'value' => (int) $count,
        ];
    }

    $recentBenItems = $recentBeneficiaries->map(function ($b) {
        return [
            'id' => (int) $b->id,
            'fullName' => (string) $b->full_name,
            'municipality' => (string) ($b->municipality ?? '—'),
            'barangay' => (string) ($b->barangay ?? ''),
            'dateOfBirth' => $b->date_of_birth ? $b->date_of_birth->format('M d, Y') : '—',
            'encodedBy' => (string) ($b->creator?->name ?? '—'),
            'url' => route('beneficiaries.show', $b),
        ];
    })->values()->all();

    $dashboardPayload = [
        'user' => [
            'name' => (string) $user->name,
            'firstName' => $firstName,
            'role' => (string) ($user->roles->first()?->name ?? 'User'),
            'canEdit' => $canEdit,
            'isAdmin' => $isAdmin,
        ],
        'meta' => [
            'currentYear' => $currentYear,
            'isTupadOnly' => $isTupadOnly,
            'todayIso' => now()->format('Y-m-d'),
            'todayLabel' => now()->format('M d, Y'),
            'dateRangeLabel' => now()->subDays(29)->format('M j') . ' – ' . now()->format('M j, Y'),
            'initialPhtClock' => now()->format('M d, Y · h:i:s A') . ' PHT',
        ],
        'routes' => [
            'beneficiariesIndex' => route('beneficiaries.index'),
            'beneficiariesCreate' => route('beneficiaries.create'),
            'projectsIndex' => route('projects.index'),
            'projectsCreate' => route('projects.create'),
            'importIndex' => route('import.index'),
            'duplicatesIndex' => route('duplicates.index'),
            'duplicatesPending' => route('duplicates.index', ['status' => 'pending']),
            'auditIndex' => route('audit.index'),
            'reportsIndex' => route('reports.index'),
        ],
        'kpis' => [
            'totalBeneficiaries' => (int) $totalBeneficiaries,
            'cleanRecords' => (int) $cleanRecords,
            'pendingDuplicates' => (int) $pendingDuplicates,
            'totalDuplicates' => (int) $totalDuplicates,
            'resolvedDuplicates' => (int) $resolvedDuplicates,
            'totalImplementations' => (int) $totalImplementations,
            'totalAssignedBeneficiaries' => (int) $totalAssignedBeneficiaries,
            'deltas' => $kpiDeltas,
        ],
        'pendingRiskBands' => $pendingRiskBands,
        'dailyActivity' => $dailyActivity,
        'monthlyActivity' => $monthlyActivity,
        'statusBreakdown' => $statusBreakdown,
        'timelineProjects' => $timelineProjects,
        'recentDuplicates' => $recentDuplicateItems,
        'recentAuditLogs' => $recentActivityItems,
        'municipalBreakdown' => $municipalBreakdown,
        'municipalDuplicateDistribution' => $municipalDuplicateDist,
        'recentBeneficiaries' => $recentBenItems,
    ];
@endphp

<script id="dole-dashboard-data" type="application/json">@json($dashboardPayload)</script>

{{-- Server-rendered initial shell replaced immediately by the shadcn/ui React Dashboard --}}
<div id="dole-dashboard-root">
    <div class="mx-auto max-w-[1440px] space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-foreground">
                    Welcome back, {{ $user->name }}
                </h1>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ $isTupadOnly ? 'TUPAD operations overview across Bukidnon.' : 'DOLE-CARE operations overview across Bukidnon.' }}
                </p>
            </div>
            <div class="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-white px-3 text-xs font-medium text-foreground shadow-2xs tabular-nums">
                <span>{{ now()->format('M d, Y · h:i:s A') }} PHT</span>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <a href="{{ route('beneficiaries.index') }}" class="rounded-2xl border border-border bg-white p-4.5 shadow-2xs">
                <p class="text-xs text-muted-foreground">Total Beneficiaries Registered</p>
                <p class="mt-3 text-2xl font-semibold text-foreground tabular-nums">{{ number_format($totalBeneficiaries) }}</p>
            </a>
            <a href="{{ route('beneficiaries.index') }}" class="rounded-2xl border border-border bg-white p-4.5 shadow-2xs">
                <p class="text-xs text-muted-foreground">Verified Clean</p>
                <p class="mt-3 text-2xl font-semibold text-foreground tabular-nums">{{ number_format($cleanRecords) }}</p>
            </a>
            <a href="{{ route('duplicates.index', ['status' => 'pending']) }}" class="rounded-2xl border border-border bg-white p-4.5 shadow-2xs">
                <p class="text-xs text-muted-foreground">Pending Flags</p>
                <p class="mt-3 text-2xl font-semibold text-foreground tabular-nums">{{ number_format($pendingDuplicates) }}</p>
            </a>
            <a href="{{ route('projects.index') }}" class="rounded-2xl border border-border bg-white p-4.5 shadow-2xs">
                <p class="text-xs text-muted-foreground">TUPAD Implementations</p>
                <p class="mt-3 text-2xl font-semibold text-foreground tabular-nums">{{ number_format($totalImplementations) }}</p>
            </a>
        </div>

        <div class="rounded-2xl border border-border bg-white p-5 shadow-2xs space-y-2">
            <h2 class="text-sm font-semibold text-foreground">Municipal Breakdown &amp; Duplicate Distribution</h2>
            <p class="text-xs text-muted-foreground">Total Beneficiaries per Municipality across Bukidnon LGUs.</p>
            <div id="chartMunicipalBeneficiaries" class="sr-only"></div>
            <div id="chartMunicipalDuplicates" class="sr-only"></div>
            <div class="flex flex-wrap items-center gap-3 pt-1 text-[11px] text-muted-foreground">
                <span class="font-medium text-foreground">Duplication Risk Level:</span>
                <span>100%</span>
                <span>85%–99%</span>
                <span>70%–84%</span>
                <span>&lt;70%</span>
            </div>
        </div>
    </div>
</div>
@endsection
