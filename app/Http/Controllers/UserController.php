<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        // Base staff query (Admin accounts and current user are intentionally excluded)
        $baseQuery = User::query()
            ->where('approval_status', '!=', User::APPROVAL_PENDING)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Admin'))
            ->where('id', '!=', auth()->id());

        $statusCounts = [
            'all' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('approval_status', User::APPROVAL_APPROVED)->where('is_active', true)->count(),
            'deactivated' => (clone $baseQuery)->where('approval_status', User::APPROVAL_APPROVED)->where('is_active', false)->count(),
            'rejected' => (clone $baseQuery)->where('approval_status', User::APPROVAL_REJECTED)->count(),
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
            $query->where('approval_status', User::APPROVAL_APPROVED)->where('is_active', true);
        } elseif ($statusFilter === 'deactivated') {
            $query->where('approval_status', User::APPROVAL_APPROVED)->where('is_active', false);
        } elseif ($statusFilter === 'rejected') {
            $query->where('approval_status', User::APPROVAL_REJECTED);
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

    private function terminateUserSessions(User $user): void
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }
}
