<?php

use App\Models\Beneficiary;
use App\Models\ImportLog;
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
});

function createTempSpreadsheet(array $rows, string $prefix = 'tupad_val_'): string
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    foreach ($rows as $rowIndex => $cells) {
        foreach ($cells as $col => $val) {
            $sheet->setCellValue($col.$rowIndex, $val);
        }
    }

    $path = tempnam(sys_get_temp_dir(), $prefix).'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

test('preview and store strictly reject TUPAD files that use a combined Full Name column instead of separated name fields', function () {
    $path = createTempSpreadsheet([
        1 => ['A' => 'No.', 'B' => 'Full Name', 'C' => 'Birthdate', 'D' => 'Barangay', 'E' => 'Municipality'],
        2 => ['A' => '1', 'B' => 'DELA CRUZ, JUAN SANTOS', 'C' => '1990/05/15', 'D' => 'Poblacion', 'E' => 'Valencia City'],
    ], 'combined_name_');

    try {
        $previewUpload = new UploadedFile($path, 'combined_names.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $preview = $this->postJson(route('import.preview-rows'), [
            'file' => $previewUpload,
            'program_code' => 'TUPAD',
        ]);

        $preview->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('format_valid', false)
            ->assertJsonPath('has_combined_full_name', true);

        expect($preview->json('missing_fields'))
            ->toContain('Last Name', 'First Name', 'Middle Name', 'Extension', 'Sex')
            ->and($preview->json('message'))
            ->toContain('Upload Failed: The uploaded file does not follow the required DOLE TUPAD Annex D format');

        $storeUpload = new UploadedFile($path, 'combined_names.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $store = $this->post(route('import.store'), [
            'file' => $storeUpload,
            'program_code' => 'TUPAD',
            'new_project_name' => 'Should Not Be Created',
        ]);

        $store->assertRedirect()
            ->assertSessionHas('error');

        expect(Beneficiary::count())->toBe(0)
            ->and(Project::where('name', 'Should Not Be Created')->exists())->toBeFalse()
            ->and(ImportLog::count())->toBe(0);
    } finally {
        @unlink($path);
    }
});

test('preview and store strictly reject TUPAD files missing Middle Name and Extension columns and name the missing fields', function () {
    $path = createTempSpreadsheet([
        1 => ['A' => 'No.', 'B' => 'Last Name', 'C' => 'First Name', 'D' => 'Birthdate', 'E' => 'Barangay', 'F' => 'Municipality', 'G' => 'Sex'],
        2 => ['A' => '1', 'B' => 'SANTOS', 'C' => 'MARIA', 'D' => '1995/03/20', 'E' => 'Casisang', 'F' => 'Malaybalay City', 'G' => 'F'],
    ], 'missing_cols_');

    try {
        $previewUpload = new UploadedFile($path, 'missing_mid_ext.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $preview = $this->postJson(route('import.preview-rows'), [
            'file' => $previewUpload,
            'program_code' => 'TUPAD',
        ]);

        $preview->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('format_valid', false)
            ->assertJsonPath('missing_fields', ['Middle Name', 'Extension']);

        expect($preview->json('message'))
            ->toContain('Missing required field(s): Middle Name, Extension');

        $storeUpload = new UploadedFile($path, 'missing_mid_ext.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->post(route('import.store'), [
            'file' => $storeUpload,
            'program_code' => 'TUPAD',
        ])->assertRedirect()->assertSessionHas('error');

        expect(Beneficiary::count())->toBe(0);
    } finally {
        @unlink($path);
    }
});

test('strict TUPAD validator accepts reordered columns when all required fields are present and detects duplicate re-uploads', function () {
    $path = createTempSpreadsheet([
        1 => [
            'A' => 'First Name',
            'B' => 'Last Name',
            'C' => 'Extension',
            'D' => 'Middle Name',
            'E' => 'Birthdate',
            'F' => 'Barangay',
            'G' => 'Municipality',
            'H' => 'Sex',
        ],
        2 => [
            'A' => 'JUAN',
            'B' => 'DELA CRUZ',
            'C' => 'JR.',
            'D' => 'SANTOS',
            'E' => '1991/08/15',
            'F' => 'Poblacion',
            'G' => 'Valencia City',
            'H' => 'MALE',
        ],
    ], 'valid_reordered_');

    try {
        // 1. First scan succeeds and identifies exact column letters
        $scan1 = $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($path, 'valencia_batch1.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);

        $scan1->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('format_valid', true)
            ->assertJsonPath('duplicate_file', null)
            ->assertJsonPath('detected_required.First Name', 'A')
            ->assertJsonPath('detected_required.Last Name', 'B')
            ->assertJsonPath('detected_required.Extension', 'C')
            ->assertJsonPath('detected_required.Middle Name', 'D')
            ->assertJsonPath('detected_required.Birthdate', 'E');

        // 2. Import succeeds and stores file_hash + original_filename on ImportLog
        $store1 = $this->post(route('import.store'), [
            'file' => new UploadedFile($path, 'valencia_batch1.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);
        $store1->assertRedirect();

        expect(Beneficiary::count())->toBe(1);
        $log = ImportLog::first();
        expect($log)->not->toBeNull()
            ->and($log->original_filename)->toBe('valencia_batch1.xlsx')
            ->and($log->file_hash)->not->toBeNull()
            ->and($log->content_hash)->not->toBeNull();

        // 3. Scanning the exact same file with the same filename flags BOTH content and filename
        $scanSame = $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($path, 'valencia_batch1.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);

        $scanSame->assertOk()
            ->assertJsonPath('duplicate_file.is_duplicate', true)
            ->assertJsonPath('duplicate_file.match_reason', 'identical file content and same filename')
            ->assertJsonPath('duplicate_file.filename', 'valencia_batch1.xlsx');

        // 4. Scanning the exact same file renamed flags duplicate_file by content
        $scan2 = $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($path, 'valencia_batch1_copy.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);

        $scan2->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('format_valid', true)
            ->assertJsonPath('duplicate_file.is_duplicate', true)
            ->assertJsonPath('duplicate_file.match_reason', 'identical file content')
            ->assertJsonPath('duplicate_file.filename', 'valencia_batch1.xlsx');

        // 5. Re-uploading is strictly blocked (even if someone tries passing allow_duplicate_file)
        $blockedStore = $this->post(route('import.store'), [
            'file' => new UploadedFile($path, 'valencia_batch1_copy.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
            'allow_duplicate_file' => '1',
        ]);

        $blockedStore->assertRedirect()
            ->assertSessionHas('error');
        expect(ImportLog::count())->toBe(1);

        // 6. A freshly re-saved workbook with identical beneficiary rows under a new filename is ALSO strictly blocked by content_hash
        $resavedPath = createTempSpreadsheet([
            1 => [
                'A' => 'First Name',
                'B' => 'Middle Name',
                'C' => 'Last Name',
                'D' => 'Extension',
                'E' => 'Birthdate',
                'F' => 'Barangay',
                'G' => 'Municipality',
                'H' => 'Sex',
            ],
            2 => [
                'A' => 'JUAN',
                'B' => 'SANTOS',
                'C' => 'DELA CRUZ',
                'D' => 'JR.',
                'E' => '1991/08/15',
                'F' => 'Poblacion',
                'G' => 'Valencia City',
                'H' => 'MALE',
            ],
        ], 'resaved_same_content_');

        // 7. A file with DIFFERENT content but the SAME filename (case-insensitive) is ALSO strictly blocked
        $sameNameDiffContentPath = createTempSpreadsheet([
            1 => [
                'A' => 'First Name',
                'B' => 'Middle Name',
                'C' => 'Last Name',
                'D' => 'Extension',
                'E' => 'Birthdate',
                'F' => 'Barangay',
                'G' => 'Municipality',
                'H' => 'Sex',
            ],
            2 => [
                'A' => 'MARIA',
                'B' => 'LOPEZ',
                'C' => 'REYES',
                'D' => '',
                'E' => '1993/04/12',
                'F' => 'Lumbo',
                'G' => 'Valencia City',
                'H' => 'FEMALE',
            ],
        ], 'same_name_diff_content_');

        try {
            // Confirm raw binary SHA-256 differs from original, yet normalized content_hash catches it!
            expect(hash_file('sha256', $resavedPath))->not->toBe(hash_file('sha256', $path));

            $this->postJson(route('import.preview-rows'), [
                'file' => new UploadedFile($resavedPath, 'brand_new_filename.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'program_code' => 'TUPAD',
            ])->assertOk()
                ->assertJsonPath('duplicate_file.is_duplicate', true)
                ->assertJsonPath('duplicate_file.match_reason', 'identical file content');

            $this->post(route('import.store'), [
                'file' => new UploadedFile($resavedPath, 'brand_new_filename.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'program_code' => 'TUPAD',
            ])->assertRedirect()->assertSessionHas('error');

            // Case-insensitive filename match blocks upload too
            $this->postJson(route('import.preview-rows'), [
                'file' => new UploadedFile($sameNameDiffContentPath, 'VALENCIA_BATCH1.XLSX', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'program_code' => 'TUPAD',
            ])->assertOk()
                ->assertJsonPath('duplicate_file.is_duplicate', true)
                ->assertJsonPath('duplicate_file.match_reason', 'same filename');

            $this->post(route('import.store'), [
                'file' => new UploadedFile($sameNameDiffContentPath, 'VALENCIA_BATCH1.XLSX', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'program_code' => 'TUPAD',
            ])->assertRedirect()->assertSessionHas('error');

            // Also strictly blocked when creating a project from Projects page (and no orphan project created)
            $tupadId = Program::where('code', 'TUPAD')->value('id');
            $this->post(route('projects.store'), [
                'program_id' => $tupadId,
                'name' => 'Duplicate File Project Blocked',
                'implementation_type' => 'Direct Implementation',
                'municipality' => 'Valencia City',
                'target_beneficiaries' => 50,
                'year' => 2026,
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-10',
                'implementation_days' => 10,
                'file' => new UploadedFile($resavedPath, 'brand_new_filename.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])->assertRedirect()->assertSessionHas('error');

            expect(Project::where('name', 'Duplicate File Project Blocked')->exists())->toBeFalse()
                ->and(ImportLog::count())->toBe(1);
        } finally {
            @unlink($resavedPath);
            @unlink($sameNameDiffContentPath);
        }
    } finally {
        @unlink($path);
    }
});

test('official TUPAD template download route serves a valid Annex D xlsx template', function () {
    $response = $this->get(route('import.template'));

    $response->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=DOLE_TUPAD_Official_Template_Annex_D.xlsx');
});

test('reads and imports the exact client-provided DOLE Annex D format including metadata, DD/MM/YYYY dates, S/M/W civil status, dependent, employment interest, skills training, and signatory footer', function () {
    $path = createTempSpreadsheet([
        2 => ['A' => 'ANNEX D '],
        3 => ['A' => 'Profile of TUPAD Beneficiaries'],
        8 => ['A' => 'Nature of Project: '],
        9 => ['A' => 'DOLE Regional Office:', 'C' => '10'],
        10 => ['A' => 'Province:', 'C' => 'BUKIDNON'],
        11 => ['A' => 'Municipality:', 'C' => 'MALAYBALAY CITY'],
        12 => ['A' => 'Barangay:', 'C' => 'BRGY.1,2,3,4,5,6,7,8,9,10,11, AGLAYAN, SANTO NINO, SIMAYA, SUMPONG.'],
        14 => [
            'A' => 'No.',
            'B' => 'Name of Beneficiary',
            'F' => 'Birthdate1 (YYYY/MM/DD)',
            'G' => 'Project Location',
            'K' => "Type of ID \n(e.g. SSS, Voter's ID)",
            'L' => 'ID Number',
            'M' => 'Contact No. ',
            'N' => 'E-payment/Bank Account No. (indicate the type of account and no. as applicable)',
            'O' => 'Type of Beneficiary3',
            'P' => 'Occupation4',
            'Q' => 'Sex5',
            'R' => 'Civil Status6',
            'S' => 'Age',
            'T' => 'Average Monthly Income',
            'U' => 'Dependent7 (Name of Beneficiary of the Micro-insurance Holder)',
            'V' => "Interested in Wage employment or self-employment\n(Y - Yes\nN - No)",
            'W' => 'Skills Training Needed',
        ],
        15 => [
            'B' => 'First Name ',
            'C' => 'Middle Name',
            'D' => 'Last Name',
            'E' => 'Extension Name',
            'G' => 'Barangay',
            'H' => 'City/  Municipality',
            'I' => 'Province',
            'J' => 'District',
        ],
        16 => [
            'A' => '1',
            'B' => 'JANE',
            'C' => 'NUÑEZ',
            'D' => 'BARING',
            'E' => '',
            'F' => '1979-08-30',
            'G' => 'BARANGAY 1',
            'H' => 'MALAYBALAY',
            'I' => 'BUKIDNON',
            'J' => '2',
            'K' => 'NATIONAL ID',
            'L' => '5247-0819-7149-6340',
            'M' => '9535980131',
            'N' => '',
            'O' => 'UNEMPLOYED',
            'P' => 'HOMEBASED',
            'Q' => 'F',
            'R' => 'S',
            'S' => '47',
            'T' => '5000 - 10000',
            'U' => 'HANNAH MAE B. FLORES',
            'V' => 'NO',
            'W' => 'N/A',
        ],
        17 => [
            'A' => '2',
            'B' => 'JULIAN',
            'C' => '.',
            'D' => 'SUALAN',
            'E' => '',
            'F' => '20/11/1971',
            'G' => 'BARANGAY 4',
            'H' => 'MALAYBALAY',
            'I' => 'BUKIDNON',
            'J' => '2',
            'K' => 'NATIONAL ID',
            'L' => '3065-0842-5618-3923',
            'M' => '9974183770',
            'O' => 'UNDEREMPLOYED',
            'P' => 'LABORER',
            'Q' => 'M',
            'R' => 'W ',
            'S' => 'NaN',
            'T' => '5000 - 10000',
            'U' => 'ANNIE ROSE SUALAN',
            'V' => 'YES',
            'W' => 'Welding',
        ],
        19 => ['A' => 'Prepared and Certified true and Correct by:'],
        21 => ['B' => 'REYNA L. TAGAILO'],
        22 => ['B' => 'TUPAD FOCAL PERSON'],
        23 => ['B' => 'Signature over Printed Name'],
        25 => ['A' => 'Notes:'],
    ], 'client_annex_d_');

    try {
        // 1. Preview validates format + content + Annex D metadata + accurate Col U/V/W mapping
        $preview = $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($path, 'malaybalay_annex_d.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);

        $preview->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('format_valid', true)
            ->assertJsonPath('content_valid', true)
            ->assertJsonPath('header_row', 15)
            ->assertJsonPath('detected_start_row', 16)
            ->assertJsonPath('detected_end_row', 17)
            ->assertJsonPath('total_rows_found', 2)
            ->assertJsonPath('valid_rows', 2)
            ->assertJsonPath('invalid_rows', 0)
            ->assertJsonPath('sheet_metadata.is_annex_d', true)
            ->assertJsonPath('sheet_metadata.municipality', 'Malaybalay City')
            ->assertJsonPath('mapped_columns.no', 'A')
            ->assertJsonPath('mapped_columns.first_name', 'B')
            ->assertJsonPath('mapped_columns.last_name', 'D')
            ->assertJsonPath('mapped_columns.dependent_name', 'U')
            ->assertJsonPath('mapped_columns.interested_in_employment', 'V')
            ->assertJsonPath('mapped_columns.skills_training_needed', 'W')
            ->assertJsonPath('sample_rows.0.birthdate', '1979-08-30')
            ->assertJsonPath('sample_rows.1.birthdate', '1971-11-20');

        // 2. Store imports cleanly without touching footer rows
        $this->post(route('import.store'), [
            'file' => new UploadedFile($path, 'malaybalay_annex_d.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ])->assertRedirect();

        expect(Beneficiary::count())->toBe(2);

        $jane = Beneficiary::with('beneficiaryPrograms.tupadProfile')->where('last_name', 'BARING')->first();
        expect($jane)->not->toBeNull()
            ->and($jane->first_name)->toBe('JANE')
            ->and($jane->middle_name)->toBe('NUÑEZ')
            ->and($jane->sex)->toBe('Female')
            ->and($jane->civil_status)->toBe('Single')
            ->and($jane->municipality)->toBe('Malaybalay City')
            ->and($jane->contact_number)->toBe('09535980131')
            ->and($jane->beneficiaryPrograms->first()->tupadProfile->dependent_name)->toBe('HANNAH MAE B. FLORES')
            ->and($jane->beneficiaryPrograms->first()->tupadProfile->dependent_relationship)->toBe('N/A')
            ->and($jane->beneficiaryPrograms->first()->tupadProfile->interested_in_employment)->toBeFalse();

        $julian = Beneficiary::with('beneficiaryPrograms.tupadProfile')->where('last_name', 'SUALAN')->first();
        expect($julian)->not->toBeNull()
            ->and($julian->middle_name)->toBeNull()
            ->and($julian->date_of_birth->format('Y-m-d'))->toBe('1971-11-20')
            ->and($julian->civil_status)->toBe('Widowed')
            ->and($julian->beneficiaryPrograms->first()->tupadProfile->dependent_name)->toBe('ANNIE ROSE SUALAN')
            ->and($julian->beneficiaryPrograms->first()->tupadProfile->interested_in_employment)->toBeTrue()
            ->and($julian->beneficiaryPrograms->first()->tupadProfile->skills_training_needed)->toBe('Welding');
    } finally {
        @unlink($path);
    }
});

test('preview and store block TUPAD Annex D files with empty or corrupted row content', function () {
    $emptyPath = createTempSpreadsheet([
        1 => ['A' => 'No.', 'B' => 'First Name', 'C' => 'Middle Name', 'D' => 'Last Name', 'E' => 'Extension Name', 'F' => 'Birthdate', 'G' => 'Barangay', 'H' => 'City/Municipality', 'I' => 'Sex'],
    ], 'empty_content_');

    $badContentPath = createTempSpreadsheet([
        1 => ['A' => 'No.', 'B' => 'First Name', 'C' => 'Middle Name', 'D' => 'Last Name', 'E' => 'Extension Name', 'F' => 'Birthdate', 'G' => 'Barangay', 'H' => 'City/Municipality', 'I' => 'Sex'],
        2 => ['A' => '1', 'B' => 'JUAN', 'C' => 'SANTOS', 'D' => 'DELA CRUZ', 'E' => '', 'F' => 'NOT-A-DATE', 'G' => 'Poblacion', 'H' => 'Malaybalay City', 'I' => 'UNKNOWN'],
    ], 'bad_content_');

    try {
        // 1. Header-only empty file blocked
        $emptyPreview = $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($emptyPath, 'empty_template.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);

        $emptyPreview->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('format_valid', true)
            ->assertJsonPath('content_valid', false);

        $this->post(route('import.store'), [
            'file' => new UploadedFile($emptyPath, 'empty_template.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
            'new_project_name' => 'Empty Upload Project',
        ])->assertRedirect()->assertSessionHas('error');

        expect(Project::where('name', 'Empty Upload Project')->exists())->toBeFalse();

        // 2. Corrupted content file blocked
        $badPreview = $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($badContentPath, 'bad_content.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);

        $badPreview->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('format_valid', true)
            ->assertJsonPath('content_valid', false)
            ->assertJsonPath('valid_rows', 0)
            ->assertJsonPath('invalid_rows', 1);

        $this->post(route('import.store'), [
            'file' => new UploadedFile($badContentPath, 'bad_content.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ])->assertRedirect()->assertSessionHas('error');

        expect(Beneficiary::count())->toBe(0);
    } finally {
        @unlink($emptyPath);
        @unlink($badContentPath);
    }
});

test('attached file viewer returns full parsed rows for Annex D files and raw sheet rows for invalid format files', function () {
    $this->get(route('import.index'))
        ->assertOk()
        ->assertSee('View File')
        ->assertSee('Close Preview');

    $this->get(route('projects.create'))
        ->assertOk()
        ->assertSee('View File')
        ->assertSee('Close Preview');

    $validPath = createTempSpreadsheet([
        1 => ['A' => 'No.', 'B' => 'First Name', 'C' => 'Middle Name', 'D' => 'Last Name', 'E' => 'Extension Name', 'F' => 'Birthdate', 'G' => 'Barangay', 'H' => 'City/Municipality', 'I' => 'Sex', 'J' => 'ID Number', 'K' => 'Contact No.'],
        2 => ['A' => '1', 'B' => 'MARIA', 'C' => 'REYES', 'D' => 'SANTOS', 'E' => '', 'F' => '15/06/1990', 'G' => 'CASISANG', 'H' => 'Malaybalay City', 'I' => 'F', 'J' => '1234-5678', 'K' => '09171234567'],
        3 => ['A' => '2', 'B' => 'PEDRO', 'C' => '', 'D' => 'CRUZ', 'E' => '', 'F' => 'NOT-A-DATE', 'G' => 'SUMPONG', 'H' => 'Malaybalay City', 'I' => 'M', 'J' => '9876-5432', 'K' => '09181234567'],
    ], 'viewer_valid_');

    $invalidFormatPath = createTempSpreadsheet([
        1 => ['A' => 'Full Name', 'B' => 'Remarks'],
        2 => ['A' => 'Juan Dela Cruz', 'B' => 'Sample note'],
    ], 'viewer_raw_');

    try {
        $validPreview = $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($validPath, 'viewer_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);

        $validPreview->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'preview_rows')
            ->assertJsonPath('preview_rows.0.last_name', 'SANTOS')
            ->assertJsonPath('preview_rows.0.first_name', 'MARIA')
            ->assertJsonPath('preview_rows.0.birthdate', '1990-06-15')
            ->assertJsonPath('preview_rows.0.id_number', '1234-5678')
            ->assertJsonPath('preview_rows.0.status', 'valid')
            ->assertJsonPath('preview_rows.1.last_name', 'CRUZ')
            ->assertJsonPath('preview_rows.1.status', 'invalid');

        $rawPreview = $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($invalidFormatPath, 'unformatted.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ]);

        $rawPreview->assertOk()
            ->assertJsonPath('format_valid', false)
            ->assertJsonPath('raw_sheet.columns', ['A', 'B'])
            ->assertJsonCount(2, 'raw_sheet.rows')
            ->assertJsonPath('raw_sheet.rows.1.cells.A', 'Juan Dela Cruz');
    } finally {
        @unlink($validPath);
        @unlink($invalidFormatPath);
    }
});

test('deleting a project, clearing its beneficiaries, or deleting the import log allows re-importing the exact same file', function () {
    $fileA = createTempSpreadsheet([
        1 => ['A' => 'No.', 'B' => 'First Name', 'C' => 'Middle Name', 'D' => 'Last Name', 'E' => 'Extension Name', 'F' => 'Birthdate', 'G' => 'Barangay', 'H' => 'City/Municipality', 'I' => 'Sex'],
        2 => ['A' => '1', 'B' => 'CARLO', 'C' => 'REYES', 'D' => 'MENDOZA', 'E' => '', 'F' => '10/05/1990', 'G' => 'CASISANG', 'H' => 'Malaybalay City', 'I' => 'Male'],
    ], 'reimport_a_');

    $fileB = createTempSpreadsheet([
        1 => ['A' => 'No.', 'B' => 'First Name', 'C' => 'Middle Name', 'D' => 'Last Name', 'E' => 'Extension Name', 'F' => 'Birthdate', 'G' => 'Barangay', 'H' => 'City/Municipality', 'I' => 'Sex'],
        2 => ['A' => '1', 'B' => 'ANA', 'C' => 'CRUZ', 'D' => 'SANTOS', 'E' => '', 'F' => '18/08/1993', 'G' => 'SUMPONG', 'H' => 'Malaybalay City', 'I' => 'Female'],
    ], 'reimport_b_');

    try {
        // Import File A into Project A and File B into Project B
        $this->post(route('import.store'), [
            'file' => new UploadedFile($fileA, 'batch_a.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
            'new_project_name' => 'Batch A Project',
        ])->assertRedirect();

        $this->post(route('import.store'), [
            'file' => new UploadedFile($fileB, 'batch_b.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
            'new_project_name' => 'Batch B Project',
        ])->assertRedirect();

        $projectA = Project::where('name', 'Batch A Project')->firstOrFail();
        $projectB = Project::where('name', 'Batch B Project')->firstOrFail();

        // While active, both File A and File B are blocked
        $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($fileA, 'batch_a.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ])->assertOk()->assertJsonPath('duplicate_file.is_duplicate', true);

        // 1. Delete Project A -> File A can immediately be re-imported, while File B stays blocked!
        $this->delete(route('projects.destroy', $projectA))
            ->assertRedirect(route('projects.index'));

        $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($fileA, 'batch_a.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ])->assertOk()->assertJsonPath('duplicate_file', null);

        $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($fileB, 'batch_b.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ])->assertOk()->assertJsonPath('duplicate_file.is_duplicate', true);

        // 2. Delete all beneficiaries in Project B (leaving Project B & ImportLog intact) -> File B can now be re-imported!
        Beneficiary::where('last_name', 'SANTOS')->delete();

        $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($fileB, 'batch_b.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ])->assertOk()->assertJsonPath('duplicate_file', null);

        // Re-importing File B actually succeeds
        $this->post(route('import.store'), [
            'file' => new UploadedFile($fileB, 'batch_b.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
            'project_id' => $projectB->id,
        ])->assertRedirect()->assertSessionHas('success');

        // 3. Delete the ImportLog directly -> File B can be re-imported again
        $latestLog = ImportLog::where('project_id', $projectB->id)->latest('id')->firstOrFail();
        $this->delete(route('import.destroy', $latestLog))
            ->assertRedirect(route('import.index'));

        $this->postJson(route('import.preview-rows'), [
            'file' => new UploadedFile($fileB, 'batch_b.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'program_code' => 'TUPAD',
        ])->assertOk()->assertJsonPath('duplicate_file', null);
    } finally {
        @unlink($fileA);
        @unlink($fileB);
    }
});
