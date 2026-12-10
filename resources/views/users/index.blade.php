@extends('layouts.app')
@section('title', 'User Management')
@section('page-title', 'User Accounts')
@section('page-subtitle', 'Approve Encoder/Viewer account requests and manage active staff accounts')

@section('content')
@php
    $activeSort = request('sort', 'created_at');
    $activeDir = request('dir', 'desc');
    $nextDir = fn (string $field): string => ($activeSort === $field && $activeDir === 'asc') ? 'desc' : 'asc';
    $tz = config('app.timezone', 'Asia/Manila');
@endphp
<div x-data="{ createModal: false }">
    {{-- Page Header Row (Matches Reference Image 2 Header Structure) --}}
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-semibold text-foreground tracking-tight">User Accounts</h1>
            <p class="mt-0.5 text-xs text-muted-foreground">
                DOLE Bukidnon Field Office &middot; Encoder &amp; Viewer Access Management
                @if($pendingUsers->count() > 0)
                    &middot; <span class="font-semibold text-[#8A6100] tabular-nums">{{ $pendingUsers->count() }} pending approval</span>
                @endif
            </p>
        </div>

        <button @click="createModal = true" id="btn-create-user"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#0038A8] hover:bg-[#00297A] px-4 text-xs font-semibold text-white shadow-xs transition cursor-pointer">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            <span>Add New Staff</span>
        </button>
    </div>

    {{-- Pending Registration Requests Panel --}}
    @if($pendingUsers->isNotEmpty())
        <div class="mb-5 rounded-2xl border border-[#FCD116]/75 bg-white shadow-xs overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-[#FEF9E2]/70 px-6 py-3.5">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-[#FEF9E2] text-[#B47E00] border border-[#FCD116]/70">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM3 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 019.374 21c-2.331 0-4.512-.645-6.374-1.766z"/>
                        </svg>
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold text-foreground">Pending Account Requests</h2>
                        <p class="text-xs text-muted-foreground">Review self-registered Encoder and Viewer requests before granting portal access.</p>
                    </div>
                </div>
                <span class="rounded-full bg-[#FEF9E2] border border-[#FCD116]/80 px-2.5 py-0.5 text-xs font-semibold text-[#8A6100] tabular-nums">
                    {{ $pendingUsers->count() }} awaiting review
                </span>
            </div>

            <div class="divide-y divide-border">
                @foreach($pendingUsers as $pending)
                    @php
                        $pInitials = strtoupper(substr($pending->name, 0, 1) . (str_contains($pending->name, ' ') ? substr(explode(' ', $pending->name)[1], 0, 1) : ''));
                        $reqRole = in_array($pending->requested_role, ['Encoder', 'Viewer'], true) ? $pending->requested_role : 'Viewer';
                    @endphp
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 px-6 py-4 hover:bg-[#EEF3FC]/25 transition">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#EEF3FC] text-[#0038A8] font-semibold text-xs border border-[#0038A8]/15">
                                {{ $pInitials }}
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-semibold text-foreground text-sm truncate">{{ $pending->name }}</p>
                                    <span class="rounded-full bg-[#FEF9E2] border border-[#FCD116]/70 px-2 py-0.5 text-xs font-semibold text-[#8A6100]">
                                        Requested: {{ $reqRole }}
                                    </span>
                                </div>
                                <p class="text-xs text-muted-foreground truncate tabular-nums">
                                    {{ $pending->email }}
                                    @if($pending->employee_id) &middot; ID: <span class="font-mono">{{ $pending->employee_id }}</span>@endif
                                    &middot; Requested {{ $pending->created_at?->timezone($tz)->format('M d, Y · h:i A') }} PHT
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
                                        class="h-8 rounded-lg border border-input bg-white px-2.5 text-xs font-medium text-foreground cursor-pointer">
                                    <option value="Encoder" {{ $reqRole === 'Encoder' ? 'selected' : '' }}>Encoder</option>
                                    <option value="Viewer" {{ $reqRole === 'Viewer' ? 'selected' : '' }}>Viewer</option>
                                </select>
                                <button type="submit"
                                        class="inline-flex h-8 items-center gap-1 rounded-xl bg-[#059669] hover:bg-emerald-700 px-3 text-xs font-semibold text-white shadow-2xs transition cursor-pointer">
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
                                        class="inline-flex h-8 items-center gap-1 rounded-xl border border-[#CE1126]/30 bg-[#FDF1F2] hover:bg-[#CE1126] hover:text-white px-3 text-xs font-semibold text-[#CE1126] transition cursor-pointer">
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
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl border border-border" @click.away="createModal = false">
            <div class="mb-4 flex items-center justify-between border-b border-border pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#EEF3FC] text-[#0038A8]">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.766z"/>
                        </svg>
                    </div>
                    <h3 class="text-base font-semibold text-foreground">Create Staff Account</h3>
                </div>
                <button type="button" @click="createModal = false" class="rounded-lg p-1 text-slate-400 hover:text-slate-600 transition cursor-pointer">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form action="{{ route('users.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Full Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Maria Santos"
                           class="w-full rounded-xl border border-input px-3.5 py-2 text-xs text-foreground shadow-2xs">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Email Address *</label>
                    <input type="email" name="email" required placeholder="name@dole-bukidnon.gov.ph"
                           class="w-full rounded-xl border border-input px-3.5 py-2 text-xs text-foreground shadow-2xs">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Employee ID</label>
                    <input type="text" name="employee_id" placeholder="e.g. BUK-2026-042"
                           class="w-full rounded-xl border border-input px-3.5 py-2 text-xs text-foreground shadow-2xs">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">System Role *</label>
                    <select name="role" required class="w-full rounded-xl border border-input bg-white px-3.5 py-2 text-xs font-medium text-foreground shadow-2xs cursor-pointer">
                        @foreach($roles as $r)
                            <option value="{{ $r->name }}">{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-data="{ showPass: false }">
                    <label class="mb-1 block text-xs font-semibold text-slate-700">Initial Password *</label>
                    <div class="relative">
                        <input :type="showPass ? 'text' : 'password'" name="password" required
                               class="w-full rounded-xl border border-input px-3.5 py-2 pr-10 text-xs text-foreground shadow-2xs">
                        <button type="button" @click="showPass = !showPass" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-[#0038A8] focus:outline-none transition cursor-pointer" tabindex="-1" aria-label="Toggle password visibility">
                            <svg x-show="!showPass" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.638 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <svg x-show="showPass" x-cloak class="h-4 w-4 text-[#0038A8]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-border pt-4">
                    <button type="button" @click="createModal = false" class="rounded-xl border border-border px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-muted transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="rounded-xl bg-[#0038A8] hover:bg-[#00297A] px-5 py-2 text-xs font-semibold text-white shadow-xs transition cursor-pointer">
                        Create User
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Staff Accounts Unified Card (shadcn/ui Table; Admin accounts intentionally excluded) --}}
    <div class="shadcn-table-card overflow-hidden">
        {{-- Card Title + Toolbar --}}
        <div class="px-6 pt-5 pb-4">
            <h2 class="text-base font-semibold text-foreground tracking-tight">Staff Directory</h2>

            <div class="mt-3.5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                {{-- Left: Search Input --}}
                <form method="GET" action="{{ route('users.index') }}" class="w-full lg:w-72">
                    @if($statusFilter !== '')
                        <input type="hidden" name="status" value="{{ $statusFilter }}">
                    @endif
                    @if(request('sort'))
                        <input type="hidden" name="sort" value="{{ request('sort') }}">
                    @endif
                    @if(request('dir'))
                        <input type="hidden" name="dir" value="{{ request('dir') }}">
                    @endif
                    <div class="flex items-center rounded-xl border border-input bg-white px-3.5 py-2 transition focus-within:border-[#0038A8] focus-within:ring-2 focus-within:ring-[#0038A8]/15">
                        <svg class="mr-2.5 h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                        </svg>
                        <input type="text" name="search" aria-label="Search staff accounts" value="{{ request('search') }}"
                               placeholder="Search staff, email, employee ID..."
                               class="w-full border-0 bg-transparent p-0 text-xs text-foreground placeholder:text-slate-400 focus:outline-none focus:ring-0">
                        @if(request('search'))
                            <a href="{{ route('users.index', request()->except(['search', 'page'])) }}"
                               class="ml-2 shrink-0 text-slate-400 hover:text-slate-600" title="Clear search" aria-label="Clear search">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </a>
                        @endif
                    </div>
                </form>

                {{-- Right: Status Filter Segmented Pill Bar with Dot Indicators & Live Counts (Matches Reference Image 2) --}}
                <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-border/90 bg-slate-100/85 p-1">
                    <a href="{{ route('users.index', request()->except(['status', 'page'])) }}"
                       class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $statusFilter === '' ? 'bg-white text-foreground shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                        <span>All</span>
                    </a>

                    <a href="{{ route('users.index', array_merge(request()->except(['status', 'page']), ['status' => 'active'])) }}"
                       class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $statusFilter === 'active' ? 'bg-white text-[#059669] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                        <span class="h-2 w-2 rounded-full bg-[#059669]"></span>
                        <span>Active</span>
                        @if(($statusCounts['active'] ?? 0) > 0)
                            <span class="font-semibold text-[#059669] tabular-nums">{{ $statusCounts['active'] }}</span>
                        @endif
                    </a>

                    <a href="{{ route('users.index', array_merge(request()->except(['status', 'page']), ['status' => 'deactivated'])) }}"
                       class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $statusFilter === 'deactivated' ? 'bg-white text-[#CE1126] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                        <span class="h-2 w-2 rounded-full bg-[#CE1126]"></span>
                        <span>Deactivated</span>
                        @if(($statusCounts['deactivated'] ?? 0) > 0)
                            <span class="font-semibold text-[#CE1126] tabular-nums">{{ $statusCounts['deactivated'] }}</span>
                        @endif
                    </a>

                    <a href="{{ route('users.index', array_merge(request()->except(['status', 'page']), ['status' => 'rejected'])) }}"
                       class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $statusFilter === 'rejected' ? 'bg-white text-[#0038A8] shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                        <span class="h-2 w-2 rounded-full bg-[#D99B00]"></span>
                        <span>Rejected</span>
                        @if(($statusCounts['rejected'] ?? 0) > 0)
                            <span class="font-semibold text-[#8A6100] tabular-nums">{{ $statusCounts['rejected'] }}</span>
                        @endif
                    </a>
                </div>
            </div>
        </div>

        {{-- Table Body --}}
        <div class="overflow-x-auto">
            <table class="shadcn-table min-w-[820px]">
                <thead class="border-t border-border">
                    <tr>
                        <th class="py-3.5 pl-6 pr-4 whitespace-nowrap">
                            <a href="{{ route('users.index', array_merge(request()->query(), ['sort' => 'employee_id', 'dir' => $nextDir('employee_id')])) }}"
                               class="inline-flex items-center gap-1 transition hover:text-[#0038A8] {{ $activeSort === 'employee_id' ? 'text-[#0038A8]' : '' }}">
                                <span>Employee ID</span>
                                <svg class="h-3 w-3 {{ $activeSort === 'employee_id' ? 'text-[#0038A8]' : 'text-slate-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    @if($activeSort === 'employee_id' && $activeDir === 'asc')
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5"/>
                                    @else
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                                    @endif
                                </svg>
                            </a>
                        </th>

                        <th class="px-4 py-3.5 min-w-[220px]">
                            <a href="{{ route('users.index', array_merge(request()->query(), ['sort' => 'name', 'dir' => $nextDir('name')])) }}"
                               class="inline-flex items-center gap-1 transition hover:text-[#0038A8] {{ $activeSort === 'name' ? 'text-[#0038A8]' : '' }}">
                                <span>Staff Member</span>
                                <svg class="h-3 w-3 {{ $activeSort === 'name' ? 'text-[#0038A8]' : 'text-slate-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    @if($activeSort === 'name' && $activeDir === 'asc')
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5"/>
                                    @else
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                                    @endif
                                </svg>
                            </a>
                        </th>

                        <th class="px-4 py-3.5 whitespace-nowrap">Assigned Role</th>

                        <th class="px-4 py-3.5 whitespace-nowrap">
                            <a href="{{ route('users.index', array_merge(request()->query(), ['sort' => 'last_activity_at', 'dir' => $nextDir('last_activity_at')])) }}"
                               class="inline-flex items-center gap-1 transition hover:text-[#0038A8] {{ $activeSort === 'last_activity_at' ? 'text-[#0038A8]' : '' }}">
                                <span>Joined &amp; Last Active</span>
                                <svg class="h-3 w-3 {{ $activeSort === 'last_activity_at' ? 'text-[#0038A8]' : 'text-slate-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                    @if($activeSort === 'last_activity_at' && $activeDir === 'asc')
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5"/>
                                    @else
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                                    @endif
                                </svg>
                            </a>
                        </th>

                        <th class="px-4 py-3.5 whitespace-nowrap">Status</th>

                        <th class="py-3.5 pl-4 pr-6 text-right whitespace-nowrap">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        @php
                            $roleName = $u->roles->first()?->name ?? ($u->requested_role ?? 'None');
                            $displayId = $u->employee_id ?: ('STF-' . str_pad((string) $u->id, 5, '0', STR_PAD_LEFT));
                            $joinedAt = $u->approved_at ?? $u->created_at;
                            $lastSeen = $u->last_activity_at;
                        @endphp
                        <tr class="transition-colors hover:bg-[#EEF3FC]/30">
                            {{-- Employee ID (Bold Monospace, Matches TXN-00001 in Reference Image 2) --}}
                            <td class="py-4 pl-6 pr-4 whitespace-nowrap align-middle">
                                <span class="font-mono text-sm font-semibold text-slate-900 tabular-nums">{{ $displayId }}</span>
                            </td>

                            {{-- Staff Member Name + Email Subtitle (Matches Reference Image 2 Borrower Name) --}}
                            <td class="px-4 py-4 align-middle min-w-[220px]">
                                <p class="text-sm font-semibold text-slate-900 leading-snug truncate">{{ $u->name }}</p>
                                <p class="mt-0.5 text-xs text-slate-500 truncate">{{ $u->email }}</p>
                            </td>

                            {{-- Assigned Role --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                <p class="text-sm font-medium text-slate-800">{{ $roleName }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ $roleName === 'Encoder' ? 'Read & Write Access' : 'Read-Only Access' }}
                                </p>
                            </td>

                            {{-- Joined & Last Active Pair (Matches Reference Image 2 Borrow & Due Date Pair) --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle tabular-nums">
                                <div class="inline-flex items-center gap-3">
                                    <div>
                                        <span class="block text-sm font-medium text-slate-800">
                                            {{ $joinedAt ? $joinedAt->timezone($tz)->format('M d, Y') : '—' }}
                                        </span>
                                        <span class="mt-0.5 block text-xs text-slate-500">
                                            {{ $joinedAt ? $joinedAt->timezone($tz)->format('h:i A') : 'Joined' }}
                                        </span>
                                    </div>
                                    <span class="text-slate-300">&ndash;</span>
                                    <div>
                                        <span class="block text-sm font-medium text-slate-800">
                                            {{ $lastSeen ? $lastSeen->timezone($tz)->format('M d, Y') : 'Never' }}
                                        </span>
                                        <span class="mt-0.5 block text-xs text-slate-500">
                                            {{ $lastSeen ? $lastSeen->timezone($tz)->format('h:i A') : 'No sessions' }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            {{-- Status Dot-Pill (Matches Reference Image 2 Overdue Pill with DOLE Palette) --}}
                            <td class="px-4 py-4 whitespace-nowrap align-middle">
                                @if($u->isRejected())
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FEF9E2] border border-[#FCD116]/70 px-3 py-1 text-xs font-semibold text-[#8A6100]">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#D99B00]"></span>
                                        <span>Rejected</span>
                                    </span>
                                @elseif($u->is_active)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#ECFDF5] border border-[#059669]/20 px-3 py-1 text-xs font-semibold text-[#059669]">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#059669]"></span>
                                        <span>Active</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FDF1F2] border border-[#CE1126]/20 px-3 py-1 text-xs font-semibold text-[#CE1126]">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#CE1126]"></span>
                                        <span>Deactivated</span>
                                    </span>
                                @endif
                            </td>

                            {{-- Action Column (Deactivate / Activate only — Reset Password button intentionally removed) --}}
                            <td class="py-4 pl-4 pr-6 text-right whitespace-nowrap align-middle">
                                @if($u->isApproved())
                                    <form action="{{ route('users.toggle-status', $u) }}" method="POST"
                                          data-confirm="{{ $u->is_active ? 'Are you sure you want to deactivate ' . $u->name . '? Their active sessions will be terminated immediately.' : 'Are you sure you want to reactivate ' . $u->name . '?' }}"
                                          data-confirm-title="{{ $u->is_active ? 'Deactivate User Account' : 'Activate User Account' }}"
                                          data-confirm-btn="{{ $u->is_active ? 'Yes, Deactivate' : 'Yes, Activate' }}"
                                          data-confirm-variant="{{ $u->is_active ? 'danger' : 'primary' }}"
                                          class="inline">
                                        @csrf
                                        <button type="submit"
                                                class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition cursor-pointer
                                                {{ $u->is_active ? 'border-[#CE1126]/25 bg-[#FDF1F2] text-[#CE1126] hover:bg-[#CE1126] hover:text-white' : 'border-[#059669]/30 bg-[#ECFDF5] text-[#059669] hover:bg-[#059669] hover:text-white' }}">
                                            <span>{{ $u->is_active ? 'Deactivate' : 'Activate' }}</span>
                                            <svg class="h-3.5 w-3.5 opacity-75" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                            </svg>
                                        </button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-400 italic">Declined</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-14 text-center text-slate-500">
                                <p class="text-xs font-medium text-slate-600">No Encoder or Viewer accounts match your current filter.</p>
                                @if(request()->hasAny(['search', 'status']))
                                    <a href="{{ route('users.index') }}" class="mt-1.5 inline-block text-xs font-semibold text-[#0038A8] hover:underline">
                                        Show all staff accounts
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Unified shadcn/ui Pagination Footer --}}
        <x-table-pagination :paginator="$users" label="results" class="px-6" />
    </div>
</div>
@endsection
