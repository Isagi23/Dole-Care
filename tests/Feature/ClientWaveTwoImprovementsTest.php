<?php

use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\DuplicateFlag;
use App\Models\Program;
use App\Models\Project;
use App\Models\User;
use App\Services\DuplicateDetectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('email', 'admin@dole-bukidnon.gov.ph')->firstOrFail();
    $this->tupad = Program::where('code', 'TUPAD')->firstOrFail();
});

test('strong password policy requires special characters across registration, staff creation, password change, and password reset', function () {
    // 1. Self-registration rejects password without symbol
    $this->post(route('register.perform'), [
        'name' => 'Weak Password Applicant',
        'email' => 'weak.reg@dole-bukidnon.gov.ph',
        'role' => 'Encoder',
        'password' => 'Password123',
        'password_confirmation' => 'Password123',
    ])->assertSessionHasErrors('password');

    // Accepts strong password with special character
    $this->post(route('register.perform'), [
        'name' => 'Strong Password Applicant',
        'email' => 'strong.reg@dole-bukidnon.gov.ph',
        'role' => 'Encoder',
        'password' => 'Strong@1234',
        'password_confirmation' => 'Strong@1234',
    ])->assertRedirect(route('login'));

    // 2. Admin user creation rejects password without symbol and accepts strong password
    $this->actingAs($this->admin)
        ->post(route('users.store'), [
            'name' => 'Weak Staff',
            'email' => 'weak.staff@dole-bukidnon.gov.ph',
            'role' => 'Viewer',
            'password' => 'NoSymbol123',
        ])->assertSessionHasErrors('password');

    $this->actingAs($this->admin)
        ->post(route('users.store'), [
            'name' => 'Strong Staff',
            'email' => 'strong.staff@dole-bukidnon.gov.ph',
            'role' => 'Viewer',
            'password' => 'Strong#2026',
        ])->assertRedirect(route('users.index'));

    // 3. Change password rejects password without symbol and accepts strong password
    $staff = User::where('email', 'strong.staff@dole-bukidnon.gov.ph')->firstOrFail();
    $this->actingAs($staff)
        ->post(route('password.update'), [
            'current_password' => 'Strong#2026',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertSessionHasErrors('password');

    $this->actingAs($staff)
        ->post(route('password.update'), [
            'current_password' => 'Strong#2026',
            'password' => 'Updated!2026',
            'password_confirmation' => 'Updated!2026',
        ])->assertRedirect(route('dashboard'));

    expect(Hash::check('Updated!2026', $staff->fresh()->password))->toBeTrue();

    // 4. Password reset rejects password without symbol
    $this->post(route('logout'));
    $token = Password::broker()->createToken($staff);

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $staff->email,
        'password' => 'ResetNoSymbol99',
        'password_confirmation' => 'ResetNoSymbol99',
    ])->assertSessionHasErrors('password');
});

test('year and project name filters work consistently across beneficiaries, archives, duplicates, reports, history, and projects', function () {
    $this->actingAs($this->admin);

    $project2025 = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Valencia Batch Alpha',
        'year' => 2025,
        'municipality' => 'Valencia City',
    ]);

    $project2026 = Project::factory()->create([
        'program_id' => $this->tupad->id,
        'name' => 'TUPAD Malaybalay Batch Beta',
        'year' => 2026,
        'municipality' => 'Malaybalay City',
    ]);

    $ben2025 = Beneficiary::create([
        'full_name' => 'CRUZ, ANTONIO RAMOS',
        'first_name' => 'ANTONIO',
        'last_name' => 'CRUZ',
        'date_of_birth' => '1988-02-10',
        'sex' => 'Male',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $ben2025->id,
        'program_id' => $this->tupad->id,
        'project_id' => $project2025->id,
        'availment_year' => 2025,
        'status' => 'approved',
    ]);

    $ben2026 = Beneficiary::create([
        'full_name' => 'SANTOS, BEATRIZ DIZON',
        'first_name' => 'BEATRIZ',
        'last_name' => 'SANTOS',
        'date_of_birth' => '1991-09-18',
        'sex' => 'Female',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $ben2026->id,
        'program_id' => $this->tupad->id,
        'project_id' => $project2026->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    $ben2026Dup = Beneficiary::create([
        'full_name' => 'SANTOS, BEATRIZ D.',
        'first_name' => 'BEATRIZ',
        'last_name' => 'SANTOS',
        'date_of_birth' => '1991-09-18',
        'sex' => 'Female',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $ben2026Dup->id,
        'program_id' => $this->tupad->id,
        'project_id' => $project2026->id,
        'availment_year' => 2026,
        'status' => 'pending',
    ]);

    DuplicateFlag::create([
        'beneficiary_id' => $ben2026Dup->id,
        'matched_beneficiary_id' => $ben2026->id,
        'match_score' => 95,
        'match_type' => 'high',
        'status' => 'pending',
    ]);

    // 1. Beneficiaries Masterlist: Year + Project filter together
    $this->get(route('beneficiaries.index', ['year' => 2025, 'project_id' => $project2025->id]))
        ->assertOk()
        ->assertSee('CRUZ, ANTONIO')
        ->assertDontSee('SANTOS, BEATRIZ');

    // 2. Duplicate Flags Console: Year + Project filter
    $this->get(route('duplicates.index', ['year' => 2026, 'project_id' => $project2026->id]))
        ->assertOk()
        ->assertSee('SANTOS, BEATRIZ D.');

    $this->get(route('duplicates.index', ['year' => 2025]))
        ->assertOk()
        ->assertDontSee('SANTOS, BEATRIZ D.');

    // 3. Report Generator / Exports: Year + Project filter
    $this->get(route('reports.index', ['year' => 2025, 'project_id' => $project2025->id]))
        ->assertOk()
        ->assertSee('CRUZ, ANTONIO')
        ->assertDontSee('SANTOS, BEATRIZ');

    // 4. Participation History: Year + Project filter
    $this->get(route('history.index', ['year' => 2026, 'project_id' => $project2026->id]))
        ->assertOk()
        ->assertSee('SANTOS, BEATRIZ')
        ->assertDontSee('CRUZ, ANTONIO');

    // 5. Projects Directory: Year filter
    $this->get(route('projects.index', ['year' => 2025]))
        ->assertOk()
        ->assertSee('TUPAD Valencia Batch Alpha')
        ->assertDontSee('TUPAD Malaybalay Batch Beta');

    // 6. Archives: Year + Project filter
    $ben2025->delete();
    $ben2026->delete();

    $this->get(route('beneficiaries.archived', ['year' => 2025, 'project_id' => $project2025->id]))
        ->assertOk()
        ->assertSee('CRUZ, ANTONIO')
        ->assertDontSee('SANTOS, BEATRIZ');
});

test('duplicate flags triage hides approved and rejected items from pending queue, records approved in resolved tab, and archives rejected duplicates', function () {
    $this->actingAs($this->admin);

    $master = Beneficiary::create([
        'full_name' => 'DELA CRUZ, PEDRO',
        'first_name' => 'PEDRO',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1986-04-20',
        'sex' => 'Male',
        'barangay' => 'Sumpong',
        'municipality' => 'Malaybalay City',
    ]);

    $approvedCandidate = Beneficiary::create([
        'full_name' => 'DELA CRUZ, PEDRO JR',
        'first_name' => 'PEDRO JR',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '2004-04-20',
        'sex' => 'Male',
        'barangay' => 'Sumpong',
        'municipality' => 'Malaybalay City',
    ]);

    $rejectedCandidate = Beneficiary::create([
        'full_name' => 'DELA CRUZ, PEDRO DUPLICATE',
        'first_name' => 'PEDRO DUPLICATE',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1986-04-20',
        'sex' => 'Male',
        'barangay' => 'Sumpong',
        'municipality' => 'Malaybalay City',
    ]);

    $approveFlag = DuplicateFlag::create([
        'beneficiary_id' => $approvedCandidate->id,
        'matched_beneficiary_id' => $master->id,
        'match_score' => 88,
        'match_type' => 'high',
        'status' => 'pending',
    ]);

    $rejectFlag = DuplicateFlag::create([
        'beneficiary_id' => $rejectedCandidate->id,
        'matched_beneficiary_id' => $master->id,
        'match_score' => 100,
        'match_type' => 'exact',
        'status' => 'pending',
    ]);

    // Both start in the default Pending Flags queue
    $this->get(route('duplicates.index'))
        ->assertOk()
        ->assertSee('DELA CRUZ, PEDRO JR')
        ->assertSee('DELA CRUZ, PEDRO DUPLICATE');

    // Approve first flag -> disappears from Pending queue, stays active in Beneficiaries, appears in Resolved tab
    $this->post(route('duplicates.resolve', $approveFlag), [
        'status' => 'resolved_not_duplicate',
        'remarks' => 'Verified father and son with distinct DOBs',
    ])->assertRedirect(route('duplicates.index'));

    // Reject second flag -> disappears from Pending queue, soft-deleted to Archives, appears in Rejected / Archived tab
    $this->post(route('duplicates.resolve', $rejectFlag), [
        'status' => 'resolved_duplicate',
        'remarks' => 'Confirmed exact duplicate entry',
    ])->assertRedirect(route('duplicates.index'));

    $this->flushSession();

    // Default Pending Flags tab now has 0 pending items and shows neither resolved nor rejected record
    $pendingResponse = $this->get(route('duplicates.index'));
    $pendingResponse->assertOk()
        ->assertDontSee('DELA CRUZ, PEDRO JR')
        ->assertDontSee('DELA CRUZ, PEDRO DUPLICATE');
    expect($pendingResponse->viewData('counts'))->toMatchArray([
        'all' => 0,
        'resolved' => 1,
        'removed' => 1,
    ]);

    // Resolved / Approved tab shows the approved record cleanly
    $this->get(route('duplicates.index', ['filter' => 'resolved']))
        ->assertOk()
        ->assertSee('DELA CRUZ, PEDRO JR')
        ->assertDontSee('DELA CRUZ, PEDRO DUPLICATE');

    // Rejected / Archived tab shows the rejected record cleanly
    $this->get(route('duplicates.index', ['filter' => 'removed']))
        ->assertOk()
        ->assertSee('DELA CRUZ, PEDRO DUPLICATE')
        ->assertDontSee('DELA CRUZ, PEDRO JR');

    // Approved beneficiary remains active in Beneficiaries Masterlist; rejected beneficiary is in Archives
    expect(Beneficiary::whereKey($approvedCandidate->id)->exists())->toBeTrue()
        ->and(Beneficiary::whereKey($rejectedCandidate->id)->exists())->toBeFalse()
        ->and(Beneficiary::onlyTrashed()->whereKey($rejectedCandidate->id)->exists())->toBeTrue();

    $this->get(route('beneficiaries.archived'))
        ->assertOk()
        ->assertSee('DELA CRUZ, PEDRO DUPLICATE');
});

test('creating a project requires core implementation details and conditional ACP partner name while keeping file upload optional', function () {
    $this->actingAs($this->admin);

    // Submitting minimal payload fails validation for all required project details
    $this->post(route('projects.store'), [
        'program_id' => $this->tupad->id,
        'name' => 'Incomplete Project',
    ])->assertSessionHasErrors([
        'implementation_type',
        'municipality',
        'target_beneficiaries',
        'year',
        'start_date',
        'end_date',
        'implementation_days',
    ]);

    // Selecting ACP / Co-Partner (LGU) requires acp_partner_name
    $this->post(route('projects.store'), [
        'program_id' => $this->tupad->id,
        'name' => 'ACP Missing Partner Project',
        'implementation_type' => 'ACP / Co-Partner (LGU)',
        'municipality' => 'Malaybalay City',
        'target_beneficiaries' => 100,
        'year' => 2026,
        'start_date' => '2026-07-01',
        'end_date' => '2026-07-10',
        'implementation_days' => 10,
    ])->assertSessionHasErrors('acp_partner_name');

    // Complete Direct Implementation payload succeeds without attaching a file
    $this->post(route('projects.store'), [
        'program_id' => $this->tupad->id,
        'name' => 'Complete Direct Project',
        'implementation_type' => 'Direct Implementation',
        'municipality' => 'Malaybalay City',
        'target_beneficiaries' => 150,
        'year' => 2026,
        'start_date' => '2026-07-01',
        'end_date' => '2026-07-10',
        'implementation_days' => 10,
    ])->assertRedirect();

    expect(Project::where('name', 'Complete Direct Project')->exists())->toBeTrue();
});

test('duplicate detection uses exact 10/20/20/20/10/20 weighted scoring and displays per-area breakdown in Duplicate Flags', function () {
    $this->actingAs($this->admin);
    $service = app(DuplicateDetectionService::class);

    $existing = Beneficiary::create([
        'full_name' => 'VILLANUEVA, ROBERTO CRUZ',
        'first_name' => 'ROBERTO',
        'middle_name' => 'CRUZ',
        'last_name' => 'VILLANUEVA',
        'date_of_birth' => '1989-07-12',
        'sex' => 'Male',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
        'government_id_number' => 'SSS-9988-7766',
    ]);

    // 1. All 6 areas match -> 10 + 20 + 20 + 20 + 10 + 20 = 100
    $fullMatch = $service->checkDuplicates([
        'first_name' => 'ROBERTO',
        'middle_name' => 'CRUZ',
        'last_name' => 'VILLANUEVA',
        'date_of_birth' => '1989-07-12',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
        'government_id_number' => 'SSS-9988-7766',
    ]);

    expect($fullMatch['has_duplicates'])->toBeTrue()
        ->and($fullMatch['max_score'])->toBe(100)
        ->and($fullMatch['is_exact'])->toBeTrue()
        ->and($fullMatch['top_match']['score_breakdown']['first_name']['points'])->toBe(10)
        ->and($fullMatch['top_match']['score_breakdown']['middle_name']['points'])->toBe(20)
        ->and($fullMatch['top_match']['score_breakdown']['last_name']['points'])->toBe(20)
        ->and($fullMatch['top_match']['score_breakdown']['dob']['points'])->toBe(20)
        ->and($fullMatch['top_match']['score_breakdown']['address']['points'])->toBe(10)
        ->and($fullMatch['top_match']['score_breakdown']['gov_id']['points'])->toBe(20);

    // 2. Without Gov ID -> 10 + 20 + 20 + 20 + 10 + 0 = 80
    $candidate = Beneficiary::create([
        'full_name' => 'VILLANUEVA, ROBERTO CRUZ',
        'first_name' => 'ROBERTO',
        'middle_name' => 'CRUZ',
        'last_name' => 'VILLANUEVA',
        'date_of_birth' => '1989-07-12',
        'sex' => 'Male',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
        'government_id_number' => 'SSS-0000-1111',
    ]);

    $noGovIdMatch = $service->checkDuplicates([
        'first_name' => 'ROBERTO',
        'middle_name' => 'CRUZ',
        'last_name' => 'VILLANUEVA',
        'date_of_birth' => '1989-07-12',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
        'government_id_number' => 'SSS-0000-1111',
    ], $candidate->id);

    expect($noGovIdMatch['has_duplicates'])->toBeTrue()
        ->and($noGovIdMatch['max_score'])->toBe(80)
        ->and($noGovIdMatch['top_match']['score_breakdown'])->not->toHaveKey('gov_id');

    $service->recordDuplicateFlags($candidate, $noGovIdMatch['flags'], 'pending');

    // 3. Duplicate Flags Console renders exact per-area points & totals cleanly
    $this->get(route('duplicates.index'))
        ->assertOk()
        ->assertSee('Weighted Scoring Rubric (Total: 100 Points)')
        ->assertSee('Scoring Breakdown by Field Area')
        ->assertSee('Total: 80 / 100 pts (80%)')
        ->assertSee('Core Identity Matched: 3 / 4')
        ->assertSee('High Probability Duplicate')
        ->assertSee('First Name')
        ->assertSee('10/10')
        ->assertSee('Middle Name')
        ->assertSee('20/20')
        ->assertSee('Last Name')
        ->assertSee('Birthdate (B-Day)')
        ->assertSee('Address')
        ->assertSee('Gov ID')
        ->assertSee('0/20')
        ->assertSee('Different');
});

test('full/half/zero scoring normalizes PCN Gov ID prefixes, scores 1-letter first-name typo as 95% High Probability Duplicate, distinguishes Not Provided vs Different, and ignores unrelated same-surname residents', function () {
    $this->actingAs($this->admin);
    $service = app(DuplicateDetectionService::class);

    // 1. Real-world TUPAD case: BARING, JANE NUÑEZ with PCN: prefix vs BARING, JUNE NUÑEZ without prefix
    $baringJane = Beneficiary::create([
        'full_name' => 'BARING, JANE NUÑEZ',
        'first_name' => 'JANE',
        'middle_name' => 'NUÑEZ',
        'last_name' => 'BARING',
        'date_of_birth' => '1991-03-14',
        'sex' => 'Female',
        'barangay' => 'Sumpong',
        'municipality' => 'Malaybalay City',
        'government_id_number' => 'PCN: 5247-0819-7149-6340',
    ]);

    $baringJuneResult = $service->checkDuplicates([
        'first_name' => 'JUNE',
        'middle_name' => 'NUÑEZ',
        'last_name' => 'BARING',
        'date_of_birth' => '1991-03-14',
        'barangay' => 'Sumpong',
        'municipality' => 'Malaybalay City',
        'government_id_number' => '5247-0819-7149-6340',
    ]);

    // Last (20) + Middle (20) + DOB (20) + Gov ID (20) + First Typo (5) + Address (10) = 95% (High Probability Duplicate)
    expect($baringJuneResult['has_duplicates'])->toBeTrue()
        ->and($baringJuneResult['max_score'])->toBe(95)
        ->and($baringJuneResult['top_match']['match_type'])->toBe('high')
        ->and($baringJuneResult['top_match']['score_breakdown']['gov_id']['points'])->toBe(20)
        ->and($baringJuneResult['top_match']['score_breakdown']['first_name']['points'])->toBe(5);

    // 2. Real-world false positive eliminated: same surname & barangay, different first/middle/DOB/ID
    Beneficiary::create([
        'full_name' => 'MONTENEGRO, MARK TAYKO',
        'first_name' => 'MARK',
        'middle_name' => 'TAYKO',
        'last_name' => 'MONTENEGRO',
        'date_of_birth' => '1999-05-12',
        'sex' => 'Male',
        'barangay' => 'Poblacion',
        'municipality' => 'Malaybalay City',
        'government_id_number' => '1111-2222-3333-4444',
    ]);

    $unrelatedRelative = $service->checkDuplicates([
        'first_name' => 'MARIA',
        'middle_name' => 'LEGASPI',
        'last_name' => 'MONTENEGRO',
        'date_of_birth' => '1978-09-21',
        'barangay' => 'Poblacion',
        'municipality' => 'Malaybalay City',
        'government_id_number' => '9999-8888-7777-6666',
    ]);

    expect($unrelatedRelative['has_duplicates'])->toBeFalse();

    // 3. Not Provided vs Different breakdown check when middle name is missing and Gov ID differs
    $missingMiddleCandidate = Beneficiary::create([
        'full_name' => 'BARING, JANE',
        'first_name' => 'JANE',
        'middle_name' => null,
        'last_name' => 'BARING',
        'date_of_birth' => '1991-03-14',
        'sex' => 'Female',
        'barangay' => 'Sumpong',
        'municipality' => 'Malaybalay City',
        'government_id_number' => '9999-0000-1111-2222',
    ]);

    $flag = DuplicateFlag::create([
        'beneficiary_id' => $missingMiddleCandidate->id,
        'matched_beneficiary_id' => $baringJane->id,
        'match_score' => 60,
        'match_type' => 'medium',
        'status' => 'pending',
        'matched_fields' => [
            'last_name' => 'Exact Last Name match (20/20 pts)',
            'dob' => 'Exact Birthdate match (20/20 pts)',
            'first_name' => 'Exact First Name match (10/10 pts)',
            'address' => 'Same Municipality & Barangay (10/10 pts)',
        ],
    ]);

    $breakdown = $flag->load(['beneficiary', 'matchedBeneficiary'])->getScoreBreakdown();

    expect($breakdown['middle_name']['status'])->toBe('missing')
        ->and($breakdown['middle_name']['reason'])->toContain('Not Provided')
        ->and($breakdown['gov_id']['status'])->toBe('different')
        ->and($breakdown['gov_id']['reason'])->toContain('Different')
        ->and($flag->getCoreFieldsMatchedCount())->toBe(2);

    $this->get(route('duplicates.index'))
        ->assertOk()
        ->assertSee('Core Identity Matched: 2 / 4')
        ->assertSee('Not Provided')
        ->assertSee('Different')
        ->assertSee('Possible Duplicate');

    // 4. Legacy per-field point strings are hidden from the Policy & Verification Alerts box,
    //    while genuine policy alerts (same_program) still appear, and re-scanning updates stale scores cleanly.
    $staleFlag = DuplicateFlag::create([
        'beneficiary_id' => $missingMiddleCandidate->id,
        'matched_beneficiary_id' => $baringJane->id,
        'match_score' => 75,
        'match_type' => 'medium',
        'status' => 'pending',
        'matched_fields' => [
            'name' => 'Exact name match (40 pts)',
            'contact_number' => 'Same Contact Number (15 pts)',
            'same_program' => 'SAME PROGRAM: Already availed TUPAD in 2027. Rule: Maximum once per year.',
        ],
    ]);
    $flag->delete();

    $this->get(route('duplicates.index'))
        ->assertOk()
        ->assertSee('Policy &amp; Verification Alerts:', false)
        ->assertSee('Core Identity Overlap (2/4)')
        ->assertSee('SAME PROGRAM: Already availed TUPAD in 2027. Rule: Maximum once per year.')
        ->assertSee('IDENTITY VERIFICATION NEEDED:')
        ->assertDontSee('<span>Exact name match (40 pts)</span>', false)
        ->assertDontSee('<span>Same Contact Number (15 pts)</span>', false);

    // Re-scanning updates stale pending flag downward from 75% to exact new 6-area score (60%)
    $service->scanBeneficiariesForDuplicates([$missingMiddleCandidate->id]);
    expect($staleFlag->fresh()->match_score)->toBe(60);
});
