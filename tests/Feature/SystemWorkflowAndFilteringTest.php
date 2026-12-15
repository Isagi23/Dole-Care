<?php

use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\DuplicateFlag;
use App\Models\Program;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('email', 'admin@dole-bukidnon.gov.ph')->firstOrFail();
    $this->tupad = Program::where('code', 'TUPAD')->firstOrFail();
    $this->actingAs($this->admin);
});

test('beneficiaries masterlist filters by search, address, municipality, senior DOB age, PWD, and pending duplicate flags, and bulk-archive honors active filters', function () {
    $seniorByDob = Beneficiary::create([
        'full_name' => 'GARCIA, ROBERTO CRUZ',
        'first_name' => 'ROBERTO',
        'middle_name' => 'CRUZ',
        'last_name' => 'GARCIA',
        'date_of_birth' => now()->subYears(65)->format('Y-m-d'),
        'sex' => 'Male',
        'government_id_number' => 'ID-SENIOR-001',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
        'address' => 'Purok 7 Maharlika',
        'is_senior_citizen' => false,
        'is_pwd' => false,
    ]);

    $pwdBeneficiary = Beneficiary::create([
        'full_name' => 'REYES, CLARITA LUNA',
        'first_name' => 'CLARITA',
        'middle_name' => 'LUNA',
        'last_name' => 'REYES',
        'date_of_birth' => '1992-04-10',
        'sex' => 'Female',
        'government_id_number' => 'ID-PWD-002',
        'barangay' => 'BAGONTAAS',
        'municipality' => 'Valencia City',
        'address' => 'Zone 3 Riverside',
        'is_senior_citizen' => false,
        'is_pwd' => true,
    ]);

    $regularBeneficiary = Beneficiary::create([
        'full_name' => 'BAUTISTA, MARCO DIZON',
        'first_name' => 'MARCO',
        'middle_name' => 'DIZON',
        'last_name' => 'BAUTISTA',
        'date_of_birth' => '1994-07-12',
        'sex' => 'Male',
        'government_id_number' => 'ID-REG-003',
        'barangay' => 'SUMPONG',
        'municipality' => 'Malaybalay City',
        'is_senior_citizen' => false,
        'is_pwd' => false,
    ]);

    // Search by barangay and street address works
    $this->get(route('beneficiaries.index', ['search' => 'Maharlika']))
        ->assertOk()
        ->assertSee('GARCIA, ROBERTO')
        ->assertDontSee('REYES, CLARITA');

    // Seniors (60+) filter finds 65-year-old by DOB even if is_senior_citizen checkbox was false
    $this->get(route('beneficiaries.index', ['sector' => 'senior']))
        ->assertOk()
        ->assertSee('GARCIA, ROBERTO')
        ->assertDontSee('REYES, CLARITA')
        ->assertDontSee('BAUTISTA, MARCO');

    // PWD filter + Select Overall Bulk Archive ONLY archives PWD beneficiaries (does NOT touch others!)
    $this->post(route('beneficiaries.bulk-delete'), [
        'delete_all_matching' => '1',
        'sector' => 'pwd',
    ])->assertRedirect(route('beneficiaries.index'));

    expect(Beneficiary::whereKey($pwdBeneficiary->id)->exists())->toBeFalse()
        ->and(Beneficiary::onlyTrashed()->whereKey($pwdBeneficiary->id)->exists())->toBeTrue()
        ->and(Beneficiary::whereKey($seniorByDob->id)->exists())->toBeTrue()
        ->and(Beneficiary::whereKey($regularBeneficiary->id)->exists())->toBeTrue();

    // Archives page filters cleanly by barangay/municipality and only lists municipalities with archived records
    $archivedRes = $this->get(route('beneficiaries.archived', ['search' => 'BAGONTAAS', 'municipality' => 'Valencia City']));
    $archivedRes->assertOk()
        ->assertSee('REYES, CLARITA');
    expect($archivedRes->viewData('municipalities')->all())->toBe(['Valencia City']);
});

test('editing a beneficiary to match an existing record automatically creates a 100% duplicate flag and duplicate flags search works by ID, barangay, and municipality', function () {
    $existing = Beneficiary::create([
        'full_name' => 'MENDOZA, ELENA RAMOS',
        'first_name' => 'ELENA',
        'middle_name' => 'RAMOS',
        'last_name' => 'MENDOZA',
        'date_of_birth' => '1990-05-14',
        'sex' => 'Female',
        'civil_status' => 'Single',
        'government_id_number' => '9988-7766-5544',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $existing->id,
        'program_id' => $this->tupad->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    $other = Beneficiary::create([
        'full_name' => 'TORRES, LIZA CRUZ',
        'first_name' => 'LIZA',
        'middle_name' => 'CRUZ',
        'last_name' => 'TORRES',
        'date_of_birth' => '1993-01-01',
        'sex' => 'Female',
        'civil_status' => 'Single',
        'government_id_number' => '1122-3344-5566',
        'barangay' => 'SUMPONG',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $other->id,
        'program_id' => $this->tupad->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    // Update $other to collide identically with $existing
    $this->put(route('beneficiaries.update', $other), [
        'first_name' => 'ELENA',
        'middle_name' => 'RAMOS',
        'last_name' => 'MENDOZA',
        'date_of_birth' => '1990-05-14',
        'sex' => 'Female',
        'civil_status' => 'Single',
        'government_id_number' => '9988-7766-5544',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ])->assertRedirect(route('beneficiaries.show', $other));

    $flag = DuplicateFlag::activeRecords()->first();
    expect($flag)->not->toBeNull()
        ->and((int) $flag->match_score)->toBe(100);

    // Search Duplicate Flags by Government ID and by Barangay
    $this->get(route('duplicates.index', ['search' => '9988-7766-5544']))
        ->assertOk()
        ->assertSee('MENDOZA, ELENA');

    $this->get(route('duplicates.index', ['search' => 'CASISANG', 'risk_level' => 'exact', 'sex' => 'Female']))
        ->assertOk()
        ->assertSee('MENDOZA, ELENA');

    // Beneficiary Masterlist Flagged Duplicates quick filter finds both flagged records
    $this->get(route('beneficiaries.index', ['has_duplicates' => 1]))
        ->assertOk()
        ->assertSee('MENDOZA, ELENA');

    // Resolving as Not a Duplicate removes them from the pending Flagged Duplicates filter automatically
    $this->post(route('duplicates.resolve', $flag), [
        'status' => 'resolved_not_duplicate',
        'remarks' => 'Verified distinct individuals',
    ])->assertRedirect();

    $this->flushSession();

    $this->get(route('beneficiaries.index', ['has_duplicates' => 1]))
        ->assertOk()
        ->assertDontSee('MENDOZA, ELENA');
});

test('end-to-end project import, filtering, archiving, restoring, and project deletion keep all module counts and file locks synchronized', function () {
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('A1', 'No.');
    $sheet->setCellValue('B1', 'First Name');
    $sheet->setCellValue('C1', 'Middle Name');
    $sheet->setCellValue('D1', 'Last Name');
    $sheet->setCellValue('E1', 'Extension Name');
    $sheet->setCellValue('F1', 'Birthdate');
    $sheet->setCellValue('G1', 'Barangay');
    $sheet->setCellValue('H1', 'City/Municipality');
    $sheet->setCellValue('I1', 'Sex');
    $sheet->setCellValue('J1', 'Contact No.');

    $sheet->setCellValue('A2', '1');
    $sheet->setCellValue('B2', 'DANIEL');
    $sheet->setCellValue('C2', 'CRUZ');
    $sheet->setCellValue('D2', 'NAVARRO');
    $sheet->setCellValue('E2', '');
    $sheet->setCellValue('F2', '12/06/1989');
    $sheet->setCellValue('G2', 'CASISANG');
    $sheet->setCellValue('H2', 'Malaybalay City');
    $sheet->setCellValue('I2', 'Male');
    $sheet->setCellValue('J2', '09171110001');

    $sheet->setCellValue('A3', '2');
    $sheet->setCellValue('B3', 'TERESA');
    $sheet->setCellValue('C3', 'SANTOS');
    $sheet->setCellValue('D3', 'VILLANUEVA');
    $sheet->setCellValue('E3', '');
    $sheet->setCellValue('F3', '22/09/1991');
    $sheet->setCellValue('G3', 'SUMPONG');
    $sheet->setCellValue('H3', 'Malaybalay City');
    $sheet->setCellValue('I3', 'Female');
    $sheet->setCellValue('J3', '09171110002');

    $tmpPath = storage_path('app/test_e2e_workflow.xlsx');
    (new Xlsx($spreadsheet))->save($tmpPath);

    try {
        // 1. Create Project + Import Excel in one step
        $this->post(route('projects.store'), [
            'program_id' => $this->tupad->id,
            'name' => 'TUPAD E2E Malaybalay Batch',
            'implementation_type' => 'ACP / Co-Partner (LGU)',
            'acp_partner_name' => 'LGU Malaybalay City',
            'municipality' => 'Malaybalay City',
            'target_beneficiaries' => 2,
            'year' => 2026,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
            'implementation_days' => 10,
            'file' => new UploadedFile($tmpPath, 'e2e_batch.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertRedirect();

        $project = Project::where('name', 'TUPAD E2E Malaybalay Batch')->firstOrFail();

        // 2. Projects search works by year, partner name, and project name
        $this->get(route('projects.index', ['search' => '2026']))
            ->assertOk()
            ->assertSee('TUPAD E2E Malaybalay Batch')
            ->assertSee('10 Days of Implementation')
            ->assertSee('ACP Partner: LGU Malaybalay City');

        // 3. Project show page filters cleanly by barangay (case-insensitive) and contact search
        $this->get(route('projects.show', ['project' => $project->id, 'barangay' => 'casisang']))
            ->assertOk()
            ->assertSee('NAVARRO')
            ->assertDontSee('VILLANUEVA');

        $this->get(route('projects.show', ['project' => $project->id, 'search' => '09171110002']))
            ->assertOk()
            ->assertSee('VILLANUEVA')
            ->assertDontSee('NAVARRO');

        // 4. Archiving 1 beneficiary immediately updates project card count from 2 to 1
        $navarro = Beneficiary::where('last_name', 'NAVARRO')->firstOrFail();
        $this->delete(route('beneficiaries.destroy', $navarro))
            ->assertRedirect(route('beneficiaries.index'));

        $projectsRes = $this->get(route('projects.index'));
        expect($projectsRes->viewData('projects')->first()->beneficiary_programs_count)->toBe(1);

        // 5. Restoring from Archives immediately brings count back to 2
        $this->post(route('beneficiaries.restore', $navarro->id))
            ->assertRedirect(route('beneficiaries.archived'));

        $projectsAfterRestore = $this->get(route('projects.index'));
        expect($projectsAfterRestore->viewData('projects')->first()->beneficiary_programs_count)->toBe(2);

        // 6. Deleting the project unlocks re-importing the exact same Excel file
        $this->delete(route('projects.destroy', $project))
            ->assertRedirect(route('projects.index'));

        $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($tmpPath, 'e2e_batch.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ])->assertOk()->assertJsonPath('duplicate_file', null);
    } finally {
        @unlink($tmpPath);
    }
});
