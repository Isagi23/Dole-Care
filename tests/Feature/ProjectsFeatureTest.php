<?php

use App\Imports\BeneficiariesImport;
use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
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
    $this->admin = User::where('email', 'admin@dole-bukidnon.gov.ph')->first();
    $this->actingAs($this->admin);
    $this->tupad = Program::where('code', 'TUPAD')->first();
});

test('projects page lists programs and project beneficiaries', function () {
    $project = Project::factory()->create(['program_id' => $this->tupad->id, 'name' => 'TUPAD Mendis 2026']);
    $beneficiary = Beneficiary::create([
        'first_name' => 'Juan', 'last_name' => 'Cruz', 'full_name' => 'Cruz, Juan',
        'date_of_birth' => '1990-01-01', 'sex' => 'Male', 'barangay' => 'Mendis', 'municipality' => 'Pangantucan',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $beneficiary->id, 'program_id' => $this->tupad->id,
        'project_id' => $project->id, 'availment_year' => 2026, 'status' => 'approved',
    ]);

    $this->get(route('projects.index', ['program' => 'TUPAD']))
        ->assertOk()->assertSee('TUPAD Mendis 2026');

    $this->get(route('projects.show', $project))
        ->assertOk()->assertSee('Cruz, Juan');
});

test('project beneficiaries roster filters by barangay and status', function () {
    $project = Project::factory()->create(['program_id' => $this->tupad->id, 'name' => 'TUPAD Valencia 2026']);

    $ben1 = Beneficiary::create([
        'first_name' => 'Maria', 'last_name' => 'Santos', 'full_name' => 'Santos, Maria',
        'date_of_birth' => '1995-05-10', 'sex' => 'Female', 'barangay' => 'Bagontaas', 'municipality' => 'Valencia City',
    ]);
    $ben2 = Beneficiary::create([
        'first_name' => 'Pedro', 'last_name' => 'Penduko', 'full_name' => 'Penduko, Pedro',
        'date_of_birth' => '1992-02-14', 'sex' => 'Male', 'barangay' => 'Lumbo', 'municipality' => 'Valencia City',
    ]);

    BeneficiaryProgram::create([
        'beneficiary_id' => $ben1->id, 'program_id' => $this->tupad->id,
        'project_id' => $project->id, 'availment_year' => 2026, 'status' => 'approved',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $ben2->id, 'program_id' => $this->tupad->id,
        'project_id' => $project->id, 'availment_year' => 2026, 'status' => 'pending',
    ]);

    // Check with barangay filter
    $this->get(route('projects.show', ['project' => $project->id, 'barangay' => 'Bagontaas']))
        ->assertOk()
        ->assertSee('Santos, Maria')
        ->assertDontSee('Penduko, Pedro');

    // Check with status filter
    $this->get(route('projects.show', ['project' => $project->id, 'status' => 'pending']))
        ->assertOk()
        ->assertSee('Penduko, Pedro')
        ->assertDontSee('Santos, Maria');
});

test('project details and implementation dates can be updated', function () {
    $project = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'Original Project Title',
        'municipality' => 'Pangantucan',
        'year' => 2026,
    ]);

    $response = $this->put(route('projects.update', $project), [
        'program_id' => $this->tupad->id,
        'name' => 'Updated Project Title',
        'implementation_type' => 'ACP / Co-Partner (LGU)',
        'municipality' => 'Valencia City',
        'target_beneficiaries' => 500,
        'year' => 2026,
        'start_date' => '2026-05-01',
        'end_date' => '2026-05-15',
        'description' => 'Updated implementation details',
    ]);

    $response->assertRedirect(route('projects.show', $project));
    $this->assertDatabaseHas('projects', [
        'id' => $project->id,
        'name' => 'Updated Project Title',
        'implementation_type' => 'ACP / Co-Partner (LGU)',
        'municipality' => 'Valencia City',
        'target_beneficiaries' => 500,
    ]);
});

test('import links every beneficiary to the chosen project', function () {
    $project = Project::factory()->create(['program_id' => $this->tupad->id]);

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('A1', 'No.');
    $sheet->setCellValue('B1', 'Last Name');
    $sheet->setCellValue('C1', 'First Name');
    $sheet->setCellValue('D1', 'Middle Name');
    $sheet->setCellValue('E1', 'Extension Name');
    $sheet->setCellValue('F1', 'Birthdate (YYYY/MM/DD)');
    $sheet->setCellValue('G1', 'Barangay');
    $sheet->setCellValue('H1', 'City/ Municipality');
    $sheet->setCellValue('Q1', 'Sex');
    $sheet->setCellValue('A2', '1');
    $sheet->setCellValue('B2', 'ABANES');
    $sheet->setCellValue('C2', 'GRACE');
    $sheet->setCellValue('F2', '2000/05/20');
    $sheet->setCellValue('G2', 'MENDIS');
    $sheet->setCellValue('H2', 'PANGANTUCAN');
    $sheet->setCellValue('Q2', 'FEMALE');

    $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    $log = (new BeneficiariesImport('TUPAD', null, null, $project->id))->import($path);

    expect($log->imported_rows)->toBe(1)
        ->and(BeneficiaryProgram::where('project_id', $project->id)->count())->toBe(1);
});

test('projects masterlist enrolled, unassigned, and project card counts update when beneficiaries are deleted or cleared', function () {
    $project = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Valencia Batch',
        'target_beneficiaries' => 5,
    ]);

    $assigned = Beneficiary::create([
        'full_name' => 'ASSIGNED ONE',
        'first_name' => 'ASSIGNED',
        'last_name' => 'ONE',
        'sex' => 'Male',
        'date_of_birth' => '1990-01-01',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $unassigned = Beneficiary::create([
        'full_name' => 'UNASSIGNED ONE',
        'first_name' => 'UNASSIGNED',
        'last_name' => 'ONE',
        'sex' => 'Female',
        'date_of_birth' => '1992-02-02',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    BeneficiaryProgram::create([
        'beneficiary_id' => $assigned->id,
        'program_id' => $this->tupad->id,
        'project_id' => $project->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    BeneficiaryProgram::create([
        'beneficiary_id' => $unassigned->id,
        'program_id' => $this->tupad->id,
        'project_id' => null,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    // Before delete: 2 enrolled, 1 unassigned, 1 assigned on project card
    $before = $this->actingAs($this->admin)->get(route('projects.index'));
    $before->assertOk();
    $tupadBefore = $before->viewData('programs')->firstWhere('code', 'TUPAD');
    expect($tupadBefore->beneficiaries_count)->toBe(2)
        ->and($tupadBefore->unassigned_count)->toBe(1)
        ->and($before->viewData('projects')->first()->beneficiary_programs_count)->toBe(1);

    // Delete single unassigned beneficiary
    $this->actingAs($this->admin)
        ->delete(route('beneficiaries.destroy', $unassigned))
        ->assertRedirect(route('beneficiaries.index'));

    $afterSingle = $this->actingAs($this->admin)->get(route('projects.index'));
    $tupadAfterSingle = $afterSingle->viewData('programs')->firstWhere('code', 'TUPAD');
    expect($tupadAfterSingle->beneficiaries_count)->toBe(1)
        ->and($tupadAfterSingle->unassigned_count)->toBe(0)
        ->and($afterSingle->viewData('projects')->first()->beneficiary_programs_count)->toBe(1);

    // Clear all remaining beneficiaries
    $this->actingAs($this->admin)
        ->post(route('beneficiaries.bulk-delete'), ['delete_all_matching' => 1])
        ->assertRedirect(route('beneficiaries.index'));

    $afterClear = $this->actingAs($this->admin)->get(route('projects.index'));
    $tupadAfterClear = $afterClear->viewData('programs')->firstWhere('code', 'TUPAD');
    expect($tupadAfterClear->beneficiaries_count)->toBe(0)
        ->and($tupadAfterClear->unassigned_count)->toBe(0)
        ->and($afterClear->viewData('projects')->first()->beneficiary_programs_count)->toBe(0);

    // Project show page status counts also reflect 0 active members
    $this->actingAs($this->admin)
        ->get(route('projects.show', $project))
        ->assertOk()
        ->assertViewHas('statusCounts', [
            'all' => 0,
            'approved' => 0,
            'pending' => 0,
        ]);

    // Restoring the assigned beneficiary updates counts back to 1
    $this->actingAs($this->admin)
        ->post(route('beneficiaries.restore', $assigned->id))
        ->assertRedirect(route('beneficiaries.archived'));

    $afterRestore = $this->actingAs($this->admin)->get(route('projects.index'));
    $tupadAfterRestore = $afterRestore->viewData('programs')->firstWhere('code', 'TUPAD');
    expect($tupadAfterRestore->beneficiaries_count)->toBe(1)
        ->and($tupadAfterRestore->unassigned_count)->toBe(0)
        ->and($afterRestore->viewData('projects')->first()->beneficiary_programs_count)->toBe(1);
});

test('projects masterlist displays delete button on each project card and allows deleting a project', function () {
    $project = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Removable Batch',
    ]);

    $this->actingAs($this->admin)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertSee('TUPAD Removable Batch')
        ->assertSee(route('projects.destroy', $project), false)
        ->assertSee('Delete');

    $this->actingAs($this->admin)
        ->delete(route('projects.destroy', $project))
        ->assertRedirect(route('projects.index'));

    $this->assertSoftDeleted('projects', ['id' => $project->id]);

    $this->actingAs($this->admin)
        ->get(route('beneficiaries.archived', ['tab' => 'projects']))
        ->assertOk()
        ->assertSee('TUPAD Removable Batch');
});

test('type of implementation uses a two-option select dropdown restricted to Direct Implementation and ACP / Co-Partner (LGU)', function () {
    $createResponse = $this->actingAs($this->admin)->get(route('projects.create'));
    $createResponse->assertOk()
        ->assertSee('<select name="implementation_type"', false)
        ->assertDontSee('<datalist id="implementation-types-list">', false)
        ->assertSee('Direct Implementation')
        ->assertSee('ACP / Co-Partner (LGU)')
        ->assertDontSee('Emergency / Calamity Response');

    $importResponse = $this->actingAs($this->admin)->get(route('import.index'));
    $importResponse->assertOk()
        ->assertSee('<select name="implementation_type"', false)
        ->assertDontSee('<datalist id="import-implementation-types">', false)
        ->assertSee('Direct Implementation')
        ->assertSee('ACP / Co-Partner (LGU)');

    $this->actingAs($this->admin)
        ->post(route('projects.store'), [
            'program_id' => $this->tupad->id,
            'name' => 'Invalid Type Batch',
            'implementation_type' => 'Special Implementation',
        ])
        ->assertSessionHasErrors('implementation_type');
});

test('projects store, update, and display days of implementation', function () {
    $createResponse = $this->actingAs($this->admin)->post(route('projects.store'), [
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Malaybalay 10-Day Batch',
        'implementation_type' => 'Direct Implementation',
        'municipality' => 'Malaybalay City',
        'target_beneficiaries' => 750,
        'year' => 2026,
        'start_date' => '2026-12-08',
        'end_date' => '2026-12-31',
        'implementation_days' => 10,
    ]);

    $project = Project::where('name', 'TUPAD Malaybalay 10-Day Batch')->firstOrFail();
    $createResponse->assertRedirect(route('projects.show', $project));
    expect($project->implementation_days)->toBe(10);

    // Displays explicit days on both Masterlist card and Project Detail page
    $this->actingAs($this->admin)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertSee('10 Days of Implementation');

    $this->actingAs($this->admin)
        ->get(route('projects.show', $project))
        ->assertOk()
        ->assertSee('10 Days of Implementation');

    // Updating to 15 days persists and renders updated label
    $this->actingAs($this->admin)
        ->put(route('projects.update', $project), [
            'program_id' => $this->tupad->id,
            'name' => 'TUPAD Malaybalay 10-Day Batch',
            'implementation_type' => 'Direct Implementation',
            'municipality' => 'Malaybalay City',
            'target_beneficiaries' => 750,
            'year' => 2026,
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-31',
            'implementation_days' => 15,
        ])
        ->assertRedirect(route('projects.show', $project));

    $this->actingAs($this->admin)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertSee('15 Days of Implementation');

    // Existing projects with start & end dates but no explicit days automatically show inclusive calendar days
    $dateOnlyProject = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Date Window Batch',
        'start_date' => '2026-12-08',
        'end_date' => '2026-12-31',
        'implementation_days' => null,
    ]);

    expect($dateOnlyProject->effectiveImplementationDays())->toBe(24)
        ->and($dateOnlyProject->implementationDaysLabel())->toBe('24 Days of Implementation');

    $this->actingAs($this->admin)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertSee('24 Days of Implementation');
});

test('acp implementation allows specifying, searching, displaying, and clearing a co-partner name', function () {
    $this->actingAs($this->admin)
        ->get(route('projects.create'))
        ->assertOk()
        ->assertSee('name="acp_partner_name"', false);

    $this->actingAs($this->admin)
        ->get(route('import.index'))
        ->assertOk()
        ->assertSee('name="acp_partner_name"', false);

    $this->actingAs($this->admin)
        ->post(route('projects.store'), [
            'program_id' => $this->tupad->id,
            'name' => 'TUPAD ACP Co-Partner Batch',
            'implementation_type' => 'ACP / Co-Partner (LGU)',
            'acp_partner_name' => 'LGU Malaybalay City',
            'municipality' => 'Malaybalay City',
            'target_beneficiaries' => 200,
            'year' => 2026,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-10',
            'implementation_days' => 10,
        ])
        ->assertRedirect();

    $project = Project::where('name', 'TUPAD ACP Co-Partner Batch')->firstOrFail();
    expect($project->acp_partner_name)->toBe('LGU Malaybalay City');

    // Displayed on Masterlist card and searchable by ACP partner name
    $this->actingAs($this->admin)
        ->get(route('projects.index', ['search' => 'LGU Malaybalay']))
        ->assertOk()
        ->assertSee('TUPAD ACP Co-Partner Batch')
        ->assertSee('ACP Partner: LGU Malaybalay City');

    // Displayed on Project Detail page
    $this->actingAs($this->admin)
        ->get(route('projects.show', $project))
        ->assertOk()
        ->assertSee('ACP / Co-Partner (LGU) — LGU Malaybalay City');

    // Switching back to Direct Implementation clears acp_partner_name
    $this->actingAs($this->admin)
        ->put(route('projects.update', $project), [
            'program_id' => $this->tupad->id,
            'name' => 'TUPAD ACP Co-Partner Batch',
            'implementation_type' => 'Direct Implementation',
            'acp_partner_name' => 'Should Be Cleared',
            'municipality' => 'Malaybalay City',
            'year' => 2026,
        ])
        ->assertRedirect(route('projects.show', $project));

    expect($project->fresh()->acp_partner_name)->toBeNull();
});

test('creating a project with a valid TUPAD Excel file populates beneficiaries inside the new project', function () {
    $this->actingAs($this->admin)
        ->get(route('projects.create'))
        ->assertOk()
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="file"', false)
        ->assertSee('Import Beneficiary Masterlist (Excel / CSV)');

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('A1', 'No.');
    $sheet->setCellValue('B1', 'First Name');
    $sheet->setCellValue('C1', 'Middle Name');
    $sheet->setCellValue('D1', 'Last Name');
    $sheet->setCellValue('E1', 'Extension Name');
    $sheet->setCellValue('F1', 'Birthdate (DD/MM/YYYY)');
    $sheet->setCellValue('G1', 'Barangay');
    $sheet->setCellValue('H1', 'City/Municipality');
    $sheet->setCellValue('I1', 'Sex');

    $sheet->setCellValue('A2', '1');
    $sheet->setCellValue('B2', 'ELENA');
    $sheet->setCellValue('C2', 'RAMOS');
    $sheet->setCellValue('D2', 'MENDOZA');
    $sheet->setCellValue('E2', '');
    $sheet->setCellValue('F2', '14/05/1991');
    $sheet->setCellValue('G2', 'CASISANG');
    $sheet->setCellValue('H2', 'Malaybalay City');
    $sheet->setCellValue('I2', 'Female');

    $sheet->setCellValue('A3', '2');
    $sheet->setCellValue('B3', 'CARLO');
    $sheet->setCellValue('C3', 'DIZON');
    $sheet->setCellValue('D3', 'BAUTISTA');
    $sheet->setCellValue('E2', '');
    $sheet->setCellValue('F3', '20/08/1987');
    $sheet->setCellValue('G3', 'SUMPONG');
    $sheet->setCellValue('H3', 'Malaybalay City');
    $sheet->setCellValue('I3', 'Male');

    $tmpPath = storage_path('app/test_project_create_valid.xlsx');
    (new Xlsx($spreadsheet))->save($tmpPath);

    try {
        $upload = new UploadedFile(
            $tmpPath,
            'TUPAD_MALAYBALAY_NEW_PROJECT.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->admin)->post(route('projects.store'), [
            'program_id' => $this->tupad->id,
            'name' => 'TUPAD Malaybalay Direct Upload Batch',
            'implementation_type' => 'ACP / Co-Partner (LGU)',
            'acp_partner_name' => 'LGU Malaybalay City',
            'municipality' => 'Malaybalay City',
            'target_beneficiaries' => 2,
            'year' => 2026,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-10',
            'implementation_days' => 10,
            'file' => $upload,
        ]);

        $project = Project::where('name', 'TUPAD Malaybalay Direct Upload Batch')->firstOrFail();
        $response->assertRedirect(route('projects.show', $project));
        $response->assertSessionHas('success');

        expect($project->beneficiaryPrograms()->count())->toBe(2)
            ->and($project->target_beneficiaries)->toBe(2)
            ->and($project->acp_partner_name)->toBe('LGU Malaybalay City')
            ->and($project->implementation_days)->toBe(10);

        $this->actingAs($this->admin)
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('MENDOZA')
            ->assertSee('BAUTISTA');
    } finally {
        @unlink($tmpPath);
    }
});

test('creating a project with an invalid Excel file blocks upload without creating an orphan project', function () {
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('A1', 'Full Name');
    $sheet->setCellValue('B1', 'Age');
    $sheet->setCellValue('A2', 'Juan Dela Cruz');
    $sheet->setCellValue('B2', '30');

    $tmpPath = storage_path('app/test_project_create_invalid.xlsx');
    (new Xlsx($spreadsheet))->save($tmpPath);

    try {
        $upload = new UploadedFile(
            $tmpPath,
            'INVALID_FORMAT.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->admin)
            ->from(route('projects.create'))
            ->post(route('projects.store'), [
                'program_id' => $this->tupad->id,
                'name' => 'Should Not Be Created',
                'implementation_type' => 'Direct Implementation',
                'municipality' => 'Malaybalay City',
                'target_beneficiaries' => 50,
                'year' => 2026,
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-10',
                'implementation_days' => 10,
                'file' => $upload,
            ]);

        $response->assertRedirect(route('projects.create'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('projects', [
            'name' => 'Should Not Be Created',
        ]);
    } finally {
        @unlink($tmpPath);
    }
});

test('projects page and detail page support viewing and downloading the project masterlist file', function () {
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
    $sheet->setCellValue('A2', '1');
    $sheet->setCellValue('B2', 'ROSA');
    $sheet->setCellValue('C2', 'CRUZ');
    $sheet->setCellValue('D2', 'GARCIA');
    $sheet->setCellValue('E2', '');
    $sheet->setCellValue('F2', '12/03/1988');
    $sheet->setCellValue('G2', 'CASISANG');
    $sheet->setCellValue('H2', 'Malaybalay City');
    $sheet->setCellValue('I2', 'Female');

    $tmpPath = storage_path('app/test_project_view_file.xlsx');
    (new Xlsx($spreadsheet))->save($tmpPath);

    try {
        $upload = new UploadedFile(
            $tmpPath,
            'TUPAD_VIEW_FILE_BATCH.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->actingAs($this->admin)->post(route('projects.store'), [
            'program_id' => $this->tupad->id,
            'name' => 'TUPAD View File Batch',
            'implementation_type' => 'Direct Implementation',
            'municipality' => 'Malaybalay City',
            'target_beneficiaries' => 50,
            'year' => 2026,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-10',
            'implementation_days' => 10,
            'file' => $upload,
        ])->assertRedirect();

        $project = Project::where('name', 'TUPAD View File Batch')->firstOrFail();

        // View File button is rendered on both Projects Masterlist card and Project Detail page
        $this->actingAs($this->admin)
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee('View File')
            ->assertSee(route('projects.file-preview', $project), false);

        $this->actingAs($this->admin)
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('View File')
            ->assertSee(route('projects.file-preview', $project), false);

        // File preview JSON returns parsed rows from the stored uploaded file + download URL
        $this->actingAs($this->admin)
            ->getJson(route('projects.file-preview', $project))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('source', 'uploaded_file')
            ->assertJsonPath('filename', 'TUPAD_VIEW_FILE_BATCH.xlsx')
            ->assertJsonPath('download_url', route('projects.file-download', $project))
            ->assertJsonCount(1, 'preview_rows')
            ->assertJsonPath('preview_rows.0.last_name', 'GARCIA')
            ->assertJsonPath('preview_rows.0.first_name', 'ROSA');

        // Downloading the original file returns the xlsx attachment
        $download = $this->actingAs($this->admin)
            ->get(route('projects.file-download', $project));
        $download->assertOk();
        expect($download->headers->get('content-disposition'))->toContain('TUPAD_VIEW_FILE_BATCH.xlsx');

        // Manual project without an uploaded file still falls back cleanly to enrolled beneficiaries preview
        $manualProject = Project::factory()->create([
            'program_id' => $this->tupad->id,
            'name' => 'Manual Roster Only Batch',
        ]);
        $ben = Beneficiary::create([
            'first_name' => 'MARIO',
            'last_name' => 'LOPEZ',
            'full_name' => 'LOPEZ, MARIO',
            'date_of_birth' => '1990-02-02',
            'sex' => 'Male',
            'barangay' => 'Sumpong',
            'municipality' => 'Malaybalay City',
        ]);
        BeneficiaryProgram::create([
            'beneficiary_id' => $ben->id,
            'program_id' => $this->tupad->id,
            'project_id' => $manualProject->id,
            'availment_year' => 2026,
            'status' => 'approved',
        ]);

        $this->actingAs($this->admin)
            ->getJson(route('projects.file-preview', $manualProject))
            ->assertOk()
            ->assertJsonPath('source', 'enrolled_roster')
            ->assertJsonCount(1, 'preview_rows')
            ->assertJsonPath('preview_rows.0.last_name', 'LOPEZ');
    } finally {
        @unlink($tmpPath);
    }
});

test('deleting a project archives the project and exclusive beneficiaries while keeping returning beneficiaries in other active projects active, and supports 1-click restore', function () {
    $projectA = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Accidental Batch 2026',
        'municipality' => 'Malaybalay City',
        'year' => 2026,
    ]);

    $projectB = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Valid History Batch 2025',
        'municipality' => 'Valencia City',
        'year' => 2025,
    ]);

    // Exclusive beneficiary: only in Project A
    $exclusiveBen = Beneficiary::create([
        'first_name' => 'LORENA',
        'last_name' => 'EXCLUSIVE',
        'full_name' => 'EXCLUSIVE, LORENA',
        'date_of_birth' => '1991-04-12',
        'sex' => 'Female',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
    ]);

    // Returning beneficiary: enrolled in BOTH Project A (2026) and Project B (2025)
    $returningBen = Beneficiary::create([
        'first_name' => 'ROBERTO',
        'last_name' => 'RETURNING',
        'full_name' => 'RETURNING, ROBERTO',
        'date_of_birth' => '1988-09-20',
        'sex' => 'Male',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
    ]);

    $exclusiveEnrollment = BeneficiaryProgram::create([
        'beneficiary_id' => $exclusiveBen->id,
        'program_id' => $this->tupad->id,
        'project_id' => $projectA->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    $returningEnrollmentA = BeneficiaryProgram::create([
        'beneficiary_id' => $returningBen->id,
        'program_id' => $this->tupad->id,
        'project_id' => $projectA->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    $returningEnrollmentB = BeneficiaryProgram::create([
        'beneficiary_id' => $returningBen->id,
        'program_id' => $this->tupad->id,
        'project_id' => $projectB->id,
        'availment_year' => 2025,
        'status' => 'approved',
    ]);

    // 1. Delete (archive) Project A
    $this->delete(route('projects.destroy', $projectA))
        ->assertRedirect(route('projects.index'))
        ->assertSessionHas('success');

    // Project A & its enrollments are soft-deleted; exclusive beneficiary is archived
    $this->assertSoftDeleted('projects', ['id' => $projectA->id]);
    $this->assertSoftDeleted('beneficiary_programs', ['id' => $exclusiveEnrollment->id]);
    $this->assertSoftDeleted('beneficiary_programs', ['id' => $returningEnrollmentA->id]);
    $this->assertSoftDeleted('beneficiaries', ['id' => $exclusiveBen->id]);

    // Safeguard: returning beneficiary and their Project B history stay ACTIVE!
    expect(Beneficiary::whereKey($returningBen->id)->exists())->toBeTrue()
        ->and(BeneficiaryProgram::whereKey($returningEnrollmentB->id)->exists())->toBeTrue();

    // Active Masterlist has returning beneficiary, NOT exclusive beneficiary, and 0 unassigned records
    $this->get(route('beneficiaries.index'))
        ->assertOk()
        ->assertSee('RETURNING, ROBERTO')
        ->assertDontSee('EXCLUSIVE, LORENA');

    $this->get(route('beneficiaries.index', ['project_id' => 'unassigned']))
        ->assertOk()
        ->assertDontSee('EXCLUSIVE, LORENA')
        ->assertDontSee('RETURNING, ROBERTO');

    // Archives -> Deleted Projects tab lists Project A with both archived & returning-kept-active counts
    $this->get(route('beneficiaries.archived', ['tab' => 'projects']))
        ->assertOk()
        ->assertSee('TUPAD Accidental Batch 2026')
        ->assertSee('1 archived beneficiary')
        ->assertSee('1 returning kept active')
        ->assertSee(route('projects.restore', $projectA->id), false)
        ->assertSee(route('projects.force-delete', $projectA->id), false);

    // Archives -> Archived Beneficiaries tab filtered by the deleted project shows exclusiveBen
    $this->get(route('beneficiaries.archived', ['tab' => 'beneficiaries', 'project_id' => $projectA->id]))
        ->assertOk()
        ->assertSee('EXCLUSIVE, LORENA')
        ->assertSee('TUPAD Accidental Batch 2026');

    // 2. 1-Click Restore Project A from Archives
    $this->post(route('projects.restore', $projectA->id))
        ->assertRedirect(route('beneficiaries.archived', ['tab' => 'projects']))
        ->assertSessionHas('success');

    expect(Project::whereKey($projectA->id)->exists())->toBeTrue()
        ->and(Beneficiary::whereKey($exclusiveBen->id)->exists())->toBeTrue()
        ->and(BeneficiaryProgram::whereKey($exclusiveEnrollment->id)->exists())->toBeTrue()
        ->and(BeneficiaryProgram::whereKey($returningEnrollmentA->id)->exists())->toBeTrue()
        ->and(BeneficiaryProgram::whereKey($returningEnrollmentB->id)->exists())->toBeTrue();

    $this->get(route('projects.show', $projectA))
        ->assertOk()
        ->assertSee('EXCLUSIVE, LORENA')
        ->assertSee('RETURNING, ROBERTO');
});

test('permanently deleting an archived project purges exclusive archived records while preserving returning beneficiaries and restricting force-delete to admins', function () {
    $projectA = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Purgeable Batch 2026',
        'municipality' => 'Maramag',
        'year' => 2026,
    ]);

    $projectB = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Active Partner Batch 2025',
        'municipality' => 'Maramag',
        'year' => 2025,
    ]);

    $exclusiveBen = Beneficiary::create([
        'first_name' => 'NANCY',
        'last_name' => 'PURGEABLE',
        'full_name' => 'PURGEABLE, NANCY',
        'date_of_birth' => '1993-01-15',
        'sex' => 'Female',
        'barangay' => 'North Poblacion',
        'municipality' => 'Maramag',
    ]);

    $returningBen = Beneficiary::create([
        'first_name' => 'CARLO',
        'last_name' => 'PRESERVED',
        'full_name' => 'PRESERVED, CARLO',
        'date_of_birth' => '1987-07-07',
        'sex' => 'Male',
        'barangay' => 'North Poblacion',
        'municipality' => 'Maramag',
    ]);

    $exclusiveEnrollment = BeneficiaryProgram::create([
        'beneficiary_id' => $exclusiveBen->id,
        'program_id' => $this->tupad->id,
        'project_id' => $projectA->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    $returningEnrollmentA = BeneficiaryProgram::create([
        'beneficiary_id' => $returningBen->id,
        'program_id' => $this->tupad->id,
        'project_id' => $projectA->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    $returningEnrollmentB = BeneficiaryProgram::create([
        'beneficiary_id' => $returningBen->id,
        'program_id' => $this->tupad->id,
        'project_id' => $projectB->id,
        'availment_year' => 2025,
        'status' => 'approved',
    ]);

    // Move Project A to Archives first
    $this->delete(route('projects.destroy', $projectA))
        ->assertRedirect(route('projects.index'));

    // Encoder cannot permanently delete archived projects
    $encoder = User::factory()->create(['is_active' => true, 'must_reset_password' => false]);
    $encoder->assignRole('Encoder');

    $this->actingAs($encoder)
        ->delete(route('projects.force-delete', $projectA->id))
        ->assertForbidden();

    // Admin permanently deletes Project A from Archives
    $this->actingAs($this->admin)
        ->delete(route('projects.force-delete', $projectA->id))
        ->assertRedirect(route('beneficiaries.archived', ['tab' => 'projects']))
        ->assertSessionHas('success');

    // Project A, its enrollments, and exclusiveBen are permanently purged
    $this->assertDatabaseMissing('projects', ['id' => $projectA->id]);
    $this->assertDatabaseMissing('beneficiary_programs', ['id' => $exclusiveEnrollment->id]);
    $this->assertDatabaseMissing('beneficiary_programs', ['id' => $returningEnrollmentA->id]);
    $this->assertDatabaseMissing('beneficiaries', ['id' => $exclusiveBen->id]);

    // Safeguard: returningBen and their Project B enrollment are completely untouched!
    expect(Beneficiary::whereKey($returningBen->id)->exists())->toBeTrue()
        ->and(BeneficiaryProgram::whereKey($returningEnrollmentB->id)->exists())->toBeTrue();
});

test('deleted projects tab filters by search, year, and municipality', function () {
    $project2025 = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Lantapan Cleanup',
        'municipality' => 'Lantapan',
        'year' => 2025,
    ]);

    $project2026 = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Quezon Roads',
        'municipality' => 'Quezon',
        'year' => 2026,
    ]);

    $this->delete(route('projects.destroy', $project2025))->assertRedirect();
    $this->delete(route('projects.destroy', $project2026))->assertRedirect();
    $this->flushSession();
    $this->actingAs($this->admin);

    $this->get(route('beneficiaries.archived', ['tab' => 'projects', 'year' => 2025]))
        ->assertOk()
        ->assertSee('TUPAD Lantapan Cleanup')
        ->assertDontSee('TUPAD Quezon Roads');

    $this->get(route('beneficiaries.archived', ['tab' => 'projects', 'municipality' => 'Quezon']))
        ->assertOk()
        ->assertSee('TUPAD Quezon Roads')
        ->assertDontSee('TUPAD Lantapan Cleanup');

    $this->get(route('beneficiaries.archived', ['tab' => 'projects', 'search' => 'Lantapan']))
        ->assertOk()
        ->assertSee('TUPAD Lantapan Cleanup')
        ->assertDontSee('TUPAD Quezon Roads');
});
