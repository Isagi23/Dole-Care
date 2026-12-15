<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\Program;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParticipationHistoryController extends Controller
{
    /**
     * Privacy-safe beneficiary yearly participation lookup.
     * Exposes only Name, Program, Year, Municipality/Barangay, and Status — never sensitive PII.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search'));
        $year = $request->filled('year') && ctype_digit((string) $request->input('year'))
            ? (int) $request->input('year')
            : null;
        $projectId = trim((string) $request->input('project_id'));
        $programCode = strtoupper(trim((string) $request->input('program')));
        $municipality = trim((string) $request->input('municipality'));

        $query = BeneficiaryProgram::query()
            ->select([
                'beneficiary_programs.id',
                'beneficiary_programs.beneficiary_id',
                'beneficiary_programs.program_id',
                'beneficiary_programs.project_id',
                'beneficiary_programs.availment_year',
                'beneficiary_programs.status',
            ])
            ->with([
                'beneficiary:id,full_name,first_name,middle_name,last_name,suffix,barangay,municipality',
                'program:id,code,name',
                'project:id,name,year',
            ])
            ->whereHas('beneficiary');

        if ($search !== '') {
            $query->whereHas('beneficiary', function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%");
            });
        }

        if ($year !== null) {
            $query->where(function ($q) use ($year) {
                $q->where('availment_year', $year)
                    ->orWhereHas('project', fn ($pq) => $pq->where('year', $year));
            });
        }

        if ($projectId === 'unassigned') {
            $query->whereNull('project_id');
        } elseif ($projectId !== '' && ctype_digit($projectId)) {
            $query->where('project_id', (int) $projectId);
        }

        if ($programCode !== '') {
            $query->whereHas('program', fn ($q) => $q->where('code', $programCode));
        }

        if ($municipality !== '') {
            $query->whereHas('beneficiary', fn ($q) => $q->where('municipality', $municipality));
        }

        $records = $query
            ->orderByDesc('availment_year')
            ->orderByDesc('id')
            ->paginate($this->resolvePerPage($request, 10))
            ->withQueryString();

        $availableYears = BeneficiaryProgram::forActiveBeneficiaries()
            ->whereNotNull('availment_year')
            ->distinct()
            ->pluck('availment_year')
            ->merge(Project::query()->whereNotNull('year')->distinct()->pluck('year'))
            ->map(fn ($y) => (int) $y)
            ->filter(fn (int $y) => $y > 0)
            ->unique()
            ->sortDesc()
            ->values();

        $programs = Program::enabled()->orderBy('code')->get(['id', 'code', 'name']);
        $projects = Project::query()
            ->whereIn('program_id', $programs->pluck('id'))
            ->orderByDesc('year')
            ->orderBy('name')
            ->get(['id', 'name', 'year']);
        $municipalities = Beneficiary::BUKIDNON_MUNICIPALITIES;

        return view('history.index', compact(
            'records',
            'availableYears',
            'programs',
            'projects',
            'municipalities',
            'search',
            'year',
            'projectId',
            'programCode',
            'municipality',
        ));
    }
}
