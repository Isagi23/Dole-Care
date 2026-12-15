<?php

use App\Models\Beneficiary;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('email', 'admin@dole-bukidnon.gov.ph')->firstOrFail();
    RateLimiter::clear('login');
});

test('encoder and viewer can self-register for admin approval while admin role cannot be self-requested', function () {
    // Reject Admin self-registration
    $this->post(route('register.perform'), [
        'name' => 'Unauthorized Admin',
        'email' => 'fake.admin@dole-bukidnon.gov.ph',
        'role' => 'Admin',
        'password' => 'Secret@1234',
        'password_confirmation' => 'Secret@1234',
    ])->assertSessionHasErrors('role');

    expect(User::where('email', 'fake.admin@dole-bukidnon.gov.ph')->exists())->toBeFalse();

    // Encoder self-registration succeeds into pending state
    $this->post(route('register.perform'), [
        'name' => 'Elena Encoder',
        'email' => 'elena.encoder@dole-bukidnon.gov.ph',
        'employee_id' => 'BUK-2026-101',
        'role' => 'Encoder',
        'password' => 'Secret@1234',
        'password_confirmation' => 'Secret@1234',
    ])->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $pendingUser = User::where('email', 'elena.encoder@dole-bukidnon.gov.ph')->firstOrFail();
    expect($pendingUser->is_active)->toBeFalse()
        ->and($pendingUser->approval_status)->toBe(User::APPROVAL_PENDING)
        ->and($pendingUser->requested_role)->toBe('Encoder')
        ->and($pendingUser->roles)->toHaveCount(0);

    // Pending user cannot sign in before admin approval
    $this->followingRedirects()->post(route('login.perform'), [
        'email' => 'elena.encoder@dole-bukidnon.gov.ph',
        'password' => 'Secret@1234',
    ])->assertOk()
        ->assertSee('pending administrator approval');

    $this->assertGuest();
});

test('admin can approve or reject self-registered account requests', function () {
    $pendingEncoder = User::factory()->create([
        'name' => 'Carlos Applicant',
        'email' => 'carlos@dole-bukidnon.gov.ph',
        'password' => Hash::make('secret1234'),
        'is_active' => false,
        'approval_status' => User::APPROVAL_PENDING,
        'requested_role' => 'Encoder',
    ]);

    $pendingViewer = User::factory()->create([
        'name' => 'Rosa Declined',
        'email' => 'rosa@dole-bukidnon.gov.ph',
        'password' => Hash::make('secret1234'),
        'is_active' => false,
        'approval_status' => User::APPROVAL_PENDING,
        'requested_role' => 'Viewer',
    ]);

    // Admin sees both in Pending Account Requests panel
    $this->actingAs($this->admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertSee('Pending Account Requests')
        ->assertSee('Carlos Applicant')
        ->assertSee('Rosa Declined');

    // Approve Carlos as Encoder
    $this->actingAs($this->admin)
        ->post(route('users.approve', $pendingEncoder), ['role' => 'Encoder'])
        ->assertRedirect(route('users.index'));

    $pendingEncoder->refresh();
    expect($pendingEncoder->isApproved())->toBeTrue()
        ->and($pendingEncoder->is_active)->toBeTrue()
        ->and($pendingEncoder->hasRole('Encoder'))->toBeTrue();

    // Reject Rosa
    $this->actingAs($this->admin)
        ->post(route('users.reject', $pendingViewer), ['rejection_reason' => 'Unverified employee ID'])
        ->assertRedirect(route('users.index'));

    $pendingViewer->refresh();
    expect($pendingViewer->isRejected())->toBeTrue()
        ->and($pendingViewer->is_active)->toBeFalse()
        ->and($pendingViewer->rejection_reason)->toBe('Unverified employee ID');

    // Rejected accounts must not appear in the User Management staff table
    $indexResponse = $this->actingAs($this->admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertSee('Carlos Applicant')
        ->assertDontSee('rosa@dole-bukidnon.gov.ph');

    preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $indexResponse->getContent(), $tbodyMatch);
    expect($tbodyMatch[1] ?? '')->toContain('Carlos Applicant')
        ->and($tbodyMatch[1] ?? '')->not->toContain('Rosa Declined')
        ->and($tbodyMatch[1] ?? '')->not->toContain('rosa@dole-bukidnon.gov.ph');

    // Sign out admin, verify approved user can sign in and rejected user is blocked
    $this->post(route('logout'));

    $this->followingRedirects()->post(route('login.perform'), [
        'email' => 'rosa@dole-bukidnon.gov.ph',
        'password' => 'secret1234',
    ])->assertSee('declined by an administrator')
        ->assertSee('Unverified employee ID');
    $this->assertGuest();

    $this->post(route('login.perform'), [
        'email' => 'carlos@dole-bukidnon.gov.ph',
        'password' => 'secret1234',
    ])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($pendingEncoder);
});

test('user management hides admin accounts, removes reset password button/route, and revokes sessions immediately on deactivation', function () {
    expect(Route::has('users.reset-password'))->toBeFalse();

    $otherAdmin = User::factory()->create([
        'name' => 'Second Super Admin',
        'email' => 'second.admin@dole-bukidnon.gov.ph',
        'is_active' => true,
        'approval_status' => User::APPROVAL_APPROVED,
    ]);
    $otherAdmin->assignRole('Admin');

    $encoder = User::factory()->create([
        'name' => 'Marco Staff',
        'email' => 'marco.staff@dole-bukidnon.gov.ph',
        'is_active' => true,
        'approval_status' => User::APPROVAL_APPROVED,
    ]);
    $encoder->assignRole('Encoder');

    // Table shows Encoder, hides both Admin accounts, and has no Reset PW button
    $response = $this->actingAs($this->admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertSee('Marco Staff')
        ->assertSee('Deactivate')
        ->assertDontSee('Reset PW')
        ->assertDontSee('second.admin@dole-bukidnon.gov.ph')
        ->assertDontSee('Second Super Admin');

    preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $response->getContent(), $tbodyMatch);
    expect($tbodyMatch[1] ?? '')->toContain('Marco Staff')
        ->and($tbodyMatch[1] ?? '')->not->toContain('admin@dole-bukidnon.gov.ph')
        ->and($tbodyMatch[1] ?? '')->not->toContain('second.admin@dole-bukidnon.gov.ph');

    // Admin cannot deactivate another Admin or self
    $this->actingAs($this->admin)
        ->post(route('users.toggle-status', $otherAdmin))
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->post(route('users.toggle-status', $this->admin))
        ->assertForbidden();

    // Admin deactivates Encoder -> active session is immediately revoked on next request
    $this->actingAs($this->admin)
        ->post(route('users.toggle-status', $encoder))
        ->assertRedirect(route('users.index'));

    $encoder->refresh();
    expect($encoder->is_active)->toBeFalse();

    $this->actingAs($encoder)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('smtp forgot password sends single-use signed reset link and resets password cleanly without enumerating unknown emails', function () {
    Notification::fake();

    $encoder = User::factory()->create([
        'name' => 'Liza Resettable',
        'email' => 'liza.reset@dole-bukidnon.gov.ph',
        'password' => Hash::make('oldpassword123'),
        'is_active' => true,
        'approval_status' => User::APPROVAL_APPROVED,
        'must_reset_password' => true,
    ]);
    $encoder->assignRole('Encoder');

    // Unknown email gets generic response and no notification
    $this->post(route('password.email'), ['email' => 'nobody@dole-bukidnon.gov.ph'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status');

    Notification::assertNothingSent();

    // Active approved user receives signed reset link notification
    $this->post(route('password.email'), ['email' => $encoder->email])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status');

    $capturedToken = null;
    Notification::assertSentTo($encoder, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$capturedToken): bool {
        $capturedToken = $notification->token;

        return strlen($notification->token) >= 32;
    });

    expect($capturedToken)->not->toBeNull();

    // Visit reset page and submit new password
    $this->get(route('password.reset', ['token' => $capturedToken, 'email' => $encoder->email]))
        ->assertOk()
        ->assertSee('Set New Password');

    $this->post(route('password.store'), [
        'token' => $capturedToken,
        'email' => $encoder->email,
        'password' => 'NewSecure@99',
        'password_confirmation' => 'NewSecure@99',
    ])->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $encoder->refresh();
    expect(Hash::check('NewSecure@99', $encoder->password))->toBeTrue()
        ->and($encoder->must_reset_password)->toBeFalse();

    // Token is single-use: re-submitting fails
    $this->post(route('password.store'), [
        'token' => $capturedToken,
        'email' => $encoder->email,
        'password' => 'AnotherPass@99',
        'password_confirmation' => 'AnotherPass@99',
    ])->assertSessionHasErrors('email');
});

test('rate limiters throttle repeated login, registration, and forgot-password requests', function () {
    // 5 login attempts allowed per minute; 6th is rate-limited
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login.perform'), [
            'email' => 'ratelimit-user@dole-bukidnon.gov.ph',
            'password' => 'wrongpass',
        ])->assertRedirect(route('login'));
    }

    $this->followingRedirects()->post(route('login.perform'), [
        'email' => 'ratelimit-user@dole-bukidnon.gov.ph',
        'password' => 'wrongpass',
    ])->assertSee('Too many login attempts');

    // 3 forgot-password requests allowed per 15 min; 4th is rate-limited
    for ($i = 0; $i < 3; $i++) {
        $this->post(route('password.email'), [
            'email' => 'throttle-reset@dole-bukidnon.gov.ph',
        ])->assertRedirect(route('password.request'));
    }

    $this->followingRedirects()->post(route('password.email'), [
        'email' => 'throttle-reset@dole-bukidnon.gov.ph',
    ])->assertSee('Too many password reset requests');
});

test('viewer role is strictly read-only server-side and blocked from all beneficiary write routes, while security headers are present', function () {
    $viewer = User::factory()->create([
        'is_active' => true,
        'approval_status' => User::APPROVAL_APPROVED,
    ]);
    $viewer->assignRole('Viewer');

    $beneficiary = Beneficiary::create([
        'full_name' => 'DELA CRUZ, JUAN SANTOS',
        'first_name' => 'JUAN',
        'middle_name' => 'SANTOS',
        'last_name' => 'DELA CRUZ',
        'date_of_birth' => '1990-05-10',
        'sex' => 'Male',
        'barangay' => 'CASISANG',
        'municipality' => 'Malaybalay City',
    ]);

    // Viewer can read index & show, and receives HTTP security headers
    $this->actingAs($viewer)
        ->get(route('beneficiaries.index'))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

    $this->actingAs($viewer)->get(route('beneficiaries.show', $beneficiary))->assertOk();

    // Viewer is blocked (403) from all mutating routes
    $this->actingAs($viewer)->get(route('beneficiaries.create'))->assertForbidden();
    $this->actingAs($viewer)->get(route('beneficiaries.edit', $beneficiary))->assertForbidden();
    $this->actingAs($viewer)->delete(route('beneficiaries.destroy', $beneficiary))->assertForbidden();
    $this->actingAs($viewer)->post(route('beneficiaries.bulk-delete'), ['ids' => [$beneficiary->id]])->assertForbidden();
    $this->actingAs($viewer)->post(route('beneficiaries.merge'), [])->assertForbidden();
    $this->actingAs($viewer)->delete(route('beneficiaries.force-delete', $beneficiary->id))->assertForbidden();
    $this->actingAs($viewer)->post(route('beneficiaries.bulk-force-delete'), ['ids' => [$beneficiary->id]])->assertForbidden();
    $this->actingAs($viewer)->post(route('beneficiaries.availments.store', $beneficiary), [])->assertForbidden();

    // Record remains completely intact
    expect(Beneficiary::find($beneficiary->id))->not->toBeNull();
});
