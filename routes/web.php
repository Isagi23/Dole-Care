<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\AvailmentController;
use App\Http\Controllers\BeneficiaryController;
use App\Http\Controllers\BeneficiaryMergeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DilpGroupController;
use App\Http\Controllers\DilpProjectController;
use App\Http\Controllers\DuplicateController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ParticipationHistoryController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Guest Routes (Rate Limited)
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.perform');

    Route::get('register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('register', [RegisterController::class, 'register'])->middleware('throttle:register')->name('register.perform');

    Route::get('forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:password-reset-request')->name('password.email');

    Route::get('reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('reset-password', [ResetPasswordController::class, 'reset'])->middleware('throttle:password-reset-submit')->name('password.store');

    Route::get('offline-reset', [ResetPasswordController::class, 'showOfflineForm'])->name('password.offline');
    Route::post('offline-reset', [ResetPasswordController::class, 'resetWithRecoveryCode'])->middleware('throttle:password-reset-submit')->name('password.offline.store');
});

// Authenticated Routes
Route::middleware(['auth', 'track.activity', 'check.password.reset'])->group(function () {

    Route::post('logout', [LoginController::class, 'logout'])->name('logout');

    // Password Change
    Route::get('change-password', [PasswordController::class, 'showChangeForm'])->name('password.change');
    Route::post('change-password', [PasswordController::class, 'change'])->name('password.update');

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Beneficiaries Write Operations, Availments, Merge & Archives Management (Admin, Encoder)
    Route::middleware('role:Admin|Encoder')->group(function () {
        Route::post('beneficiaries/{beneficiary}/availments', [AvailmentController::class, 'store'])->name('beneficiaries.availments.store');
        Route::put('availments/{availment}', [AvailmentController::class, 'update'])->name('availments.update');
        Route::delete('availments/{availment}', [AvailmentController::class, 'destroy'])->name('availments.destroy');

        Route::get('beneficiaries/create', [BeneficiaryController::class, 'create'])->name('beneficiaries.create');
        Route::post('beneficiaries', [BeneficiaryController::class, 'store'])->name('beneficiaries.store');
        Route::get('beneficiaries/{beneficiary}/edit', [BeneficiaryController::class, 'edit'])->name('beneficiaries.edit');
        Route::match(['put', 'patch'], 'beneficiaries/{beneficiary}', [BeneficiaryController::class, 'update'])->name('beneficiaries.update');
        Route::delete('beneficiaries/{beneficiary}', [BeneficiaryController::class, 'destroy'])->name('beneficiaries.destroy');

        Route::post('beneficiaries/{id}/restore', [BeneficiaryController::class, 'restore'])->name('beneficiaries.restore');
        Route::post('beneficiaries/bulk-restore', [BeneficiaryController::class, 'bulkRestore'])->name('beneficiaries.bulk-restore');
        Route::delete('beneficiaries/{id}/force-delete', [BeneficiaryController::class, 'forceDelete'])->name('beneficiaries.force-delete');
        Route::post('beneficiaries/bulk-force-delete', [BeneficiaryController::class, 'bulkForceDelete'])->name('beneficiaries.bulk-force-delete');
        Route::post('beneficiaries/merge', [BeneficiaryMergeController::class, 'merge'])->name('beneficiaries.merge');
        Route::get('beneficiaries/search-candidates', [BeneficiaryMergeController::class, 'searchCandidates'])->name('beneficiaries.search-candidates');
        Route::post('beneficiaries/bulk-delete', [BeneficiaryController::class, 'bulkDestroy'])->name('beneficiaries.bulk-delete');
        Route::match(['get', 'post'], 'beneficiaries/check-duplicate', [BeneficiaryController::class, 'checkDuplicate'])->name('beneficiaries.check-duplicate');
    });

    // Beneficiaries Read-Only Views (All authenticated roles)
    Route::get('beneficiaries', [BeneficiaryController::class, 'index'])->name('beneficiaries.index');
    Route::get('beneficiaries/archived', [BeneficiaryController::class, 'archived'])->name('beneficiaries.archived');
    Route::get('beneficiaries/{beneficiary}', [BeneficiaryController::class, 'show'])->name('beneficiaries.show');

    // Privacy-Safe Yearly Participation History (Name + Program + Year only)
    Route::get('participation-history', [ParticipationHistoryController::class, 'index'])->name('history.index');

    // Reports & Export Options
    Route::get('reports', [ExportController::class, 'index'])->name('reports.index');
    Route::get('export/excel', [ExportController::class, 'exportExcel'])->name('export.excel');
    Route::get('export/csv', [ExportController::class, 'exportCsv'])->name('export.csv');
    Route::get('export/pdf', [ExportController::class, 'exportPdf'])->name('export.pdf');
    Route::get('api/barangays-by-municipality', [ExportController::class, 'getBarangaysByMunicipality'])->name('api.barangays');

    // Duplicates Review (Admin, Encoder)
    Route::middleware('role:Admin|Encoder')->group(function () {
        Route::get('duplicates', [DuplicateController::class, 'index'])->name('duplicates.index');
        Route::post('duplicates/scan', [DuplicateController::class, 'scan'])->name('duplicates.scan');
        Route::get('duplicates/bulk-preview', [DuplicateController::class, 'bulkPreview'])->name('duplicates.bulk-preview');
        Route::post('duplicates/bulk-resolve', [DuplicateController::class, 'bulkResolve'])->name('duplicates.bulk-resolve');
        Route::post('duplicates/{flag}/resolve', [DuplicateController::class, 'resolve'])->name('duplicates.resolve');
    });

    // DILP Management (writes: Admin, Encoder; reads: all authenticated roles)
    Route::middleware('role:Admin|Encoder')->group(function () {
        Route::post('dilp-groups/{group}/import-members', [DilpGroupController::class, 'importCoPartnerMembers'])->name('dilp.groups.import-members');
        Route::post('dilp/groups/{group}/import-members', [DilpGroupController::class, 'importCoPartnerMembers']);
        Route::get('dilp/groups/create', [DilpGroupController::class, 'create'])->name('dilp.groups.create');
        Route::post('dilp/groups', [DilpGroupController::class, 'store'])->name('dilp.groups.store');
        Route::get('dilp/groups/{group}/edit', [DilpGroupController::class, 'edit'])->name('dilp.groups.edit');
        Route::match(['put', 'patch'], 'dilp/groups/{group}', [DilpGroupController::class, 'update'])->name('dilp.groups.update');
        Route::delete('dilp/groups/{group}', [DilpGroupController::class, 'destroy'])->name('dilp.groups.destroy');

        Route::get('dilp/projects/create', [DilpProjectController::class, 'create'])->name('dilp.projects.create');
        Route::post('dilp/projects', [DilpProjectController::class, 'store'])->name('dilp.projects.store');
        Route::get('dilp/projects/{project}/edit', [DilpProjectController::class, 'edit'])->name('dilp.projects.edit');
        Route::match(['put', 'patch'], 'dilp/projects/{project}', [DilpProjectController::class, 'update'])->name('dilp.projects.update');
        Route::delete('dilp/projects/{project}', [DilpProjectController::class, 'destroy'])->name('dilp.projects.destroy');
    });
    Route::get('dilp/groups', [DilpGroupController::class, 'index'])->name('dilp.groups.index');
    Route::get('dilp/groups/{group}', [DilpGroupController::class, 'show'])->name('dilp.groups.show');
    Route::get('dilp/projects', [DilpProjectController::class, 'index'])->name('dilp.projects.index');
    Route::get('dilp/projects/{project}', [DilpProjectController::class, 'show'])->name('dilp.projects.show');

    // Projects (browse: all roles; manage: Admin, Encoder; permanent delete: Admin only)
    Route::middleware('role:Admin|Encoder')->group(function () {
        Route::get('projects/create', [ProjectController::class, 'create'])->name('projects.create');
        Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::get('projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
        Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
        Route::post('projects/{id}/restore', [ProjectController::class, 'restore'])->name('projects.restore');
    });
    Route::middleware('role:Admin')->group(function () {
        Route::delete('projects/{id}/force-delete', [ProjectController::class, 'forceDelete'])->name('projects.force-delete');
    });
    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('projects/{project}/file-preview', [ProjectController::class, 'filePreview'])->name('projects.file-preview');
    Route::get('projects/{project}/file-download', [ProjectController::class, 'downloadFile'])->name('projects.file-download');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');

    // Import Data (Admin, Encoder)
    Route::middleware('role:Admin|Encoder')->group(function () {
        Route::get('import', [ImportController::class, 'index'])->name('import.index');
        Route::get('import/template', [ImportController::class, 'downloadTemplate'])->name('import.template');
        Route::post('import/preview-rows', [ImportController::class, 'previewRows'])->name('import.preview-rows');
        Route::post('import', [ImportController::class, 'store'])->name('import.store');
        Route::get('import/{importLog}', [ImportController::class, 'show'])->name('import.show');
        Route::delete('import/{importLog}', [ImportController::class, 'destroy'])->name('import.destroy');
    });

    // Admin Only: Users, Audit Trail & Settings
    Route::middleware('role:Admin')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('users/{user}/approve', [UserController::class, 'approve'])->name('users.approve');
        Route::post('users/{user}/reject', [UserController::class, 'reject'])->name('users.reject');
        Route::post('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::post('users/{user}/recovery-code', [UserController::class, 'generateRecoveryCode'])->name('users.recovery-code');

        Route::get('audit-logs', [AuditController::class, 'index'])->name('audit.index');
        Route::get('audit-logs/export', [AuditController::class, 'exportCsv'])->name('audit.export');

        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('settings', [SettingController::class, 'update'])->name('settings.update');
        Route::post('archives/yearly', [SettingController::class, 'createYearlyArchive'])->name('archives.yearly.create');
        Route::get('archives/yearly/{filename}', [SettingController::class, 'downloadYearlyArchive'])->name('archives.yearly.download');
        Route::post('archives/prune-logs', [SettingController::class, 'pruneImportLogs'])->name('archives.prune-logs');
        Route::post('backups/database', [SettingController::class, 'createDatabaseBackup'])->name('backups.database.create');
        Route::get('backups/database/{filename}', [SettingController::class, 'downloadDatabaseBackup'])->name('backups.database.download');
    });
});
