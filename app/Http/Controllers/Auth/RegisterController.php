<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'employee_id' => ['nullable', 'string', 'max:100', 'unique:users,employee_id'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in(self::SELF_REGISTER_ROLES)],
            'password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()->symbols(), 'confirmed'],
        ]);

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

        return redirect()->route('login')
            ->with('status', "Account request submitted for {$user->email}. An administrator must approve your {$data['role']} access before you can sign in.");
    }
}
