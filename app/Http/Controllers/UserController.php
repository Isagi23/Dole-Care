<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountRequestStatusNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public const ALLOWED_ROLES = ['Admin', 'Encoder', 'Viewer'];

    public const APPROVABLE_ROLES = ['Encoder', 'Viewer'];

    public function index(Request $request): View
    {
        $pendingUsers = User::where('approval_status', User::APPROVAL_PENDING)
            ->latest()
            ->get();

        // Base staff query (only approved non-Admin accounts; pending & rejected requests are excluded)
        $baseQuery = User::query()
            ->where('approval_status', User::APPROVAL_APPROVED)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Admin'))
            ->where('id', '!=', auth()->id());

        $statusCounts = [
            'all' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('is_active', true)->count(),
            'deactivated' => (clone $baseQuery)->where('is_active', false)->count(),
        ];

        $query = (clone $baseQuery)->with('roles');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%");
            });
        }

        $statusFilter = trim((string) $request->input('status', ''));
        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'deactivated') {
            $query->where('is_active', false);
        }

        $sortField = (string) $request->input('sort', 'created_at');
        $sortDir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $allowedSorts = ['employee_id', 'name', 'created_at', 'last_activity_at'];

        if (in_array($sortField, $allowedSorts, true)) {
            $query->orderBy($sortField, $sortDir);
        } else {
            $query->latest();
        }

        $users = $query
            ->paginate($this->resolvePerPage($request, 10))
            ->withQueryString();

        $roles = Role::whereIn('name', self::ALLOWED_ROLES)
            ->orderByRaw("CASE name WHEN 'Admin' THEN 1 WHEN 'Encoder' THEN 2 WHEN 'Viewer' THEN 3 ELSE 4 END")
            ->get();

        return view('users.index', compact('users', 'pendingUsers', 'roles', 'statusCounts', 'statusFilter'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'employee_id' => ['nullable', 'string', 'unique:users,employee_id'],
            'contact_number' => ['nullable', 'string'],
            'role' => ['required', Rule::in(self::ALLOWED_ROLES), 'exists:roles,name'],
            'password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()->symbols()],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => mb_strtolower(trim($data['email'])),
            'employee_id' => $data['employee_id'] ?? null,
            'contact_number' => $data['contact_number'] ?? null,
            'password' => Hash::make($data['password']),
            'is_active' => true,
            'approval_status' => User::APPROVAL_APPROVED,
            'requested_role' => $data['role'],
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'must_reset_password' => true,
        ]);

        $user->assignRole($data['role']);

        AuditLog::log([
            'action' => 'create',
            'model_type' => User::class,
            'model_id' => $user->id,
            'description' => "Created user {$user->name} with role {$data['role']}",
        ]);

        return redirect()->route('users.index')->with('success', "User {$user->name} created successfully.");
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        if ($user->hasRole('Admin') || $user->id === auth()->id()) {
            abort(403, 'Administrator accounts cannot be modified from this action.');
        }

        if (! $user->isPendingApproval()) {
            return redirect()->route('users.index')->with('warning', "Account request for {$user->name} has already been processed.");
        }

        $fallbackRole = in_array($user->requested_role, self::APPROVABLE_ROLES, true)
            ? $user->requested_role
            : 'Viewer';

        $data = $request->validate([
            'role' => ['nullable', Rule::in(self::APPROVABLE_ROLES), 'exists:roles,name'],
        ]);

        $assignedRole = $data['role'] ?? $fallbackRole;

        $user->update([
            'approval_status' => User::APPROVAL_APPROVED,
            'is_active' => true,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        $user->syncRoles([$assignedRole]);

        AuditLog::log([
            'action' => 'account_approved',
            'model_type' => User::class,
            'model_id' => $user->id,
            'description' => "Approved account request for {$user->name} ({$user->email}) as {$assignedRole}",
        ]);

        try {
            $user->notify(new AccountRequestStatusNotification(true, $assignedRole));
        } catch (\Throwable $e) {
            Log::warning('Account approval email notification skipped (offline or mail error)', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()->route('users.index')
            ->with('success', "Approved {$user->name} as {$assignedRole}. They can now sign in.");
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        if ($user->hasRole('Admin') || $user->id === auth()->id()) {
            abort(403, 'Administrator accounts cannot be modified from this action.');
        }

        if (! $user->isPendingApproval()) {
            return redirect()->route('users.index')->with('warning', "Account request for {$user->name} has already been processed.");
        }

        $data = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = trim((string) ($data['rejection_reason'] ?? '')) ?: null;

        $user->update([
            'approval_status' => User::APPROVAL_REJECTED,
            'is_active' => false,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'rejection_reason' => $reason,
        ]);

        $user->syncRoles([]);
        $this->terminateUserSessions($user);

        AuditLog::log([
            'action' => 'account_rejected',
            'model_type' => User::class,
            'model_id' => $user->id,
            'description' => "Declined account request for {$user->name} ({$user->email})".($reason ? " — Reason: {$reason}" : ''),
        ]);

        try {
            $user->notify(new AccountRequestStatusNotification(false, null, $reason));
        } catch (\Throwable $e) {
            Log::warning('Account rejection email notification skipped (offline or mail error)', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()->route('users.index')
            ->with('success', "Account request for {$user->name} has been rejected.");
    }

    public function toggleStatus(User $user): RedirectResponse
    {
        if ($user->hasRole('Admin') || $user->id === auth()->id()) {
            abort(403, 'Administrator accounts cannot be deactivated here.');
        }

        if (! $user->isApproved()) {
            abort(403, 'Only approved user accounts can be activated or deactivated.');
        }

        $user->update(['is_active' => ! $user->is_active]);
        $status = $user->is_active ? 'activated' : 'deactivated';

        if (! $user->is_active) {
            $this->terminateUserSessions($user);
        }

        AuditLog::log([
            'action' => 'update',
            'model_type' => User::class,
            'model_id' => $user->id,
            'description' => "User {$user->name} was {$status}",
        ]);

        return redirect()->route('users.index')->with('success', "User {$user->name} has been {$status}.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        if ($user->hasRole('Admin') || $user->id === auth()->id()) {
            abort(403, 'Administrator accounts cannot be modified from this page.');
        }

        if (! $user->isApproved()) {
            abort(403, 'Only approved staff accounts can be edited.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'employee_id' => ['nullable', 'string', 'max:100', Rule::unique('users', 'employee_id')->ignore($user->id)],
            'role' => ['required', Rule::in(self::APPROVABLE_ROLES), 'exists:roles,name'],
        ]);

        $previousRole = $user->roles->first()?->name ?? 'None';

        $user->update([
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'employee_id' => trim((string) ($data['employee_id'] ?? '')) ?: null,
            'requested_role' => $data['role'],
        ]);

        $user->syncRoles([$data['role']]);

        AuditLog::log([
            'action' => 'update',
            'model_type' => User::class,
            'model_id' => $user->id,
            'description' => "Updated staff account {$user->name} ({$user->email}) — Role: {$previousRole} -> {$data['role']}",
        ]);

        return redirect()->route('users.index')
            ->with('success', "Updated staff account for {$user->name} ({$data['role']}).");
    }

    /**
     * Generate a single-use, 15-minute offline recovery code for an approved staff member.
     * Works without internet/SMTP so staff can safely reset their own password in offline LAN setups.
     */
    public function generateRecoveryCode(User $user): RedirectResponse
    {
        if ($user->hasRole('Admin') || $user->id === auth()->id()) {
            abort(403, 'Administrator accounts cannot have recovery codes generated here.');
        }

        if (! $user->isApproved() || ! $user->is_active) {
            return redirect()->route('users.index')
                ->with('warning', 'Recovery codes can only be issued for approved, active staff accounts.');
        }

        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $raw = '';
        for ($i = 0; $i < 8; $i++) {
            $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $formattedCode = substr($raw, 0, 4).'-'.substr($raw, 4, 4);
        $expiresAt = now()->addMinutes(15);

        $user->forceFill([
            'recovery_code_hash' => Hash::make($raw),
            'recovery_code_expires_at' => $expiresAt,
        ])->save();

        AuditLog::log([
            'action' => 'recovery_code_generated',
            'model_type' => User::class,
            'model_id' => $user->id,
            'description' => "Issued 15-minute offline recovery code for {$user->name} ({$user->email})",
        ]);

        return redirect()->route('users.index')
            ->with('generated_recovery_code', [
                'user_name' => $user->name,
                'email' => $user->email,
                'code' => $formattedCode,
                'expires_at' => $expiresAt->timezone(config('app.timezone'))->format('h:i A'),
            ]);
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->hasRole('Admin') || $user->id === auth()->id()) {
            abort(403, 'Administrator accounts cannot be deleted.');
        }

        $name = $user->name;
        $email = $user->email;
        $id = $user->id;

        $user->forceFill([
            'is_active' => false,
            'recovery_code_hash' => null,
            'recovery_code_expires_at' => null,
        ])->save();

        $this->terminateUserSessions($user);
        $user->delete();

        AuditLog::log([
            'action' => 'delete',
            'model_type' => User::class,
            'model_id' => $id,
            'description' => "Removed staff account {$name} ({$email})",
        ]);

        return redirect()->route('users.index')
            ->with('success', "Staff account for {$name} has been removed.");
    }

    private function terminateUserSessions(User $user): void
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }
}
