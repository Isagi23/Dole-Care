<?php

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\Program;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('email', 'admin@dole-bukidnon.gov.ph')->firstOrFail();
    $this->tupad = Program::where('code', 'TUPAD')->firstOrFail();
});

test('login notifies when user email is not registered in the system', function () {
    $response = $this->followingRedirects()->post('/login', [
        'email' => 'not-registered@dole-bukidnon.gov.ph',
        'password' => 'any-password-123',
    ]);

    $this->assertGuest();
    $response->assertOk()
        ->assertSee('No account found with this email address. This user is not registered in the system.');
});

test('login notifies when password is wrong for an existing user account', function () {
    $response = $this->followingRedirects()->post('/login', [
        'email' => $this->admin->email,
        'password' => 'definitely-wrong-password',
    ]);

    $this->assertGuest();
    $response->assertOk()
        ->assertSee('Wrong email or password. The password you entered is incorrect.');
});

test('beneficiaries masterlist filters by project implementation and unassigned, and bulk archive honors project filter', function () {
    $this->actingAs($this->admin);

    $projectA = Project::create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Malaybalay Batch Alpha',
        'year' => 2026,
        'municipality' => 'Malaybalay City',
        'implementation_type' => 'Direct Implementation',
        'created_by' => $this->admin->id,
    ]);

    $projectB = Project::create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Valencia Batch Beta',
        'year' => 2026,
        'municipality' => 'Valencia City',
        'implementation_type' => 'Direct Implementation',
        'created_by' => $this->admin->id,
    ]);

    $benA = Beneficiary::create([
        'full_name' => 'ALVAREZ, CARLO DIZON',
        'first_name' => 'CARLO',
        'middle_name' => 'DIZON',
        'last_name' => 'ALVAREZ',
        'date_of_birth' => '1990-02-10',
        'sex' => 'Male',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
    ]);

    $benB = Beneficiary::create([
        'full_name' => 'MENDOZA, ELENA CRUZ',
        'first_name' => 'ELENA',
        'middle_name' => 'CRUZ',
        'last_name' => 'MENDOZA',
        'date_of_birth' => '1993-06-22',
        'sex' => 'Female',
        'barangay' => 'POBLACION',
        'municipality' => 'Valencia City',
    ]);

    $benUnassigned = Beneficiary::create([
        'full_name' => 'SOLIS, DANTE REYES',
        'first_name' => 'DANTE',
        'middle_name' => 'REYES',
        'last_name' => 'SOLIS',
        'date_of_birth' => '1988-11-05',
        'sex' => 'Male',
        'barangay' => 'SUMPONG',
        'municipality' => 'Malaybalay City',
    ]);

    BeneficiaryProgram::create([
        'beneficiary_id' => $benA->id,
        'program_id' => $this->tupad->id,
        'project_id' => $projectA->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    BeneficiaryProgram::create([
        'beneficiary_id' => $benB->id,
        'program_id' => $this->tupad->id,
        'project_id' => $projectB->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    BeneficiaryProgram::create([
        'beneficiary_id' => $benUnassigned->id,
        'program_id' => $this->tupad->id,
        'project_id' => null,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    // Filter by Project A
    $this->get(route('beneficiaries.index', ['project_id' => $projectA->id]))
        ->assertOk()
        ->assertSee('Project Implementation')
        ->assertSee('TUPAD Malaybalay Batch Alpha')
        ->assertSee('ALVAREZ, CARLO')
        ->assertDontSee('MENDOZA, ELENA')
        ->assertDontSee('SOLIS, DANTE');

    // Filter by Unassigned to Project
    $this->get(route('beneficiaries.index', ['project_id' => 'unassigned']))
        ->assertOk()
        ->assertSee('Project Implementation')
        ->assertSee('Unassigned')
        ->assertSee('SOLIS, DANTE')
        ->assertDontSee('ALVAREZ, CARLO')
        ->assertDontSee('MENDOZA, ELENA');

    // Bulk archive with delete_all_matching + project_id only archives Project A
    $this->post(route('beneficiaries.bulk-delete'), [
        'delete_all_matching' => '1',
        'project_id' => (string) $projectA->id,
    ])->assertRedirect();

    expect(Beneficiary::find($benA->id))->toBeNull();
    expect(Beneficiary::withTrashed()->find($benA->id))->not->toBeNull();
    expect(Beneficiary::find($benB->id))->not->toBeNull();
    expect(Beneficiary::find($benUnassigned->id))->not->toBeNull();
});

test('archived beneficiaries page includes permanent delete confirmation prompts for single and bulk delete', function () {
    $this->actingAs($this->admin);

    $archived = Beneficiary::create([
        'full_name' => 'DELA ROSA, PAOLO SANTOS',
        'first_name' => 'PAOLO',
        'middle_name' => 'SANTOS',
        'last_name' => 'DELA ROSA',
        'date_of_birth' => '1985-09-14',
        'sex' => 'Male',
        'barangay' => 'AGLAYAN',
        'municipality' => 'Malaybalay City',
    ]);
    $archived->delete();

    $this->get(route('beneficiaries.archived'))
        ->assertOk()
        ->assertSee('Yes, Delete Permanently')
        ->assertSee('No, Keep in Archive')
        ->assertSee('WARNING: This action is permanent and cannot be undone', false);
});

test('application timezone is Asia/Manila and dashboard and audit trail render PHT timestamps', function () {
    expect(config('app.timezone'))->toBe('Asia/Manila');

    $this->actingAs($this->admin);

    AuditLog::log([
        'action' => 'login',
        'description' => 'Timezone verification audit log entry',
    ]);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('PHT');

    $this->get(route('audit.index'))
        ->assertOk()
        ->assertSee('Timezone verification audit log entry')
        ->assertSee('PHT');
});

test('validator role is removed and only Admin, Encoder, and Viewer roles exist with Encoder allowed on duplicates console', function () {
    $roles = Role::orderBy('name')->pluck('name')->all();

    expect($roles)->toBe(['Admin', 'Encoder', 'Viewer'])
        ->and($roles)->not->toContain('Validator');

    // Admin User Accounts page does not expose Validator role and rejects it on store
    $this->actingAs($this->admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertSee('Admin')
        ->assertSee('Encoder')
        ->assertSee('Viewer')
        ->assertDontSee('Validator');

    $this->actingAs($this->admin)
        ->post(route('users.store'), [
            'name' => 'Legacy Validator User',
            'email' => 'legacy.validator@dole-bukidnon.gov.ph',
            'password' => 'Password@123',
            'role' => 'Validator',
        ])
        ->assertSessionHasErrors('role');

    // Encoder can access Duplicate Flags Console; Viewer cannot
    $encoder = User::factory()->create(['is_active' => true]);
    $encoder->assignRole('Encoder');

    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->assignRole('Viewer');

    $this->actingAs($encoder)
        ->get(route('duplicates.index'))
        ->assertOk();

    $this->actingAs($viewer)
        ->get(route('duplicates.index'))
        ->assertForbidden();
});
