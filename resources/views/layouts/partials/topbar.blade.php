{{-- Top Navigation Bar (Crisp white bar matching sidebar header) --}}
<header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-border bg-white px-4 sm:px-6"
        x-data="{
            profileOpen: false,
            focusSearch() {
                this.$refs.globalSearch?.focus();
            }
        }"
        @keydown.window.prevent.ctrl.k="focusSearch()"
        @keydown.window.prevent.meta.k="focusSearch()">

    {{-- Left: Sidebar Toggle + Breadcrumb Trail --}}
    <div class="flex items-center gap-2.5 min-w-0">
        {{-- Mobile Hamburger --}}
        <button @click="mobileMenuOpen = !mobileMenuOpen"
                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-transparent text-muted-foreground hover:border-border hover:bg-white hover:text-foreground lg:hidden shrink-0 cursor-pointer"
                aria-label="Toggle navigation menu">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
            </svg>
        </button>

        {{-- Desktop Sidebar Collapse Toggle (matches reference top-left panel icon) --}}
        <button @click="sidebarOpen = !sidebarOpen"
                class="hidden lg:inline-flex h-8 w-8 items-center justify-center rounded-lg border border-transparent text-muted-foreground hover:border-border hover:bg-white hover:text-foreground transition shrink-0 cursor-pointer"
                :title="sidebarOpen ? 'Collapse sidebar' : 'Expand sidebar'"
                aria-label="Toggle sidebar">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                <rect x="3" y="4" width="18" height="16" rx="2.5"/>
                <path stroke-linecap="round" d="M9 4v16"/>
            </svg>
        </button>

        {{-- Breadcrumb --}}
        <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-[13px] min-w-0">
            <a href="{{ route('dashboard') }}" class="hidden sm:inline text-muted-foreground hover:text-foreground transition shrink-0">DOLE-CARE</a>
            <span class="hidden sm:inline text-slate-300">/</span>
            <span class="hidden md:inline text-muted-foreground shrink-0">Bukidnon</span>
            <span class="hidden md:inline text-slate-300">/</span>
            <h2 class="truncate font-semibold text-foreground tracking-tight">@yield('page-title', 'Overview')</h2>
        </nav>
    </div>

    {{-- Right: Quick Search + Notification Bell + Profile Menu --}}
    <div class="flex items-center gap-2 sm:gap-2.5 shrink-0">
        {{-- Global Beneficiary Search --}}
        <form action="{{ route('beneficiaries.index') }}" method="GET" class="hidden sm:flex items-center relative">
            <svg class="pointer-events-none absolute left-3 h-3.5 w-3.5 text-muted-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
            </svg>
            <input x-ref="globalSearch"
                   type="text"
                   name="search"
                   value="{{ request()->routeIs('beneficiaries.index') ? request('search') : '' }}"
                   placeholder="Search beneficiaries, IDs..."
                   aria-label="Search beneficiaries"
                   class="h-9 w-52 md:w-68 rounded-xl border border-border bg-muted/40 pl-8.5 pr-12 text-xs text-foreground placeholder:text-muted-foreground shadow-2xs transition-all focus:w-60 md:focus:w-76 focus:bg-white">
            <kbd class="pointer-events-none absolute right-2 hidden md:inline-flex items-center rounded-md border border-border bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">
                Ctrl K
            </kbd>
        </form>

        {{-- Pending Duplicate Queue Bell --}}
        @hasanyrole('Admin|Encoder')
        <a href="{{ route('duplicates.index', ['status' => 'pending']) }}"
           title="{{ ($navDuplicatePending ?? 0) > 0 ? $navDuplicatePending . ' pending duplicate flags awaiting review' : 'Duplicate review queue (all clear)' }}"
           aria-label="Duplicate review notifications"
           class="relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-border bg-white text-slate-600 shadow-2xs transition hover:bg-muted hover:text-foreground">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/>
            </svg>
            @if(($navDuplicatePending ?? 0) > 0)
                <span class="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[#CE1126] px-1 text-[9px] font-semibold text-white tabular-nums ring-2 ring-background">
                    {{ $navDuplicatePending > 99 ? '99+' : $navDuplicatePending }}
                </span>
            @endif
        </a>
        @endhasanyrole

        {{-- User Avatar Dropdown --}}
        <div class="relative">
            <button @click="profileOpen = !profileOpen"
                    class="flex items-center gap-2.5 rounded-xl border border-border bg-white px-2.5 py-1.5 text-xs shadow-2xs transition hover:bg-muted cursor-pointer"
                    aria-label="Open user menu">
                <div class="flex h-8 w-8 items-center justify-center rounded-full bg-[#0038A8] text-xs font-semibold text-white shrink-0">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div class="hidden lg:block text-left leading-tight">
                    <p class="max-w-[140px] truncate text-xs font-semibold text-foreground">{{ auth()->user()->name }}</p>
                    <p class="text-[10px] font-medium text-[#0038A8] uppercase tracking-wide">{{ auth()->user()->roles->first()?->name ?? 'User' }}</p>
                </div>
                <svg class="h-3.5 w-3.5 text-muted-foreground transition-transform duration-150 shrink-0" :class="profileOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <div x-show="profileOpen" @click.away="profileOpen = false"
                 x-transition:enter="transition-[opacity,transform] ease-out duration-150"
                 x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                 x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                 x-transition:leave="transition-[opacity,transform] ease-out duration-100"
                 x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                 x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                 class="origin-top-right absolute right-0 mt-2 w-56 rounded-2xl border border-border bg-white p-1.5 shadow-[0_10px_30px_rgba(15,23,42,0.10)] z-50"
                 style="display: none;">
                <div class="px-3 py-2 border-b border-border mb-1">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-foreground truncate">{{ auth()->user()->name }}</p>
                        <span class="rounded-full bg-[#EEF3FC] px-2 py-0.5 text-[10px] font-medium text-[#0038A8]">{{ auth()->user()->roles->first()?->name ?? 'User' }}</span>
                    </div>
                    <p class="text-[11px] text-muted-foreground truncate mt-0.5">{{ auth()->user()->email }}</p>
                </div>

                <a href="{{ route('password.change') }}" class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs text-slate-700 hover:bg-muted transition">
                    <svg class="h-4 w-4 text-muted-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/>
                    </svg>
                    Change Password
                </a>

                <hr class="my-1 border-border">

                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-xs text-[#CE1126] hover:bg-[#FDF1F2] transition cursor-pointer">
                        <svg class="h-4 w-4 text-[#CE1126]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.85">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"/>
                        </svg>
                        Sign Out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
