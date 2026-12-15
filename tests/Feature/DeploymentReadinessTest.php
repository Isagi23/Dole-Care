<?php

use App\Http\Controllers\ExportController;
use App\Jobs\ProcessBeneficiaryImportJob;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\ImportLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\AccountRequestStatusNotification;
use App\Notifications\AccountRequestSubmittedNotification;
use App\Services\DatabaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('email', 'admin@dole-bukidnon.gov.ph')->firstOrFail();
});

test('admin can edit approved staff details and switch role while admin accounts remain protected', function () {
    $staff = User::factory()->create([
        'name' => 'Old Name',
        'email' => 'old.staff@dole-bukidnon.gov.ph',
        'employee_id' => 'EMP-100',
        'is_active' => true,
        'approval_status' => User::APPROVAL_APPROVED,
    ]);
    $staff->assignRole('Viewer');

    $this->actingAs($this->admin)
        ->put(route('users.update', $staff), [
            'name' => 'Updated Staff Name',
            'email' => 'updated.staff@dole-bukidnon.gov.ph',
            'employee_id' => 'EMP-200',
            'role' => 'Encoder',
        ])
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success');

    $staff->refresh();
    expect($staff->name)->toBe('Updated Staff Name')
        ->and($staff->email)->toBe('updated.staff@dole-bukidnon.gov.ph')
        ->and($staff->employee_id)->toBe('EMP-200')
        ->and($staff->hasRole('Encoder'))->toBeTrue()
        ->and($staff->hasRole('Viewer'))->toBeFalse();

    // Admin cannot edit own account via staff management endpoint
    $this->actingAs($this->admin)
        ->put(route('users.update', $this->admin), [
            'name' => 'Hacked Admin',
            'email' => $this->admin->email,
            'role' => 'Encoder',
        ])
        ->assertForbidden();
});

test('offline admin one-time recovery code resets password without internet and is strictly single-use', function () {
    $encoder = User::factory()->create([
        'name' => 'Offline Encoder',
        'email' => 'offline.encoder@dole-bukidnon.gov.ph',
        'password' => Hash::make('OldPass@1234'),
        'is_active' => true,
        'approval_status' => User::APPROVAL_APPROVED,
    ]);
    $encoder->assignRole('Encoder');

    // Admin generates a 15-minute offline recovery code
    $response = $this->actingAs($this->admin)
        ->post(route('users.recovery-code', $encoder))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('generated_recovery_code');

    $recoveryPayload = session('generated_recovery_code');
    expect($recoveryPayload['code'] ?? '')->toMatch('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/');

    $this->post(route('logout'));

    // Guest can open offline reset page
    $this->get(route('password.offline'))
        ->assertOk()
        ->assertSee('Offline Password Recovery');

    // Wrong code fails
    $this->post(route('password.offline.store'), [
        'email' => $encoder->email,
        'recovery_code' => 'WRONG-CODE',
        'password' => 'NewOffline@2026',
        'password_confirmation' => 'NewOffline@2026',
    ])->assertSessionHasErrors('recovery_code');

    // Valid code resets password and clears hash
    $this->post(route('password.offline.store'), [
        'email' => $encoder->email,
        'recovery_code' => $recoveryPayload['code'],
        'password' => 'NewOffline@2026',
        'password_confirmation' => 'NewOffline@2026',
    ])->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $encoder->refresh();
    expect(Hash::check('NewOffline@2026', $encoder->password))->toBeTrue()
        ->and($encoder->recovery_code_hash)->toBeNull()
        ->and($encoder->recovery_code_expires_at)->toBeNull();

    // Code cannot be reused a second time
    $this->post(route('password.offline.store'), [
        'email' => $encoder->email,
        'recovery_code' => $recoveryPayload['code'],
        'password' => 'AnotherPass@2026',
        'password_confirmation' => 'AnotherPass@2026',
    ])->assertSessionHasErrors('recovery_code');

    // User can sign in immediately with the new password
    $this->post(route('login.perform'), [
        'email' => $encoder->email,
        'password' => 'NewOffline@2026',
    ])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($encoder);
});

test('import rejects disallowed file extensions and csv export neutralizes spreadsheet formula injection', function () {
    $badFile = UploadedFile::fake()->createWithContent('shell.php', '<?php echo "nope";');

    $this->actingAs($this->admin)
        ->postJson(route('import.preview-rows'), [
            'file' => $badFile,
            'program_code' => 'TUPAD',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(ExportController::sanitizeCsvCell('=CMD()'))->toBe("'=CMD()")
        ->and(ExportController::sanitizeCsvCell('+SUM(A1:A2)'))->toBe("'+SUM(A1:A2)")
        ->and(ExportController::sanitizeCsvCell('@HYPERLINK'))->toBe("'@HYPERLINK")
        ->and(ExportController::sanitizeCsvCell('DELA CRUZ'))->toBe('DELA CRUZ');

    Beneficiary::create([
        'full_name' => '=HYPERLINK("BAD"), JUAN',
        'first_name' => 'JUAN',
        'last_name' => '=HYPERLINK("BAD")',
        'date_of_birth' => '1992-03-15',
        'sex' => 'Male',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
    ]);

    $csvResponse = $this->actingAs($this->admin)->get(route('export.csv'));
    $csvResponse->assertOk();
    expect($csvResponse->streamedContent())->toContain("'=HYPERLINK");
});

test('audit trail supports date range filtering and csv export for admin only', function () {
    $oldLog = AuditLog::create([
        'user_id' => $this->admin->id,
        'action' => 'create',
        'description' => 'Old Audit Event From 2024',
        'ip_address' => '127.0.0.1',
        'created_at' => now()->subDays(400),
    ]);
    $recentLog = AuditLog::create([
        'user_id' => $this->admin->id,
        'action' => 'update',
        'description' => 'Recent Audit Event Today',
        'ip_address' => '127.0.0.1',
        'created_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->get(route('audit.index', [
            'date_from' => now()->subDay()->toDateString(),
            'date_to' => now()->addDay()->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('Recent Audit Event Today')
        ->assertDontSee('Old Audit Event From 2024');

    $exportResponse = $this->actingAs($this->admin)
        ->get(route('audit.export', [
            'date_from' => now()->subDay()->toDateString(),
        ]));
    $exportResponse->assertOk();
    expect($exportResponse->streamedContent())->toContain('Recent Audit Event Today')
        ->and($exportResponse->streamedContent())->not->toContain('Old Audit Event From 2024');

    // Prune command respects retention days
    $this->artisan('dole:prune-audit-logs', ['--days' => 365])->assertSuccessful();
    expect(AuditLog::find($oldLog->id))->toBeNull()
        ->and(AuditLog::find($recentLog->id))->not->toBeNull();
});

test('full offline database backup endpoint creates and safely downloads sql.gz archive while rejecting traversal', function () {
    $createdPath = null;

    try {
        $this->actingAs($this->admin)
            ->post(route('backups.database.create'))
            ->assertRedirect(route('settings.index'))
            ->assertSessionHas('success');

        $service = app(DatabaseBackupService::class);
        $latest = $service->listBackups()->first();
        expect($latest)->not->toBeNull();
        $createdPath = $service->resolveBackupPath($latest['filename']);
        expect($createdPath)->not->toBeNull();

        $this->actingAs($this->admin)
            ->get(route('backups.database.download', $latest['filename']))
            ->assertOk()
            ->assertHeader('content-type', 'application/gzip');

        // Path traversal attempt is blocked
        $this->actingAs($this->admin)
            ->get(route('backups.database.download', '..%2F..%2F.env'))
            ->assertNotFound();
    } finally {
        if ($createdPath && File::exists($createdPath)) {
            File::delete($createdPath);
        }
    }
});

test('app layout is offline-safe without google fonts, sends CSP header, and renders branded error pages', function () {
    expect(File::exists(public_path('manifest.webmanifest')))->toBeTrue();

    $this->actingAs($this->admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('fonts.googleapis.com')
        ->assertSee('manifest.webmanifest')
        ->assertHeader('Content-Security-Policy');

    $viewer = User::factory()->create([
        'is_active' => true,
        'approval_status' => User::APPROVAL_APPROVED,
    ]);
    $viewer->assignRole('Viewer');

    $this->actingAs($viewer)
        ->get(route('users.index'))
        ->assertForbidden()
        ->assertSee('Access Restricted')
        ->assertSee('DOLE-CARE');

    $this->actingAs($this->admin)
        ->get('/this-page-does-not-exist-404')
        ->assertNotFound()
        ->assertSee('Page Not Found')
        ->assertSee('DOLE-CARE');

    // Standardized logo without spaces
    expect(File::exists(public_path('dole-logo.png')))->toBeTrue()
        ->and(File::exists(public_path('logo dole.png')))->toBeFalse();
});

test('viewer exports mask sensitive PII per RA 10173 while admin receives full unmasked data, and auth pages show privacy notice', function () {
    $this->get(route('login'))->assertOk()->assertSee('Republic Act No. 10173');
    $this->get(route('register'))->assertOk()->assertSee('RA 10173');

    Beneficiary::create([
        'full_name' => 'SANTOS, MARIA CRUZ',
        'first_name' => 'MARIA',
        'middle_name' => 'CRUZ',
        'last_name' => 'SANTOS',
        'date_of_birth' => '1991-06-15',
        'sex' => 'Female',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
        'government_id_type' => 'PhilSys',
        'government_id_number' => '1234-5678-9012',
        'contact_number' => '09171234567',
    ]);

    $viewer = User::factory()->create([
        'is_active' => true,
        'approval_status' => User::APPROVAL_APPROVED,
    ]);
    $viewer->assignRole('Viewer');

    $viewerCsv = $this->actingAs($viewer)->get(route('export.csv'))->assertOk()->streamedContent();
    expect($viewerCsv)->not->toContain('1234-5678-9012')
        ->and($viewerCsv)->not->toContain('09171234567')
        ->and($viewerCsv)->toContain('**********9012')
        ->and($viewerCsv)->toContain('*******4567');

    $adminCsv = $this->actingAs($this->admin)->get(route('export.csv'))->assertOk()->streamedContent();
    expect($adminCsv)->toContain('1234-5678-9012')
        ->and($adminCsv)->toContain('09171234567');
});

test('admin can delete staff accounts, rejected applicants can re-apply, and offline-safe notifications fire on status changes', function () {
    Notification::fake();

    // Applicant submits registration -> Admin is notified
    $this->post(route('register.perform'), [
        'name' => 'Pedro Reapply',
        'email' => 'pedro.reapply@dole-bukidnon.gov.ph',
        'employee_id' => 'EMP-777',
        'role' => 'Encoder',
        'password' => 'StrongPass@2026',
        'password_confirmation' => 'StrongPass@2026',
    ])->assertRedirect(route('login'));

    $applicant = User::where('email', 'pedro.reapply@dole-bukidnon.gov.ph')->firstOrFail();
    Notification::assertSentTo($this->admin, AccountRequestSubmittedNotification::class);

    // Admin rejects -> applicant notified
    $this->actingAs($this->admin)
        ->post(route('users.reject', $applicant), ['rejection_reason' => 'Typo in ID'])
        ->assertRedirect(route('users.index'));

    Notification::assertSentTo($applicant, AccountRequestStatusNotification::class, fn ($n) => $n->approved === false);

    // Log out and let the rejected applicant re-apply cleanly
    $this->post(route('logout'));
    $this->post(route('register.perform'), [
        'name' => 'Pedro Reapply Fixed',
        'email' => 'pedro.reapply@dole-bukidnon.gov.ph',
        'employee_id' => 'EMP-778',
        'role' => 'Viewer',
        'password' => 'NewStrong@2026',
        'password_confirmation' => 'NewStrong@2026',
    ])->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $applicant->refresh();
    expect($applicant->isPendingApproval())->toBeTrue()
        ->and($applicant->requested_role)->toBe('Viewer')
        ->and($applicant->rejection_reason)->toBeNull();

    // Admin approves -> applicant notified
    $this->actingAs($this->admin)
        ->post(route('users.approve', $applicant), ['role' => 'Viewer'])
        ->assertRedirect(route('users.index'));

    Notification::assertSentTo($applicant, AccountRequestStatusNotification::class, fn ($n) => $n->approved === true);

    // Admin can delete non-Admin staff (soft-delete), but cannot delete Admin self
    $this->actingAs($this->admin)
        ->delete(route('users.destroy', $this->admin))
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->delete(route('users.destroy', $applicant))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success');

    expect(User::find($applicant->id))->toBeNull()
        ->and(User::withTrashed()->find($applicant->id))->not->toBeNull();
});

test('large import dispatches background job when import_queue_enabled is true', function () {
    Queue::fake();
    config()->set('app.import_queue_enabled', true);
    SystemSetting::set('bulk_import_threshold', '1');

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray([
        ['First Name', 'Last Name', 'Extension', 'Middle Name', 'Birthdate', 'Barangay', 'Municipality', 'Sex'],
        ['JUAN', 'DELA CRUZ', '', 'SANTOS', '1991/08/15', 'CASISANG', 'Malaybalay City', 'MALE'],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'queued_batch_').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    try {
        $file = new UploadedFile($path, 'queued_batch.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->admin)
            ->post(route('import.store'), [
                'file' => $file,
                'program_code' => 'TUPAD',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(ProcessBeneficiaryImportJob::class);

        $queuedLog = ImportLog::latest()->first();
        expect($queuedLog)->not->toBeNull()
            ->and($queuedLog->status)->toBe('queued');
    } finally {
        @unlink($path);
    }
});
