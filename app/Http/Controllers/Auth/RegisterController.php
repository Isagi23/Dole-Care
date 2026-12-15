<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountRequestSubmittedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    /**
     * Roles that staff may self-request during account registration.
     *
     * @var list<string>
     */
    public const SELF_REGISTER_ROLES = ['Encoder', 'Viewer'];

    public function showRegistrationForm(): View
    {
        return view('auth.register', [
            'roles' => self::SELF_REGISTER_ROLES,
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'employee_id' => trim((string) $request->input('employee_id')) ?: null,
            'contact_number' => trim((string) $request->input('contact_number')) ?: null,
        ]);

        // Allow a previously rejected applicant to re-apply cleanly without colliding on unique email
        $rejectedExisting = User::where('email', $request->input('email'))
            ->where('approval_status', User::APPROVAL_REJECTED)
            ->first();

        $emailUniqueRule = $rejectedExisting
            ? Rule::unique('users', 'email')->ignore($rejectedExisting->id)
            : Rule::unique('users', 'email');

        $employeeIdUniqueRule = $rejectedExisting
            ? Rule::unique('users', 'employee_id')->ignore($rejectedExisting->id)
            : Rule::unique('users', 'employee_id');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', $emailUniqueRule],
            'employee_id' => ['nullable', 'string', 'max:100', $employeeIdUniqueRule],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in(self::SELF_REGISTER_ROLES)],
            'password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()->symbols(), 'confirmed'],
        ]);

        if ($rejectedExisting) {
            $rejectedExisting->update([
                'name' => trim($data['name']),
                'employee_id' => $data['employee_id'],
                'contact_number' => $data['contact_number'],
                'password' => Hash::make($data['password']),
                'is_active' => false,
                'approval_status' => User::APPROVAL_PENDING,
                'requested_role' => $data['role'],
                'approved_by' => null,
                'approved_at' => null,
                'rejection_reason' => null,
                'must_reset_password' => false,
            ]);
            $user = $rejectedExisting->fresh();

            AuditLog::log([
                'action' => 'account_reapplied',
                'model_type' => User::class,
                'model_id' => $user->id,
                'description' => "Previously rejected applicant {$user->name} ({$user->email}) re-submitted {$data['role']} account request",
            ]);
        } else {
            $user = User::create([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'employee_id' => $data['employee_id'],
                'contact_number' => $data['contact_number'],
                'password' => Hash::make($data['password']),
                'is_active' => false,
                'approval_status' => User::APPROVAL_PENDING,
                'requested_role' => $data['role'],
                'must_reset_password' => false,
            ]);

            AuditLog::log([
                'action' => 'account_request',
                'model_type' => User::class,
                'model_id' => $user->id,
                'description' => "New {$data['role']} account request submitted by {$user->name} ({$user->email})",
            ]);
        }

        // Offline-safe Admin email notification (never fails registration when running offline without SMTP)
        try {
            $admins = User::role('Admin')->where('is_active', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new AccountRequestSubmittedNotification($user));
            }
        } catch (\Throwable $e) {
            Log::warning('Admin account-request email notification skipped (offline or mail error)', [
                'applicant_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()->route('login')
            ->with('status', "Account request submitted for {$user->email}. An administrator must approve your {$data['role']} access before you can sign in.");
    }
}
