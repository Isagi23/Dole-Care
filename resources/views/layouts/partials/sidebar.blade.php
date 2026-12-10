{{-- Sidebar Navigation (Crisp white shadcn shell with DOLE Logo Palette) --}}
<aside class="fixed inset-y-0 left-0 z-50 flex flex-col border-r border-border bg-white transition-[width,transform] duration-200 shadow-xl lg:shadow-none lg:z-30 sidebar-expanded w-64"
       :class="{
           'translate-x-0': mobileMenuOpen,
           '-translate-x-full': !mobileMenuOpen,
           'lg:translate-x-0': true,
           'sidebar-expanded': sidebarOpen,
           'sidebar-collapsed': !sidebarOpen,
           'w-64': mobileMenuOpen
       }">

    {{-- Brand Header --}}
    <div class="flex h-16 items-center border-b border-border/80 px-4 transition-all duration-200"
         :class="sidebarOpen ? 'justify-between' : 'lg:justify-center lg:px-2'">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3 overflow-hidden group" :class="!sidebarOpen ? 'lg:justify-center' : ''">
            <img src="{{ asset('logo dole.png') }}" alt="DOLE Official Logo" class="h-11 w-11 shrink-0 object-contain">
            <div :class="{'lg:hidden': !sidebarOpen}" class="min-w-0 transition-opacity whitespace-nowrap">
                <span class="block text-[16px] font-semibold leading-tight text-foreground tracking-tight">DOLE-CARE</span>
                <span class="block text-[11px] font-medium text-[#0038A8] tracking-wide">Bukidnon &middot; TUPAD</span>
            </div>
        </a>

        {{-- Mobile Close Button --}}
        <button @click="mobileMenuOpen = false"
                class="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground lg:hidden cursor-pointer"
                aria-label="Close navigation">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    </div>

    @php
        $navActive = 'bg-[#EEF3FC] text-[#0038A8] font-semibold ring-1 ring-[#0038A8]/15';
        $navIdle = 'text-slate-700 hover:bg-slate-100/80 hover:text-slate-900 font-semibold';
        $iconActive = 'text-[#0038A8]';
        $iconIdle = 'text-slate-500 group-hover:text-slate-700';
        $trashCount = \App\Models\Beneficiary::onlyTrashed()->count();
    @endphp

    {{-- Navigation Links --}}
    <nav class="flex-1 overflow-y-auto px-3 py-3 space-y-5" aria-label="Primary navigation">
        {{-- Overview --}}
        <div>
            <ul class="space-y-1 text-sm">
                @php $isDash = request()->routeIs('dashboard'); @endphp
                <li>
                    <a href="{{ route('dashboard') }}"
                       title="Overview"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isDash ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isDash ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5M5.25 9.75V19.5A1.5 1.5 0 006.75 21h3.75v-5.25a1.5 1.5 0 011.5-1.5h0a1.5 1.5 0 011.5 1.5V21h3.75a1.5 1.5 0 001.5-1.5V9.75"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">Overview</span>
                    </a>
                </li>
            </ul>
        </div>

        {{-- Operations --}}
        <div>
            <p :class="{'lg:hidden': !sidebarOpen}" class="px-3 mb-1.5 text-xs font-semibold text-slate-500">Operations</p>
            <ul class="space-y-1 text-sm">
                @php $isProjects = request()->routeIs('projects.*'); @endphp
                <li>
                    <a href="{{ route('projects.index') }}"
                       title="Projects"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isProjects ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isProjects ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">Projects</span>
                    </a>
                </li>

                @php $isBen = request()->routeIs('beneficiaries.index') || request()->routeIs('beneficiaries.create') || request()->routeIs('beneficiaries.edit') || request()->routeIs('beneficiaries.show'); @endphp
                <li>
                    <a href="{{ route('beneficiaries.index') }}"
                       title="Beneficiaries Masterlist"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isBen ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isBen ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">Beneficiaries</span>
                    </a>
                </li>

                @if(in_array('DILP', \App\Models\Program::enabledCodes(), true))
                @php $isDilpGroups = request()->routeIs('dilp.groups.*'); @endphp
                <li>
                    <a href="{{ route('dilp.groups.index') }}"
                       title="DILP Groups"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isDilpGroups ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isDilpGroups ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a5.97 5.97 0 00-.942 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">DILP Groups</span>
                    </a>
                </li>
                @php $isDilpProjects = request()->routeIs('dilp.projects.*'); @endphp
                <li>
                    <a href="{{ route('dilp.projects.index') }}"
                       title="DILP Projects"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isDilpProjects ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isDilpProjects ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 00.75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 00-3.413-.387"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">DILP Projects</span>
                    </a>
                </li>
                @endif

                @php $isHistory = request()->routeIs('history.*'); @endphp
                <li>
                    <a href="{{ route('history.index') }}"
                       title="Participation History"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isHistory ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isHistory ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">Participation History</span>
                    </a>
                </li>

                @hasanyrole('Admin|Encoder')
                @php $isImport = request()->routeIs('import.*'); @endphp
                <li>
                    <a href="{{ route('import.index') }}"
                       title="Import Excel / CSV"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isImport ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isImport ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">Import Excel / CSV</span>
                    </a>
                </li>
                @endhasanyrole
            </ul>
        </div>

        {{-- Verification --}}
        @hasanyrole('Admin|Encoder')
        <div>
            <p :class="{'lg:hidden': !sidebarOpen}" class="px-3 mb-1.5 text-xs font-semibold text-slate-500">Verification</p>
            <ul class="space-y-1 text-sm">
                @php $isDup = request()->routeIs('duplicates.*'); @endphp
                <li>
                    <a href="{{ route('duplicates.index') }}"
                       title="Duplicate Flags"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isDup ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isDup ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="flex-1 truncate">Duplicate Flags</span>
                        @if(($navDuplicatePending ?? 0) > 0)
                            <span :class="{'lg:hidden': !sidebarOpen}"
                                  title="Pending duplicate flags awaiting review"
                                  class="inline-flex items-center justify-center rounded-full bg-[#CE1126] px-2 py-0.5 text-[10px] font-semibold text-white tabular-nums">
                                {{ $navDuplicatePending }}
                            </span>
                        @endif
                    </a>
                </li>

                @hasrole('Admin')
                @php $isAudit = request()->routeIs('audit.*'); @endphp
                <li>
                    <a href="{{ route('audit.index') }}"
                       title="Audit Trail"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isAudit ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isAudit ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.25-2.142V9"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">Audit Trail</span>
                    </a>
                </li>
                @endhasrole
            </ul>
        </div>
        @endhasanyrole

        {{-- System & Reports --}}
        <div>
            <p :class="{'lg:hidden': !sidebarOpen}" class="px-3 mb-1.5 text-xs font-semibold text-slate-500">System &amp; Reports</p>
            <ul class="space-y-1 text-sm">
                @php $isReports = request()->routeIs('reports.*'); @endphp
                <li>
                    <a href="{{ route('reports.index') }}"
                       title="Reports"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isReports ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isReports ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">Reports</span>
                    </a>
                </li>

                @php $isArchived = request()->routeIs('beneficiaries.archived'); @endphp
                <li>
                    <a href="{{ route('beneficiaries.archived') }}"
                       title="Archives / Trash"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isArchived ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isArchived ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="flex-1 truncate">Archives / Trash</span>
                        @if($trashCount > 0)
                            <span :class="{'lg:hidden': !sidebarOpen}" class="rounded-full bg-[#FEF9E2] border border-[#FCD116]/70 px-2 py-0.5 text-[10px] font-semibold text-[#8A6100] tabular-nums">{{ $trashCount }}</span>
                        @endif
                    </a>
                </li>

                @hasrole('Admin')
                @php $isUsers = request()->routeIs('users.*'); @endphp
                <li>
                    <a href="{{ route('users.index') }}"
                       title="User Accounts"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isUsers ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isUsers ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="flex-1 truncate">User Accounts</span>
                        @if(($navPendingUsersCount ?? 0) > 0)
                            <span :class="{'lg:hidden': !sidebarOpen}" title="Pending staff account requests" class="rounded-full bg-[#FEF9E2] border border-[#FCD116]/70 px-2 py-0.5 text-[10px] font-semibold text-[#8A6100] tabular-nums">{{ $navPendingUsersCount }}</span>
                        @endif
                    </a>
                </li>

                @php $isSettings = request()->routeIs('settings.*'); @endphp
                <li>
                    <a href="{{ route('settings.index') }}"
                       title="Settings"
                       :class="!sidebarOpen ? 'lg:justify-center lg:px-2' : ''"
                       class="group flex items-center gap-3 rounded-xl px-3 py-2.5 transition-all duration-150 {{ $isSettings ? $navActive : $navIdle }}">
                        <svg class="h-5 w-5 shrink-0 transition-colors {{ $isSettings ? $iconActive : $iconIdle }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.992l1.005.827c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.28z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span :class="{'lg:hidden': !sidebarOpen}" class="truncate">Settings</span>
                    </a>
                </li>
                @endhasrole
            </ul>
        </div>
    </nav>

    {{-- User Profile Footer Strip --}}
    <div class="border-t border-border p-3" x-data="{ footerMenu: false }">
        <div class="relative flex items-center gap-2.5" :class="!sidebarOpen ? 'lg:justify-center' : 'justify-between'">
            <a href="{{ route('password.change') }}"
               title="{{ auth()->user()->name }}"
               class="flex min-w-0 items-center gap-2.5 rounded-xl p-1 -m-1 transition hover:bg-black/[0.04]">
                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#0038A8] text-xs font-semibold text-white ring-2 ring-[#FCD116]/60">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div :class="{'lg:hidden': !sidebarOpen}" class="min-w-0">
                    <p class="truncate text-xs font-semibold text-foreground leading-tight">{{ auth()->user()->name }}</p>
                    <p class="truncate text-[11px] text-muted-foreground leading-tight">{{ auth()->user()->roles->first()?->name ?? 'User' }}</p>
                </div>
            </a>

            <button @click="footerMenu = !footerMenu"
                    :class="{'lg:hidden': !sidebarOpen}"
                    class="rounded-lg p-1.5 text-muted-foreground hover:bg-black/[0.05] hover:text-foreground transition cursor-pointer shrink-0"
                    aria-label="Account options">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.75a.75.75 0 110-1.5.75.75 0 010 1.5zM12 12.75a.75.75 0 110-1.5.75.75 0 010 1.5zM12 18.75a.75.75 0 110-1.5.75.75 0 010 1.5z"/>
                </svg>
            </button>

            <div x-show="footerMenu" @click.away="footerMenu = false"
                 x-transition.opacity.duration.120ms
                 class="absolute bottom-11 left-0 right-0 rounded-xl border border-border bg-white p-1.5 shadow-lg z-50"
                 style="display: none;">
                <a href="{{ route('password.change') }}" class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-xs text-slate-700 hover:bg-muted">
                    Change Password
                </a>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-xs text-[#CE1126] hover:bg-[#FDF1F2] cursor-pointer">
                        Sign Out
                    </button>
                </form>
            </div>
        </div>
    </div>
</aside>
