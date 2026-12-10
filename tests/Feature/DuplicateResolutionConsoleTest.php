<?php

use App\Models\Beneficiary;
use App\Models\BeneficiaryProgram;
use App\Models\DuplicateFlag;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('email', 'admin@dole-bukidnon.gov.ph')->first();
    $this->tupad = Program::where('code', 'TUPAD')->first();
});

test('duplicate flags console loads successfully and displays flags', function () {
    $ben1 = Beneficiary::create([
        'full_name' => 'JOHN DARELL DELA CRUZ',
        'first_name' => 'JOHN DARELL',
        'last_name' => 'DELA CRUZ',
        'sex' => 'Male',
        'date_of_birth' => '1999-08-13',
        'civil_status' => 'Single',
        'contact_number' => '09171234567',
        'barangay' => 'Managok',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    $ben2 = Beneficiary::create([
        'full_name' => 'TOPE DELA CRUZ',
        'first_name' => 'TOPE',
        'last_name' => 'DELA CRUZ',
        'sex' => 'Male',
        'date_of_birth' => '2001-09-17',
        'civil_status' => 'Single',
        'contact_number' => '09177654321',
        'barangay' => 'Managok',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    $flag = DuplicateFlag::create([
        'beneficiary_id' => $ben1->id,
        'matched_beneficiary_id' => $ben2->id,
        'match_score' => 50,
        'match_type' => 'medium',
        'household_match_flag' => true,
        'matched_fields' => [
            'household_surname' => 'Same Surname: Dela Cruz in Barangay Managok',
        ],
        'status' => 'pending',
    ]);

    $response = $this->actingAs($this->admin)->get(route('duplicates.index'));

    $response->assertOk()
        ->assertSee('Duplicate Resolution Console')
        ->assertSee('JOHN DARELL')
        ->assertSee('TOPE')
        ->assertSee('House Number Verification')
        ->assertSee('50%');
});

test('validator can resolve a duplicate flag from the console', function () {
    $ben1 = Beneficiary::create([
        'full_name' => 'MARIA SANTOS',
        'first_name' => 'MARIA',
        'last_name' => 'SANTOS',
        'sex' => 'Female',
        'date_of_birth' => '1995-04-12',
        'civil_status' => 'Single',
        'contact_number' => '09171112233',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $ben2 = Beneficiary::create([
        'full_name' => 'MARIA SANTOS-CRUZ',
        'first_name' => 'MARIA',
        'last_name' => 'SANTOS-CRUZ',
        'sex' => 'Female',
        'date_of_birth' => '1995-04-12',
        'civil_status' => 'Married',
        'contact_number' => '09179998877',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $flag = DuplicateFlag::create([
        'beneficiary_id' => $ben1->id,
        'matched_beneficiary_id' => $ben2->id,
        'match_score' => 75,
        'match_type' => 'high',
        'household_match_flag' => false,
        'matched_fields' => ['first_name' => 'Exact Match', 'last_name' => 'Compound Match'],
        'status' => 'pending',
    ]);

    $response = $this->actingAs($this->admin)->post(route('duplicates.resolve', $flag), [
        'status' => 'resolved_not_duplicate',
        'remarks' => 'Verified distinct individuals via government IDs and Barangay Clearance',
    ]);

    $response->assertRedirect(route('duplicates.index'))
        ->assertSessionHas('success');

    $flag->refresh();
    expect($flag->status)->toBe('resolved_not_duplicate')
        ->and($flag->remarks)->toBe('Verified distinct individuals via government IDs and Barangay Clearance')
        ->and($flag->reviewed_by)->toBe($this->admin->id);
});

test('applicant with duplicate or same-year warning can be saved directly to duplicate console for review', function () {
    // Existing beneficiary enrolled in TUPAD 2026
    $existing = Beneficiary::create([
        'full_name' => 'VERGARA, TOFF BARON',
        'first_name' => 'TOFF BARON',
        'last_name' => 'VERGARA',
        'sex' => 'Male',
        'date_of_birth' => '2004-10-13',
        'civil_status' => 'Single',
        'contact_number' => '09171112233',
        'address' => 'Purok 3',
        'barangay' => 'Camp 1',
        'municipality' => 'Maramag',
    ]);

    BeneficiaryProgram::create([
        'beneficiary_id' => $existing->id,
        'program_id' => $this->tupad->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    // Submitting a new applicant (sibling / separate home) with log_for_review = 1
    $response = $this->actingAs($this->admin)->postJson(route('beneficiaries.store'), [
        'first_name' => 'TOFF BARON',
        'last_name' => 'VERGARA',
        'sex' => 'Male',
        'date_of_birth' => '2004-10-13',
        'civil_status' => 'Single',
        'contact_number' => '09179998877',
        'address' => 'Purok 5',
        'barangay' => 'Camp 1',
        'municipality' => 'Maramag',
        'program_code' => 'TUPAD',
        'availment_year' => 2026,
        'log_for_review' => 1,
    ]);

    $response->assertStatus(201)
        ->assertJson([
            'success' => true,
            'redirect_url' => route('duplicates.index'),
        ]);

    // Verify record and duplicate flag created in DB
    $newBen = Beneficiary::where('address', 'Purok 5')->first();
    expect($newBen)->not->toBeNull();

    $flag = DuplicateFlag::where('beneficiary_id', $newBen->id)->first();
    expect($flag)->not->toBeNull()
        ->and($flag->status)->toBe('pending')
        ->and($flag->matched_beneficiary_id)->toBe($existing->id)
        ->and($flag->matched_fields)->toHaveKey('purok_insight');
});

test('validator can reject a duplicate or same-household flag from the console', function () {
    $ben1 = Beneficiary::create([
        'full_name' => 'PEDRO SANTOS',
        'first_name' => 'PEDRO',
        'last_name' => 'SANTOS',
        'sex' => 'Male',
        'date_of_birth' => '1989-02-19',
        'civil_status' => 'Single',
        'contact_number' => '09171234567',
        'address' => 'Zone 1',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
    ]);

    $bp = BeneficiaryProgram::create([
        'beneficiary_id' => $ben1->id,
        'program_id' => $this->tupad->id,
        'availment_year' => 2026,
        'status' => 'pending',
    ]);

    $ben2 = Beneficiary::create([
        'full_name' => 'MARIA SANTOS',
        'first_name' => 'MARIA',
        'last_name' => 'SANTOS',
        'sex' => 'Female',
        'date_of_birth' => '1999-01-19',
        'civil_status' => 'Single',
        'contact_number' => '09177654321',
        'address' => 'Zone 1',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
    ]);

    $flag = DuplicateFlag::create([
        'beneficiary_id' => $ben1->id,
        'matched_beneficiary_id' => $ben2->id,
        'match_score' => 65,
        'match_type' => 'medium',
        'household_match_flag' => true,
        'matched_fields' => [
            'household_surname' => 'Same Surname: Santos in Barangay Casisang',
            'household_address' => 'Identical Address: Zone 1',
        ],
        'status' => 'pending',
    ]);

    $response = $this->actingAs($this->admin)->post(route('duplicates.resolve', $flag), [
        'status' => 'resolved_duplicate',
        'remarks' => 'Confirmed same physical household living at Zone 1 — TUPAD 1-beneficiary-per-household policy applied',
    ]);

    $response->assertRedirect(route('duplicates.index'))
        ->assertSessionHas('success');

    $flag->refresh();
    expect($flag->status)->toBe('resolved_duplicate')
        ->and($flag->remarks)->toContain('Confirmed same physical household')
        ->and($flag->reviewed_by)->toBe($this->admin->id);

    // Pedro (the duplicate) is completely removed from database
    expect(Beneficiary::find($ben1->id))->toBeNull();

    // Maria (the first/original beneficiary) remains registered and intact
    expect(Beneficiary::find($ben2->id))->not->toBeNull()
        ->and(Beneficiary::find($ben2->id)->full_name)->toBe('MARIA SANTOS');
});

test('validator can bulk resolve selected pending duplicate flags at once', function () {
    $tupad = Program::where('code', 'TUPAD')->first();

    $master = Beneficiary::create([
        'full_name' => 'SINAHON, MARVIN',
        'first_name' => 'MARVIN',
        'last_name' => 'SINAHON',
        'sex' => 'Male',
        'date_of_birth' => '1991-05-04',
        'barangay' => 'Mt. Nebo',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $cand1 = Beneficiary::create([
        'full_name' => 'SINAHON, RAYMOND',
        'first_name' => 'RAYMOND',
        'last_name' => 'SINAHON',
        'sex' => 'Male',
        'date_of_birth' => '2002-02-26',
        'barangay' => 'Mt. Nebo',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $cand2 = Beneficiary::create([
        'full_name' => 'SINAHON, MILAGROS',
        'first_name' => 'MILAGROS',
        'last_name' => 'SINAHON',
        'sex' => 'Female',
        'date_of_birth' => '1976-01-03',
        'barangay' => 'Mt. Nebo',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $bp1 = BeneficiaryProgram::create(['beneficiary_id' => $cand1->id, 'program_id' => $tupad->id, 'availment_year' => 2026, 'status' => 'pending']);
    $bp2 = BeneficiaryProgram::create(['beneficiary_id' => $cand2->id, 'program_id' => $tupad->id, 'availment_year' => 2026, 'status' => 'pending']);

    $flag1 = DuplicateFlag::create(['beneficiary_id' => $cand1->id, 'matched_beneficiary_id' => $master->id, 'match_score' => 65, 'match_type' => 'low', 'household_match_flag' => true, 'status' => 'pending']);
    $flag2 = DuplicateFlag::create(['beneficiary_id' => $cand2->id, 'matched_beneficiary_id' => $master->id, 'match_score' => 65, 'match_type' => 'low', 'household_match_flag' => true, 'status' => 'pending']);

    $response = $this->actingAs($this->admin)->post(route('duplicates.bulk-resolve'), [
        'flag_ids' => [$flag1->id, $flag2->id],
        'status' => 'resolved_not_duplicate',
        'remarks' => 'Verified distinct households in Brgy. Mt. Nebo',
    ]);

    $response->assertRedirect(route('duplicates.index'))
        ->assertSessionHas('success');

    expect($flag1->fresh()->status)->toBe('resolved_not_duplicate')
        ->and($flag2->fresh()->status)->toBe('resolved_not_duplicate')
        ->and($bp1->fresh()->status)->toBe('approved')
        ->and($bp2->fresh()->status)->toBe('approved');
});

test('validator can bulk resolve all matching low-risk flags across pages without touching 100% exact flags', function () {
    $master = Beneficiary::create([
        'full_name' => 'DELA CRUZ, JUAN',
        'first_name' => 'JUAN',
        'last_name' => 'DELA CRUZ',
        'sex' => 'Male',
        'date_of_birth' => '1990-01-01',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $lowCand = Beneficiary::create([
        'full_name' => 'DELA CRUZ, MARIA',
        'first_name' => 'MARIA',
        'last_name' => 'DELA CRUZ',
        'sex' => 'Female',
        'date_of_birth' => '1995-05-05',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $exactCand = Beneficiary::create([
        'full_name' => 'DELA CRUZ, JUAN',
        'first_name' => 'JUAN',
        'last_name' => 'DELA CRUZ',
        'sex' => 'Male',
        'date_of_birth' => '1990-01-01',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $lowFlag = DuplicateFlag::create(['beneficiary_id' => $lowCand->id, 'matched_beneficiary_id' => $master->id, 'match_score' => 65, 'match_type' => 'low', 'status' => 'pending']);
    $exactFlag = DuplicateFlag::create(['beneficiary_id' => $exactCand->id, 'matched_beneficiary_id' => $master->id, 'match_score' => 100, 'match_type' => 'exact', 'status' => 'pending']);

    $response = $this->actingAs($this->admin)->post(route('duplicates.bulk-resolve'), [
        'select_all_matching' => 1,
        'confirm_bulk' => 1,
        'risk_level' => 'low',
        'status' => 'resolved_not_duplicate',
        'remarks' => 'Bulk cleared low-risk <70% flags after barangay verification',
    ]);

    $response->assertRedirect(route('duplicates.index', ['risk_level' => 'low']))
        ->assertSessionHas('success');

    expect($lowFlag->fresh()->status)->toBe('resolved_not_duplicate')
        ->and($exactFlag->fresh()->status)->toBe('pending');
});

test('bulk preview endpoint returns affected beneficiary names scoped to selected risk band', function () {
    $master = Beneficiary::create([
        'full_name' => 'MAGBANUA, ROBERTO',
        'first_name' => 'ROBERTO',
        'last_name' => 'MAGBANUA',
        'sex' => 'Male',
        'date_of_birth' => '1988-03-14',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $exactCand = Beneficiary::create([
        'full_name' => 'MAGBANUA, ROBERTO',
        'first_name' => 'ROBERTO',
        'last_name' => 'MAGBANUA',
        'sex' => 'Male',
        'date_of_birth' => '1988-03-14',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $lowCand = Beneficiary::create([
        'full_name' => 'MAGBANUA, ELENA',
        'first_name' => 'ELENA',
        'last_name' => 'MAGBANUA',
        'sex' => 'Female',
        'date_of_birth' => '1992-05-01',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    DuplicateFlag::create(['beneficiary_id' => $exactCand->id, 'matched_beneficiary_id' => $master->id, 'match_score' => 100, 'match_type' => 'exact', 'status' => 'pending']);
    DuplicateFlag::create(['beneficiary_id' => $lowCand->id, 'matched_beneficiary_id' => $master->id, 'match_score' => 65, 'match_type' => 'low', 'status' => 'pending']);

    $response = $this->actingAs($this->admin)->getJson(route('duplicates.bulk-preview', [
        'select_all_matching' => 1,
        'risk_level' => 'exact',
    ]));

    $response->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('items.0.candidate', 'MAGBANUA, ROBERTO')
        ->assertJsonPath('items.0.score', 100);
});

test('archiving a single beneficiary hides its duplicate flag, restoring brings it back, and permanent delete removes it', function () {
    $master = Beneficiary::create([
        'full_name' => 'DELA TORRE, CARLOS',
        'first_name' => 'CARLOS',
        'last_name' => 'DELA TORRE',
        'sex' => 'Male',
        'date_of_birth' => '1990-01-10',
        'barangay' => 'Poblacion',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    $candidate = Beneficiary::create([
        'full_name' => 'DELA TORRE, CARLOS',
        'first_name' => 'CARLOS',
        'last_name' => 'DELA TORRE',
        'sex' => 'Male',
        'date_of_birth' => '1990-01-10',
        'barangay' => 'Poblacion',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    DuplicateFlag::create([
        'beneficiary_id' => $candidate->id,
        'matched_beneficiary_id' => $master->id,
        'match_score' => 100,
        'match_type' => 'exact',
        'status' => 'pending',
    ]);

    // 1. Archive (soft-delete): hidden immediately from Duplicate Flags console
    $this->actingAs($this->admin)
        ->delete(route('beneficiaries.destroy', $candidate))
        ->assertRedirect(route('beneficiaries.index'));

    expect(DuplicateFlag::activeRecords()->count())->toBe(0)
        ->and(DuplicateFlag::count())->toBe(1);

    // Clear the archive redirect flash banner so we assert strictly on Duplicate Flags content
    $this->flushSession();

    $this->actingAs($this->admin)
        ->get(route('duplicates.index'))
        ->assertOk()
        ->assertDontSee('DELA TORRE, CARLOS')
        ->assertViewHas('counts', [
            'all' => 0,
            'first_name' => 0,
            'surname' => 0,
            'address' => 0,
            'resolved' => 0,
            'removed' => 0,
        ]);

    // 2. Restore from Archives: duplicate flag reappears automatically
    $this->actingAs($this->admin)
        ->post(route('beneficiaries.restore', $candidate->id))
        ->assertRedirect(route('beneficiaries.archived'));

    expect(DuplicateFlag::activeRecords()->count())->toBe(1);

    $this->flushSession();

    $this->actingAs($this->admin)
        ->get(route('duplicates.index'))
        ->assertOk()
        ->assertSee('DELA TORRE, CARLOS');

    // 3. Archive again and permanently delete: flag row is removed from DB
    $candidate->delete();

    $this->actingAs($this->admin)
        ->delete(route('beneficiaries.force-delete', $candidate->id))
        ->assertRedirect(route('beneficiaries.archived'));

    expect(DuplicateFlag::count())->toBe(0);
});

test('clearing all beneficiaries hides all duplicate flags immediately and purging archives deletes them permanently', function () {
    $master = Beneficiary::create([
        'full_name' => 'REYES, ALBERTO',
        'first_name' => 'ALBERTO',
        'last_name' => 'REYES',
        'sex' => 'Male',
        'date_of_birth' => '1987-06-15',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    $pendingCand = Beneficiary::create([
        'full_name' => 'REYES, ALBERTO JR',
        'first_name' => 'ALBERTO JR',
        'last_name' => 'REYES',
        'sex' => 'Male',
        'date_of_birth' => '1987-06-15',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    $rejectedCand = Beneficiary::create([
        'full_name' => 'REYES, ALBERTO DUPLICATE',
        'first_name' => 'ALBERTO DUPLICATE',
        'last_name' => 'REYES',
        'sex' => 'Male',
        'date_of_birth' => '1987-06-15',
        'barangay' => 'Casisang',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    DuplicateFlag::create([
        'beneficiary_id' => $pendingCand->id,
        'matched_beneficiary_id' => $master->id,
        'match_score' => 90,
        'match_type' => 'high',
        'status' => 'pending',
    ]);

    $rejectedFlag = DuplicateFlag::create([
        'beneficiary_id' => $rejectedCand->id,
        'matched_beneficiary_id' => $master->id,
        'match_score' => 100,
        'match_type' => 'exact',
        'status' => 'pending',
    ]);

    // Validator rejects one duplicate (which keeps a resolved_duplicate flag while master is active)
    $this->actingAs($this->admin)->post(route('duplicates.resolve', $rejectedFlag), [
        'status' => 'resolved_duplicate',
        'remarks' => 'Confirmed duplicate applicant',
    ])->assertRedirect(route('duplicates.index'));

    expect(DuplicateFlag::activeRecords()->count())->toBe(2);

    // Clear all active beneficiaries via bulk delete all matching
    $this->actingAs($this->admin)
        ->post(route('beneficiaries.bulk-delete'), [
            'delete_all_matching' => 1,
        ])
        ->assertRedirect(route('beneficiaries.index'));

    expect(Beneficiary::count())->toBe(0)
        ->and(DuplicateFlag::activeRecords()->count())->toBe(0);

    $this->flushSession();

    $response = $this->actingAs($this->admin)->get(route('duplicates.index'));
    $response->assertOk()
        ->assertDontSee('REYES, ALBERTO')
        ->assertDontSee('REYES, ALBERTO JR')
        ->assertDontSee('REYES, ALBERTO DUPLICATE')
        ->assertViewHas('counts', [
            'all' => 0,
            'first_name' => 0,
            'surname' => 0,
            'address' => 0,
            'resolved' => 0,
            'removed' => 0,
        ])
        ->assertViewHas('pendingMatchingCount', 0);

    // Permanently purge all archived beneficiaries: physically wipes all duplicate_flags rows
    $this->actingAs($this->admin)
        ->post(route('beneficiaries.bulk-force-delete'), [
            'delete_all_matching' => 1,
        ])
        ->assertRedirect(route('beneficiaries.archived'));

    expect(Beneficiary::withTrashed()->count())->toBe(0)
        ->and(DuplicateFlag::count())->toBe(0);
});

test('bulk archiving selected beneficiaries hides only their duplicate flags and keeps others visible', function () {
    $masterA = Beneficiary::create([
        'full_name' => 'SANTOS, ELENA',
        'first_name' => 'ELENA',
        'last_name' => 'SANTOS',
        'sex' => 'Female',
        'date_of_birth' => '1991-02-11',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $candA = Beneficiary::create([
        'full_name' => 'SANTOS, ELENA M',
        'first_name' => 'ELENA M',
        'last_name' => 'SANTOS',
        'sex' => 'Female',
        'date_of_birth' => '1991-02-11',
        'barangay' => 'Poblacion',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $masterB = Beneficiary::create([
        'full_name' => 'BAUTISTA, MARCO',
        'first_name' => 'MARCO',
        'last_name' => 'BAUTISTA',
        'sex' => 'Male',
        'date_of_birth' => '1985-09-20',
        'barangay' => 'Bagontaas',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    $candB = Beneficiary::create([
        'full_name' => 'BAUTISTA, MARCO A',
        'first_name' => 'MARCO A',
        'last_name' => 'BAUTISTA',
        'sex' => 'Male',
        'date_of_birth' => '1985-09-20',
        'barangay' => 'Bagontaas',
        'municipality' => 'Valencia City',
        'province' => 'Bukidnon',
    ]);

    DuplicateFlag::create([
        'beneficiary_id' => $candA->id,
        'matched_beneficiary_id' => $masterA->id,
        'match_score' => 95,
        'match_type' => 'high',
        'status' => 'pending',
    ]);

    $flagB = DuplicateFlag::create([
        'beneficiary_id' => $candB->id,
        'matched_beneficiary_id' => $masterB->id,
        'match_score' => 95,
        'match_type' => 'high',
        'status' => 'pending',
    ]);

    $this->actingAs($this->admin)
        ->post(route('beneficiaries.bulk-delete'), [
            'ids' => [$candA->id],
        ])
        ->assertRedirect(route('beneficiaries.index'));

    expect(DuplicateFlag::activeRecords()->count())->toBe(1)
        ->and(DuplicateFlag::activeRecords()->first()->id)->toBe($flagB->id);

    $this->flushSession();

    $this->actingAs($this->admin)
        ->get(route('duplicates.index'))
        ->assertOk()
        ->assertDontSee('SANTOS, ELENA')
        ->assertSee('BAUTISTA, MARCO');
});

test('restoring archived beneficiaries automatically detects and flags 100% duplicates against active records', function () {
    $original = Beneficiary::create([
        'full_name' => 'SIACOR, ARMANDO CASSILAC',
        'first_name' => 'ARMANDO',
        'middle_name' => 'CASSILAC',
        'last_name' => 'SIACOR',
        'sex' => 'Male',
        'date_of_birth' => '1985-01-15',
        'government_id_number' => '3157-3972-4864-6023',
        'barangay' => 'BARANGAY 11',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $original->id,
        'program_id' => $this->tupad->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    // Archive original record
    $original->delete();

    // Add identical record while original is archived
    $reimported = Beneficiary::create([
        'full_name' => 'SIACOR, ARMANDO CASSILAC',
        'first_name' => 'ARMANDO',
        'middle_name' => 'CASSILAC',
        'last_name' => 'SIACOR',
        'sex' => 'Male',
        'date_of_birth' => '1985-01-15',
        'government_id_number' => '3157-3972-4864-6023',
        'barangay' => 'BARANGAY 11',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);
    BeneficiaryProgram::create([
        'beneficiary_id' => $reimported->id,
        'program_id' => $this->tupad->id,
        'availment_year' => 2026,
        'status' => 'approved',
    ]);

    expect(DuplicateFlag::count())->toBe(0);

    // Restoring archived beneficiary automatically triggers duplicate detection and creates 100% flag
    $this->actingAs($this->admin)
        ->post(route('beneficiaries.restore', $original->id))
        ->assertRedirect(route('beneficiaries.archived'));

    $flag = DuplicateFlag::activeRecords()->first();
    expect($flag)->not->toBeNull()
        ->and((int) $flag->match_score)->toBe(100)
        ->and($flag->match_type)->toBe('exact')
        ->and(DuplicateFlag::activeRecords()->count())->toBe(1);
});

test('manual duplicate scan flags unflagged 100% duplicates without creating mirror pairs or reopening resolved flags', function () {
    $b1 = Beneficiary::create([
        'full_name' => 'MENDOZA, ELENA RAMOS',
        'first_name' => 'ELENA',
        'middle_name' => 'RAMOS',
        'last_name' => 'MENDOZA',
        'sex' => 'Female',
        'date_of_birth' => '1991-05-14',
        'government_id_number' => '1111-2222-3333',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);
    $b2 = Beneficiary::create([
        'full_name' => 'MENDOZA, ELENA RAMOS',
        'first_name' => 'ELENA',
        'middle_name' => 'RAMOS',
        'last_name' => 'MENDOZA',
        'sex' => 'Female',
        'date_of_birth' => '1991-05-14',
        'government_id_number' => '1111-2222-3333',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);
    BeneficiaryProgram::create(['beneficiary_id' => $b1->id, 'program_id' => $this->tupad->id, 'availment_year' => 2026, 'status' => 'approved']);
    BeneficiaryProgram::create(['beneficiary_id' => $b2->id, 'program_id' => $this->tupad->id, 'availment_year' => 2026, 'status' => 'approved']);

    $this->actingAs($this->admin)
        ->get(route('duplicates.index'))
        ->assertOk()
        ->assertSee('Scan for Duplicates');

    $this->actingAs($this->admin)
        ->post(route('duplicates.scan'))
        ->assertRedirect(route('duplicates.index'))
        ->assertSessionHas('success');

    expect(DuplicateFlag::activeRecords()->count())->toBe(1)
        ->and((int) DuplicateFlag::activeRecords()->first()->match_score)->toBe(100);

    // Running scan a second time creates 0 additional mirror flags
    $this->actingAs($this->admin)
        ->post(route('duplicates.scan'))
        ->assertRedirect(route('duplicates.index'));

    expect(DuplicateFlag::activeRecords()->count())->toBe(1);

    // Resolving the flag and re-scanning does NOT re-open it
    DuplicateFlag::query()->update(['status' => 'resolved_not_duplicate']);
    $this->actingAs($this->admin)
        ->post(route('duplicates.scan'))
        ->assertRedirect(route('duplicates.index'));

    expect(DuplicateFlag::where('status', 'pending')->count())->toBe(0);
});
