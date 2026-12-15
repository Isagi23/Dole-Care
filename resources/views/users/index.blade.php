@extends('layouts.app')
@section('title', 'User Management')
@section('page-title', 'System User Management')
@section('page-subtitle', 'Approve Encoder/Viewer account requests and manage active staff accounts')

@section('content')
<div x-data="{
    createModal: false,
    editModal: false,
    editUser: { id: null, name: '', email: '', employee_id: '', role: 'Encoder', actionUrl: '' },
    openEdit(user) {
        this.editUser = user;
        this.editModal = true;
    }
}">
    @if(session('generated_recovery_code'))
        @php $rc = session('generated_recovery_code'); @endphp
        <div x-data="{ copied: false }" class="mb-6 rounded-2xl border border-blue-200 bg-blue-50/90 p-5 shadow-xs">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <p class="text-xs font-extrabold uppercase tracking-wider text-blue-800">Offline One-Time Recovery Code Issued</p>
                    <p class="text-xs font-medium text-slate-700">
                        Share this code securely with <span class="font-extrabold text-slate-900">{{ $rc['user_name'] }}</span> ({{ $rc['email'] }}).
                        Valid once until <span class="font-bold text-slate-900">{{ $rc['expires_at'] }}</span> on <span class="font-mono text-blue-900">/offline-reset</span>.
                    </p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <span class="rounded-xl border border-blue-300 bg-white px-4 py-2 font-mono text-lg font-black tracking-widest text-blue-900 shadow-2xs select-all">{{ $rc['code'] }}</span>
                    <button type="button"
                            @click="navigator.clipboard?.writeText('{{ $rc['code'] }}'); copied = true; setTimeout(() => copied = false, 2500)"
                            class="rounded-xl bg-blue-800 hover:bg-blue-900 px-3.5 py-2.5 text-xs font-extrabold text-white transition cursor-pointer">
                        <span x-show="!copied">Copy</span>
                        <span x-show="copied" x-cloak>Copied!</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
    {{-- Header Action Bar --}}
    <div class="mb-6 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-3">
            <button @click="createModal = true" id="btn-create-user"
                    class="inline-flex items-center gap-2 rounded-xl bg-blue-800 hover:bg-blue-900 px-4 py-2.5 text-xs font-extrabold text-white shadow-sm transition cursor-pointer">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                <span>Add New Staff / User</span>
            </button>
            <span class="rounded-full bg-slate-100 border border-slate-200 px-3 py-1 text-xs font-bold text-slate-700 tabular-nums">
                Managed Staff: <span class="font-extrabold text-slate-900">{{ $users->total() }}</span>
            </span>
            @if($pendingUsers->count() > 0)
                <span class="rounded-full bg-amber-50 border border-amber-200 px-3 py-1 text-xs font-bold text-amber-800 tabular-nums">
                    {{ $pendingUsers->count() }} Pending Request{{ $pendingUsers->count() === 1 ? '' : 's' }}
                </span>
            @endif
        </div>
        @include('partials.per-page-select')
    </div>

    {{-- Pending Registration Requests Panel --}}
    @if($pendingUsers->isNotEmpty())
        <div class="mb-6 rounded-2xl border border-amber-200 bg-white shadow-xs overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-100 bg-amber-50/70 px-5 py-3.5">
                <div class="flex items-center gap-2.5">
                    <div class="flex h-7 w-7 items-center justify-center rounded-lg bg-amber-100 text-amber-700 border border-amber-200">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM3 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 019.374 21c-2.331 0-4.512-.645-6.374-1.766z"/>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Pending Account Requests</h3>
                        <p class="text-[11px] text-slate-500 font-medium">Review self-registered Encoder and Viewer requests before granting portal access.</p>
                    </div>
                </div>
            </div>

            <div class="divide-y divide-slate-100">
                @foreach($pendingUsers as $pending)
                    @php
                        $pInitials = strtoupper(substr($pending->name, 0, 1) . (str_contains($pending->name, ' ') ? substr(explode(' ', $pending->name)[1], 0, 1) : ''));
                        $reqRole = in_array($pending->requested_role, ['Encoder', 'Viewer'], true) ? $pending->requested_role : 'Viewer';
                    @endphp
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 px-5 py-4 hover:bg-slate-50/70 transition">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-800 font-extrabold text-xs border border-blue-200">
                                {{ $pInitials }}
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-extrabold text-slate-900 text-sm truncate">{{ $pending->name }}</p>
                                    <span class="rounded-full bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                                        Requested: {{ $reqRole }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 truncate tabular-nums">
                                    {{ $pending->email }}
                                    @if($pending->employee_id) &middot; ID: <span class="font-mono">{{ $pending->employee_id }}</span>@endif
                                    &middot; Requested {{ $pending->created_at?->timezone(config('app.timezone'))->format('M d, Y · h:i A') }} PHT
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <form action="{{ route('users.approve', $pending) }}" method="POST"
                                  data-confirm="Approve {{ $pending->name }} ({{ $pending->email }}) and activate their portal access?"
                                  data-confirm-title="Approve Account Request"
                                  data-confirm-btn="Yes, Approve"
                                  data-confirm-variant="primary"
                                  class="inline-flex items-center gap-2">
                                @csrf
                                <select name="role" aria-label="Role for {{ $pending->name }}"
                                        class="h-8 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-bold text-slate-800 cursor-pointer">
                                    <option value="Encoder" {{ $reqRole === 'Encoder' ? 'selected' : '' }}>Encoder</option>
                                    <option value="Viewer" {{ $reqRole === 'Viewer' ? 'selected' : '' }}>Viewer</option>
                                </select>
                                <button type="submit"
                                        class="inline-flex h-8 items-center gap-1 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3 text-xs font-extrabold text-white shadow-2xs transition cursor-pointer">
                                    Approve
                                </button>
                            </form>

                            <form action="{{ route('users.reject', $pending) }}" method="POST"
                                  data-confirm="Decline account request for {{ $pending->name }} ({{ $pending->email }})? They will not be able to sign in."
                                  data-confirm-title="Reject Account Request"
                                  data-confirm-btn="Yes, Reject"
                                  data-confirm-variant="danger"
                                  class="inline">
                                @csrf
                                <button type="submit"
                                        class="inline-flex h-8 items-center gap-1 rounded-xl border border-rose-300 bg-rose-50 hover:bg-rose-600 hover:text-white px-3 text-xs font-extrabold text-rose-800 transition cursor-pointer">
                                    Reject
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Create User Modal --}}
    <div x-show="createModal" x-transition.opacity.duration.200ms
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs" style="display: none;">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl border border-slate-200" @click.away="createModal = false">
            <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="flex h-8 w-8 items-center justify-center rounded-xl bg-blue-100 text-blue-800 font-bold">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.766z"/>
                        </svg>
                    </div>
                    <h3 class="text-base font-extrabold text-slate-900">Create Staff Account</h3>
                </div>
                <button type="button" @click="createModal = false" class="rounded-lg p-1 text-slate-400 hover:text-slate-600 transition cursor-pointer">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form action="{{ route('users.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-700">Full Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Maria Santos"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-700">Email Address *</label>
                    <input type="email" name="email" required placeholder="name@dole.gov.ph"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-700">Employee ID</label>
                    <input type="text" name="employee_id" placeholder="e.g. BUK-2026-042"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-700">System Role *</label>
                    <select name="role" required class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-800 focus:border-blue-800 focus:outline-none shadow-2xs cursor-pointer">
                        @foreach($roles as $r)
                            <option value="{{ $r->name }}">{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-data="{ showPass: false }">
                    <label class="mb-1 block text-xs font-bold text-slate-700">Initial Password *</label>
                    <div class="relative">
                        <input :type="showPass ? 'text' : 'password'" name="password" required placeholder="Min. 8 chars with uppercase, number &amp; symbol"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 pr-10 text-xs font-semibold text-slate-900 focus:border-blue-800 focus:outline-none shadow-2xs">
                        <button type="button" @click="showPass = !showPass" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-blue-800 focus:outline-none transition cursor-pointer" tabindex="-1" aria-label="Toggle password visibility">
                            <svg x-show="!showPass" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <svg x-show="showPass" x-cloak style="display: none;" class="h-4 w-4 text-blue-800" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">Must be at least 8 characters and include uppercase, lowercase, a number, and a special character (e.g. @, #, !, $).</p>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" @click="createModal = false" class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition shadow-2xs cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="rounded-xl bg-blue-800 hover:bg-blue-900 px-5 py-2 text-xs font-extrabold text-white shadow-sm transition cursor-pointer">
                        Create User
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Staff Accounts Table (Admin accounts are intentionally excluded for security; Reset Password removed) --}}
    <div class="rounded-2xl border border-slate-200/80 bg-white shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs min-w-[700px]">
                <thead class="border-b border-slate-200 bg-slate-50/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-3.5 min-w-[220px]">Staff Member</th>
                        <th class="px-5 py-3.5 whitespace-nowrap min-w-[120px]">Employee ID</th>
                        <th class="px-5 py-3.5 whitespace-nowrap min-w-[130px]">Assigned Role</th>
                        <th class="px-5 py-3.5 whitespace-nowrap min-w-[110px]">Status</th>
                        <th class="px-5 py-3.5 text-right whitespace-nowrap min-w-[140px]">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium bg-white">
                    @forelse($users as $u)
                        @php
                            $initials = strtoupper(substr($u->name, 0, 1) . (str_contains($u->name, ' ') ? substr(explode(' ', $u->name)[1], 0, 1) : ''));
                            $roleName = $u->roles->first()?->name ?? ($u->requested_role ?? 'None');

                            if ($roleName === 'Encoder') {
                                $roleBadge = 'bg-emerald-50 text-emerald-900 border-emerald-200';
                            } else {
                                $roleBadge = 'bg-slate-100 text-slate-700 border-slate-200';
                            }
                        @endphp
                        <tr class="transition hover:bg-slate-50/80">
                            <td class="px-5 py-3.5 min-w-[220px]">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700 font-extrabold text-xs shadow-2xs border border-slate-200">
                                        {{ $initials }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-extrabold text-slate-900 text-xs sm:text-sm tracking-tight truncate">{{ $u->name }}</p>
                                        <p class="text-[11px] text-slate-400 font-normal truncate">{{ $u->email }}</p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap text-slate-700 font-mono text-xs">
                                {{ $u->employee_id ?? '—' }}
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center rounded-md border {{ $roleBadge }} px-2.5 py-0.5 text-[10px] font-extrabold shadow-2xs">
                                    {{ $roleName }}
                                </span>
                            </td>

                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if($u->is_active)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-[10px] font-extrabold text-emerald-800">
                                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 border border-rose-200 px-2.5 py-0.5 text-[10px] font-extrabold text-rose-800">
                                        <span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span>
                                        Deactivated
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            @click="openEdit({
                                                id: {{ $u->id }},
                                                name: @js($u->name),
                                                email: @js($u->email),
                                                employee_id: @js($u->employee_id ?? ''),
                                                role: @js(in_array($roleName, ['Encoder', 'Viewer'], true) ? $roleName : 'Viewer'),
                                                actionUrl: @js(route('users.update', $u))
                                            })"
                                            class="inline-flex items-center gap-1 rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 transition shadow-2xs cursor-pointer">
                                        Edit
                                    </button>

                                    @if($u->is_active)
                                        <form action="{{ route('users.recovery-code', $u) }}" method="POST"
                                              data-confirm="Generate a 15-minute single-use offline recovery code for {{ $u->name }} ({{ $u->email }})?"
                                              data-confirm-title="Generate Offline Recovery Code"
                                              data-confirm-btn="Generate Code"
                                              data-confirm-variant="primary"
                                              class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="inline-flex items-center gap-1 rounded-xl border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-800 hover:bg-blue-800 hover:text-white transition shadow-2xs cursor-pointer">
                                                Recovery Code
                                            </button>
                                        </form>
                                    @endif

                                    <form action="{{ route('users.toggle-status', $u) }}" method="POST"
                                          data-confirm="{{ $u->is_active ? 'Are you sure you want to deactivate user ' . $u->name . '? Their active sessions will be terminated immediately.' : 'Are you sure you want to reactivate user ' . $u->name . '?' }}"
                                          data-confirm-title="{{ $u->is_active ? 'Deactivate User Account' : 'Activate User Account' }}"
                                          data-confirm-btn="{{ $u->is_active ? 'Yes, Deactivate' : 'Yes, Activate' }}"
                                          data-confirm-variant="{{ $u->is_active ? 'danger' : 'primary' }}"
                                          class="inline">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center gap-1 rounded-xl border px-3 py-1.5 text-xs font-bold transition shadow-2xs cursor-pointer
                                            {{ $u->is_active ? 'border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-600 hover:text-white' : 'border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-600 hover:text-white' }}">
                                            <span>{{ $u->is_active ? 'Deactivate' : 'Activate' }}</span>
                                        </button>
                                    </form>

                                    <form action="{{ route('users.destroy', $u) }}" method="POST"
                                          data-confirm="Remove staff account for {{ $u->name }} ({{ $u->email }})? They will be logged out immediately and removed from active staff while preserving audit history."
                                          data-confirm-title="Remove Staff Account"
                                          data-confirm-btn="Yes, Remove"
                                          data-confirm-variant="danger"
                                          class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex items-center gap-1 rounded-xl border border-rose-300 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-800 hover:bg-rose-600 hover:text-white transition shadow-2xs cursor-pointer">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-slate-500">
                                No Encoder or Viewer accounts found yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50">{{ $users->links() }}</div>
    </div>

    {{-- Edit Staff Modal --}}
    <div x-show="editModal" x-cloak x-transition.opacity.duration.200ms
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl border border-slate-200" @click.away="editModal = false">
            <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-sm font-extrabold text-slate-900">Edit Staff Account</h3>
                <button type="button" @click="editModal = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 cursor-pointer">&times;</button>
            </div>
            <form :action="editUser.actionUrl" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-700">Full Name *</label>
                    <input type="text" name="name" x-model="editUser.name" required
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-700">Email Address *</label>
                    <input type="email" name="email" x-model="editUser.email" required
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-bold text-slate-700">Employee ID</label>
                        <input type="text" name="employee_id" x-model="editUser.employee_id"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-bold text-slate-700">Assigned Role *</label>
                        <select name="role" x-model="editUser.role" required
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-bold text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20 cursor-pointer">
                            <option value="Encoder">Encoder</option>
                            <option value="Viewer">Viewer</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" @click="editModal = false"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="rounded-xl bg-blue-800 hover:bg-blue-900 px-4 py-2 text-xs font-extrabold text-white shadow-xs cursor-pointer">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
