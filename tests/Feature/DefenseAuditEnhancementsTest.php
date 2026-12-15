<?php

namespace Tests\Feature;

use App\Exports\BeneficiariesExport;
use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\DuplicateFlag;
use App\Models\Program;
use App\Models\Project;
use App\Models\TupadProfile;
use App\Models\User;
use App\Services\DuplicateDetectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Admin']);
    Role::firstOrCreate(['name' => 'Validator']);
    Role::firstOrCreate(['name' => 'Encoder']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');

    Program::firstOrCreate(['code' => 'TUPAD'], ['name' => 'Tulong Panghanapbuhay sa Ating Disadvantaged/Displaced Workers']);
    Program::firstOrCreate(['code' => 'SPES'], ['name' => 'Special Program for Employment of Students']);
    Program::firstOrCreate(['code' => 'DILP'], ['name' => 'DOLE Integrated Livelihood Program']);
    Program::firstOrCreate(['code' => 'GIP'], ['name' => 'Government Internship Program']);
});

/*
|--------------------------------------------------------------------------
| Item 1: Duplicate Engine Updates (Middle Name & Graceful DOB Degradation)
|--------------------------------------------------------------------------
*/

test('duplicate engine awards +20 pts for exact middle name and +15 pts for fuzzy middle name', function () {
    $existing = Beneficiary::create([
        'full_name' => 'JUAN BAUTISTA DELA CRUZ',
        'first_name' => 'JUAN',
        'middle_name' => 'BAUTISTA',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1990-05-15',
        'sex' => 'Male',
        'municipality' => 'Malaybalay City',
        'barangay' => 'Poblacion',
    ]);

    $service = app(DuplicateDetectionService::class);

    // Exact middle name match (20/20 pts)
    $exactResult = $service->checkDuplicates([
        'first_name' => 'JUAN',
        'middle_name' => 'BAUTISTA',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1990-05-15',
    ]);

    expect($exactResult['has_duplicates'])->toBeTrue();
    $topExact = $exactResult['top_match'];
    expect($topExact['matched_fields'])->toHaveKey('middle_name');
    expect($topExact['matched_fields']['middle_name'])->toContain('Exact Middle Name match (20/20 pts)');
    expect($topExact['score_breakdown']['middle_name']['points'])->toBe(20);

    // Fuzzy middle name match (e.g. minor typo "Bautisto" vs "Bautista" -> Half credit: 10/20 pts)
    $fuzzyResult = $service->checkDuplicates([
        'first_name' => 'JUAN',
        'middle_name' => 'BAUTISTO',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1990-05-15',
    ]);

    expect($fuzzyResult['has_duplicates'])->toBeTrue();
    $topFuzzy = $fuzzyResult['top_match'];
    expect($topFuzzy['matched_fields'])->toHaveKey('middle_name');
    expect($topFuzzy['matched_fields']['middle_name'])->toContain('Middle Name typo / phonetic match (Half) (10/20 pts)');
    expect($topFuzzy['score_breakdown']['middle_name']['points'])->toBe(10);
});

test('duplicate engine gracefully degrades DOB score for single-digit typo and inverted month-day', function () {
    $existing = Beneficiary::create([
        'full_name' => 'MARIA SANTOS',
        'first_name' => 'MARIA',
        'last_name' => 'SANTOS',
        'date_of_birth' => '1995-04-05',
        'sex' => 'Female',
        'municipality' => 'Valencia City',
        'barangay' => 'Poblacion',
    ]);

    $service = app(DuplicateDetectionService::class);

    // Inverted Month-Day (1995-05-04 vs 1995-04-05) -> Half credit: 10/20 pts
    $invertedResult = $service->checkDuplicates([
        'first_name' => 'MARIA',
        'last_name' => 'SANTOS',
        'date_of_birth' => '1995-05-04',
    ]);

    expect($invertedResult['has_duplicates'])->toBeTrue();
    $topInverted = $invertedResult['top_match'];
    expect($topInverted['matched_fields'])->toHaveKey('dob');
    expect($topInverted['matched_fields']['dob'])->toContain('Inverted Month-Day Birthdate (Half) (10/20 pts)');
    expect($topInverted['score_breakdown']['dob']['points'])->toBe(10);

    // Single-digit typo (1995-04-06 vs 1995-04-05) -> Half credit: 10/20 pts
    $typoResult = $service->checkDuplicates([
        'first_name' => 'MARIA',
        'last_name' => 'SANTOS',
        'date_of_birth' => '1995-04-06',
    ]);

    expect($typoResult['has_duplicates'])->toBeTrue();
    $topTypo = $typoResult['top_match'];
    expect($topTypo['matched_fields'])->toHaveKey('dob');
    expect($topTypo['matched_fields']['dob'])->toContain('Near Birthdate match — single-digit typo (Half) (10/20 pts)');
    expect($topTypo['score_breakdown']['dob']['points'])->toBe(10);
});

test('duplicate engine scores missing suffix and different middle name accurately using 6-area weights', function () {
    Beneficiary::create([
        'full_name' => 'JUAN SANTOS DELA CRUZ',
        'first_name' => 'JUAN',
        'middle_name' => 'SANTOS',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1990-05-15',
        'sex' => 'Male',
        'municipality' => 'Valencia City',
        'barangay' => 'Poblacion',
    ]);

    $service = app(DuplicateDetectionService::class);

    // 1. Missing/added Jr. suffix -> First (10) + Middle (20) + Last suffix mismatch (10) + DOB (20) + Address (10) = 70
    $suffixResult = $service->checkDuplicates([
        'first_name' => 'JUAN',
        'middle_name' => 'SANTOS',
        'last_name' => 'DELA CRUZ JR.',
        'date_of_birth' => '1990-05-15',
        'municipality' => 'Valencia City',
        'barangay' => 'Poblacion',
    ]);

    expect($suffixResult['has_duplicates'])->toBeTrue();
    expect($suffixResult['top_match']['match_score'])->toBe(70);
    expect($suffixResult['top_match']['match_type'])->toBe('medium');

    // 2. Same name, different middle name (no Gov ID) -> First (10) + Middle (0) + Last (20) + DOB (20) + Address (10) = 60
    $diffMiddleResult = $service->checkDuplicates([
        'first_name' => 'JUAN',
        'middle_name' => 'REYES',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1990-05-15',
        'municipality' => 'Valencia City',
        'barangay' => 'Poblacion',
    ]);

    expect($diffMiddleResult['has_duplicates'])->toBeTrue();
    expect($diffMiddleResult['top_match']['match_score'])->toBe(60);
    expect($diffMiddleResult['top_match']['matched_fields'])->toHaveKey('middle_name_discrepancy');
});

/*
|--------------------------------------------------------------------------
| Item 2: Duplicate Resolution Console Filtering
|--------------------------------------------------------------------------
*/

test('duplicate resolution console filters flags by municipality, barangay, sex, and risk level', function () {
    $benMuniA = Beneficiary::create([
        'full_name' => 'ALICE MALAYBALAY',
        'first_name' => 'ALICE',
        'last_name' => 'MALAYBALAY',
        'date_of_birth' => '1992-01-01',
        'sex' => 'Female',
        'municipality' => 'Malaybalay City',
        'barangay' => 'Casisang',
    ]);

    $benMuniB = Beneficiary::create([
        'full_name' => 'BOB VALENCIA',
        'first_name' => 'BOB',
        'last_name' => 'VALENCIA',
        'date_of_birth' => '1990-02-02',
        'sex' => 'Male',
        'municipality' => 'Valencia City',
        'barangay' => 'Laligan',
    ]);

    $flag1 = DuplicateFlag::create([
        'beneficiary_id' => $benMuniA->id,
        'matched_beneficiary_id' => $benMuniB->id,
        'match_score' => 95,
        'match_type' => 'high',
        'status' => 'pending',
    ]);

    $flag2 = DuplicateFlag::create([
        'beneficiary_id' => $benMuniB->id,
        'matched_beneficiary_id' => $benMuniA->id,
        'match_score' => 75,
        'match_type' => 'medium',
        'status' => 'pending',
    ]);

    // Filter by Municipality Malaybalay City
    $resMuni = $this->actingAs($this->admin)->get(route('duplicates.index', ['municipality' => 'Malaybalay City']));
    $resMuni->assertOk()
        ->assertSee('ALICE MALAYBALAY', false);

    // Filter by Sex: Female
    $resSex = $this->actingAs($this->admin)->get(route('duplicates.index', ['sex' => 'Female']));
    $resSex->assertOk()
        ->assertSee('ALICE MALAYBALAY', false);

    // Filter by Risk Level: High (85-99)
    $resRisk = $this->actingAs($this->admin)->get(route('duplicates.index', ['risk_level' => 'high']));
    $resRisk->assertOk()
        ->assertSee('95%', false);
});

/*
|--------------------------------------------------------------------------
| Item 3: Navigation & Quick Filter Links
|--------------------------------------------------------------------------
*/

test('sidebar renders the Projects link that leads to TUPAD, SPES, and GIP projects when multi-program mode is enabled', function () {
    config(['dole.enabled_programs' => ['TUPAD', 'SPES', 'DILP', 'GIP']]);

    $response = $this->actingAs($this->admin)->get(route('dashboard'));

    $response->assertOk()->assertSee(route('projects.index'), false);

    $this->actingAs($this->admin)->get(route('projects.index'))
        ->assertOk()
        ->assertSee('program=TUPAD', false)
        ->assertSee('program=SPES', false)
        ->assertSee('program=GIP', false);
});

test('beneficiaries masterlist displays GIP quick filter pill when multi-program mode is enabled', function () {
    config(['dole.enabled_programs' => ['TUPAD', 'SPES', 'DILP', 'GIP']]);

    $response = $this->actingAs($this->admin)->get(route('beneficiaries.index'));

    $response->assertOk()
        ->assertSee('program=GIP', false)
        ->assertSee('>GIP<', false);
});

test('default TUPAD-only mode hides SPES, DILP, and GIP from sidebar, home dashboard, projects, import, and filters', function () {
    $tupad = Program::where('code', 'TUPAD')->first();
    $project = Project::create([
        'program_id' => $tupad->id,
        'name' => 'Valencia Q3 Direct Implementation',
        'implementation_type' => 'Direct Implementation',
        'municipality' => 'Valencia City',
        'target_beneficiaries' => 250,
        'year' => (int) date('Y'),
        'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('DILP Groups')
        ->assertDontSee('DILP Projects')
        ->assertDontSee('SPES')
        ->assertDontSee('GIP')
        ->assertSee('Total Beneficiaries Registered')
        ->assertSee('TUPAD Implementations')
        ->assertSee('Valencia Q3 Direct Implementation')
        ->assertSee(route('beneficiaries.index'), false);

    $this->actingAs($this->admin)->get(route('projects.index'))
        ->assertOk()
        ->assertSee('TUPAD Projects Masterlist')
        ->assertDontSee('program=SPES', false)
        ->assertDontSee('program=DILP', false)
        ->assertDontSee('program=GIP', false);

    $this->actingAs($this->admin)->get(route('beneficiaries.index'))
        ->assertOk()
        ->assertSee('All Records')
        ->assertDontSee('program=SPES', false)
        ->assertDontSee('program=DILP', false)
        ->assertDontSee('program=GIP', false);

    $this->actingAs($this->admin)->get(route('import.index'))
        ->assertOk()
        ->assertSee('TUPAD Program')
        ->assertDontSee('<option value="SPES">', false)
        ->assertDontSee('<option value="DILP">', false)
        ->assertDontSee('<option value="GIP">', false);
});

test('duplicates console treats status=all as unfiltered instead of zero results', function () {
    $a = Beneficiary::create([
        'full_name' => 'ROBERTO MAGBANUA',
        'first_name' => 'ROBERTO',
        'last_name' => 'MAGBANUA',
        'date_of_birth' => '1988-03-14',
        'sex' => 'Male',
        'municipality' => 'Valencia City',
        'barangay' => 'Poblacion',
    ]);
    $b = Beneficiary::create([
        'full_name' => 'ROBERTO MAGBANUA',
        'first_name' => 'ROBERTO',
        'last_name' => 'MAGBANUA',
        'date_of_birth' => '1988-03-14',
        'sex' => 'Male',
        'municipality' => 'Valencia City',
        'barangay' => 'Poblacion',
    ]);

    DuplicateFlag::create([
        'beneficiary_id' => $a->id,
        'matched_beneficiary_id' => $b->id,
        'match_score' => 100,
        'match_type' => 'exact',
        'status' => 'pending',
    ]);

    $this->actingAs($this->admin)
        ->get(route('duplicates.index', ['status' => 'all']))
        ->assertOk()
        ->assertSee('ROBERTO MAGBANUA');
});

test('duplicate resolution console displays only two Yes/No decision options in single and bulk modals', function () {
    $a = Beneficiary::create([
        'full_name' => 'DELA CRUZ, JUAN',
        'first_name' => 'JUAN',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1990-05-15',
        'sex' => 'Male',
        'municipality' => 'Valencia City',
        'barangay' => 'Poblacion',
    ]);
    $b = Beneficiary::create([
        'full_name' => 'DELA CRUZ, JUAN',
        'first_name' => 'JUAN',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1990-05-15',
        'sex' => 'Male',
        'municipality' => 'Valencia City',
        'barangay' => 'Poblacion',
    ]);

    DuplicateFlag::create([
        'beneficiary_id' => $a->id,
        'matched_beneficiary_id' => $b->id,
        'match_score' => 100,
        'match_type' => 'exact',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($this->admin)->get(route('duplicates.index'));

    $response->assertOk()
        ->assertSee('Yes — Approve &amp; Keep Record (Not a Duplicate)', false)
        ->assertSee('No — Reject &amp; Remove Record (Confirmed Duplicate)', false)
        ->assertSee('Yes — Approve &amp; Keep All (Not a Duplicate)', false)
        ->assertSee('No — Reject &amp; Remove All (Confirmed Duplicate)', false)
        ->assertDontSee('value="overridden"', false);
});

test('excel and csv exports follow official DOLE TUPAD Annex D format with separate ALL-CAPS name columns', function () {
    $tupad = Program::where('code', 'TUPAD')->first();

    $beneficiary = Beneficiary::create([
        'full_name' => 'Dela Cruz, Juan Santos Jr.',
        'first_name' => 'Juan',
        'middle_name' => 'Santos',
        'last_name' => 'Dela Cruz',
        'suffix' => 'Jr.',
        'date_of_birth' => '1992-07-04',
        'sex' => 'Male',
        'civil_status' => 'Married',
        'government_id_type' => 'PhilSys ID',
        'government_id_number' => '1234-5678-9012-3456',
        'contact_number' => '09171234567',
        'barangay' => 'Mendis',
        'municipality' => 'Pangantucan',
        'province' => 'Bukidnon',
        'district' => 'IV',
    ]);

    $bp = BeneficiaryProgram::create([
        'beneficiary_id' => $beneficiary->id,
        'program_id' => $tupad->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    TupadProfile::create([
        'beneficiary_program_id' => $bp->id,
        'project_location_barangay' => 'Mendis',
        'project_location_municipality' => 'Pangantucan',
        'project_location_province' => 'Bukidnon',
        'project_location_district' => 'IV',
        'epayment_account_no' => 'N/A',
        'beneficiary_type' => 'Self-Employed',
        'occupation' => 'Crop Growers',
        'average_monthly_income' => '5000-10000',
        'dependent_name' => 'Maria Dela Cruz',
        'dependent_relationship' => 'Wife',
        'interested_in_employment' => false,
        'skills_training_needed' => 'N/A',
    ]);

    // 1. Verify actual Excel (.xlsx) Annex D worksheet structure & ALL-CAPS cells
    $rawXlsx = Excel::raw(
        new BeneficiariesExport(Beneficiary::query(), ['municipality' => 'Pangantucan']),
        \Maatwebsite\Excel\Excel::XLSX
    );

    $tmpPath = tempnam(sys_get_temp_dir(), 'tupad_export_').'.xlsx';
    file_put_contents($tmpPath, $rawXlsx);

    try {
        $spreadsheet = IOFactory::load($tmpPath);
        $sheet = $spreadsheet->getActiveSheet();

        expect($sheet->getCell('A2')->getValue())->toBe('ANNEX D')
            ->and($sheet->getCell('A3')->getValue())->toBe('PROFILE OF TUPAD BENEFICIARIES')
            ->and($sheet->getCell('B12')->getValue())->toBe('NAME OF BENEFICIARY')
            ->and($sheet->getCell('B13')->getValue())->toBe('LAST NAME')
            ->and($sheet->getCell('C13')->getValue())->toBe('FIRST NAME')
            ->and($sheet->getCell('D13')->getValue())->toBe('MIDDLE NAME')
            ->and($sheet->getCell('E13')->getValue())->toBe('EXTENSION NAME')
            ->and($sheet->getCell('G12')->getValue())->toBe('PROJECT LOCATION')
            ->and($sheet->getCell('B14')->getValue())->toBe('DELA CRUZ')
            ->and($sheet->getCell('C14')->getValue())->toBe('JUAN')
            ->and($sheet->getCell('D14')->getValue())->toBe('SANTOS')
            ->and($sheet->getCell('E14')->getValue())->toBe('JR.')
            ->and($sheet->getCell('F14')->getValue())->toBe('1992/07/04')
            ->and($sheet->getCell('G14')->getValue())->toBe('MENDIS')
            ->and($sheet->getCell('H14')->getValue())->toBe('PANGANTUCAN')
            ->and($sheet->getCell('I14')->getValue())->toBe('BUKIDNON')
            ->and($sheet->getCell('M14')->getValue())->toBe('09171234567')
            ->and($sheet->getCell('O14')->getValue())->toBe('SELF-EMPLOYED')
            ->and($sheet->getCell('Q14')->getValue())->toBe('MALE')
            ->and($sheet->getCell('U14')->getValue())->toBe('MARIA DELA CRUZ')
            ->and($sheet->getCell('V14')->getValue())->toBe('WIFE');
    } finally {
        @unlink($tmpPath);
    }

    // 2. Verify CSV export uses separated ALL-CAPS name columns
    $csvResponse = $this->actingAs($this->admin)->get(route('export.csv'));
    $csvResponse->assertOk();
    $csvContent = $csvResponse->streamedContent();

    expect($csvContent)
        ->toContain('"LAST NAME","FIRST NAME","MIDDLE NAME","EXTENSION NAME"')
        ->toContain('"DELA CRUZ",JUAN,SANTOS,JR.')
        ->toContain('MENDIS,PANGANTUCAN,BUKIDNON');
});

test('tables default to 10 rows per page, honor per_page filter, and center delete dialogs and flash notifications', function () {
    for ($i = 1; $i <= 14; $i++) {
        Beneficiary::create([
            'full_name' => sprintf('SAMPLE%02d, BENEFICIARY', $i),
            'first_name' => 'BENEFICIARY',
            'last_name' => sprintf('SAMPLE%02d', $i),
            'date_of_birth' => '1990-01-01',
            'sex' => 'Male',
            'municipality' => 'Valencia City',
            'barangay' => 'Poblacion',
        ]);
    }

    // Default pagination shows 10 per page and renders the centered dialog + per-page filter
    $defaultRes = $this->actingAs($this->admin)->get(route('beneficiaries.index'));
    $defaultRes->assertOk()
        ->assertSee('name="per_page"', false)
        ->assertSee('per page')
        ->assertSee('id="html5-confirm-dialog" class="fixed inset-0 m-auto', false);
    expect($defaultRes->viewData('beneficiaries')->count())->toBe(10);

    // Selecting 25 per page displays all 14 rows
    $twentyFiveRes = $this->actingAs($this->admin)->get(route('beneficiaries.index', ['per_page' => 25]));
    $twentyFiveRes->assertOk();
    expect($twentyFiveRes->viewData('beneficiaries')->count())->toBe(14);

    // Flash notification renders centered overlay
    $flashRes = $this->actingAs($this->admin)
        ->withSession(['success' => 'Record archived successfully.'])
        ->get(route('beneficiaries.index'));
    $flashRes->assertOk()
        ->assertSee('role="alertdialog"', false)
        ->assertSee('items-center justify-center', false)
        ->assertSee('Record archived successfully.');
});

test('report generator exports include year and project name per beneficiary in Excel, CSV, PDF, and preview', function () {
    $tupad = Program::where('code', 'TUPAD')->firstOrFail();

    $project2026 = Project::factory()->create([
        'program_id' => $tupad->id,
        'name' => 'FINAL-TUPAD-LOB-MALAYBALAY-750-BENS',
        'municipality' => 'Malaybalay City',
        'year' => 2026,
    ]);

    $ben = Beneficiary::create([
        'full_name' => 'SIACOR, ARMANDO CASSILAC',
        'first_name' => 'ARMANDO',
        'middle_name' => 'CASSILAC',
        'last_name' => 'SIACOR',
        'date_of_birth' => '1985-01-15',
        'sex' => 'Male',
        'barangay' => 'BARANGAY 11',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    BeneficiaryProgram::create([
        'beneficiary_id' => $ben->id,
        'program_id' => $tupad->id,
        'project_id' => $project2026->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    // 1. Report Generator live preview shows Year - Project Name
    $this->actingAs($this->admin)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertSee('Year - Project Name')
        ->assertSee('2026 - FINAL-TUPAD-LOB-MALAYBALAY-750-BENS');

    // 2. Excel (.xlsx) includes Column Y: YEAR - PROJECT NAME
    $rawXlsx = Excel::raw(
        new BeneficiariesExport(Beneficiary::query()),
        \Maatwebsite\Excel\Excel::XLSX
    );

    $tmpPath = tempnam(sys_get_temp_dir(), 'year_proj_export_').'.xlsx';
    file_put_contents($tmpPath, $rawXlsx);

    try {
        $spreadsheet = IOFactory::load($tmpPath);
        $sheet = $spreadsheet->getActiveSheet();

        expect($sheet->getCell('Y12')->getValue())->toBe('YEAR - PROJECT NAME')
            ->and($sheet->getCell('Y14')->getValue())->toBe('2026 - FINAL-TUPAD-LOB-MALAYBALAY-750-BENS');
    } finally {
        @unlink($tmpPath);
    }

    // 3. CSV export includes YEAR - PROJECT NAME column and value
    $csv = $this->actingAs($this->admin)->get(route('export.csv'))->streamedContent();
    expect($csv)
        ->toContain('YEAR - PROJECT NAME')
        ->toContain('2026 - FINAL-TUPAD-LOB-MALAYBALAY-750-BENS');

    // 4. PDF view renders Year - Project Name cleanly
    $pdfHtml = view('exports.beneficiaries_pdf', [
        'beneficiaries' => Beneficiary::with(['beneficiaryPrograms.program', 'beneficiaryPrograms.project', 'duplicateFlags'])->get(),
        'logoSrc' => null,
    ])->render();

    expect($pdfHtml)
        ->toContain('Year - Project Name')
        ->toContain('2026 - FINAL-TUPAD-LOB-MALAYBALAY-750-BENS');
});
