<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Dashboard') — DOLE-CARE</title>

    {{-- Official DOLE Favicon / Web Icon & Offline Desktop App Manifest --}}
    <link rel="icon" type="image/png" href="{{ asset('dole-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('dole-logo.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1e3a8a">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')

    {{-- Bulletproof Synchronized Transitions for Expanded & Collapsed Sidebar --}}
    <style>
        @media (min-width: 1024px) {
            aside.sidebar-expanded {
                width: 16rem !important; /* 256px */
            }
            aside.sidebar-collapsed {
                width: 5rem !important; /* 80px */
            }
            .layout-main.content-expanded {
                padding-left: 16rem !important; /* 256px */
            }
            .layout-main.content-collapsed {
                padding-left: 5rem !important; /* 80px */
            }
        }
    </style>
</head>
<body class="h-full font-sans antialiased text-slate-900 bg-slate-50"
      x-data="{
          sidebarOpen: window.innerWidth >= 1024,
          mobileMenuOpen: false
      }"
      @keydown.escape.window="mobileMenuOpen = false"
      @resize.window="if (window.innerWidth >= 1024) mobileMenuOpen = false">
    <div class="min-h-screen bg-slate-50">
        {{-- Mobile Sidebar Backdrop Overlay --}}
        <div x-show="mobileMenuOpen"
             @click="mobileMenuOpen = false"
             x-transition:enter="transition-opacity ease-linear duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition-opacity ease-linear duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 z-40 bg-slate-900/60 backdrop-blur-xs lg:hidden"
             style="display: none;"
             aria-hidden="true"></div>

        {{-- Sidebar --}}
        @include('layouts.partials.sidebar')

        {{-- Main Layout Container --}}
        <div class="transition-[padding-left] duration-200 min-h-screen min-w-0 flex flex-col layout-main content-expanded" :class="sidebarOpen ? 'content-expanded' : 'content-collapsed'">
            {{-- Top Navigation Bar --}}
            @include('layouts.partials.topbar')

            {{-- Main Content View --}}
            <main class="flex-1 p-3.5 sm:p-6 lg:p-8">
                {{-- Centered Flash Notification Popups --}}
                @php
                    $flashType = session('success') ? 'success' : (session('error') ? 'error' : (session('warning') ? 'warning' : null));
                    $flashMessage = session('success') ?? session('error') ?? session('warning');
                @endphp

                @if($flashType && $flashMessage)
                    @php
                        $flashConfig = match ($flashType) {
                            'success' => [
                                'title' => 'Action Completed',
                                'iconBg' => 'bg-emerald-100 text-emerald-700',
                                'btnClass' => 'bg-emerald-600 hover:bg-emerald-700 text-white',
                                'borderClass' => 'border-emerald-200',
                            ],
                            'warning' => [
                                'title' => 'Notice',
                                'iconBg' => 'bg-amber-100 text-amber-700',
                                'btnClass' => 'bg-amber-600 hover:bg-amber-700 text-white',
                                'borderClass' => 'border-amber-200',
                            ],
                            default => [
                                'title' => 'Action Required',
                                'iconBg' => 'bg-rose-100 text-rose-700',
                                'btnClass' => 'bg-rose-600 hover:bg-rose-700 text-white',
                                'borderClass' => 'border-rose-200',
                            ],
                        };
                    @endphp
                    <div x-data="{ show: true }"
                         x-show="show"
                         x-transition.opacity.duration.150ms
                         @keydown.escape.window="show = false"
                         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/45 p-4 backdrop-blur-[2px]"
                         role="alertdialog"
                         aria-modal="true">
                        <div @click.away="show = false"
                             class="w-full max-w-md rounded-2xl border {{ $flashConfig['borderClass'] }} bg-white p-6 shadow-2xl">
                            <div class="flex items-start gap-4">
                                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl {{ $flashConfig['iconBg'] }}">
                                    @if($flashType === 'success')
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                    @elseif($flashType === 'warning')
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                                        </svg>
                                    @else
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/>
                                        </svg>
                                    @endif
                                </div>
                                <div class="min-w-0 flex-1 space-y-1">
                                    <h3 class="text-base font-semibold text-slate-900">{{ $flashConfig['title'] }}</h3>
                                    <p class="text-sm text-slate-600 leading-relaxed">{{ $flashMessage }}</p>
                                </div>
                            </div>
                            <div class="mt-5 flex justify-end border-t border-slate-100 pt-4">
                                <button type="button" @click="show = false"
                                        class="rounded-xl px-5 py-2 text-xs font-medium shadow-xs transition cursor-pointer {{ $flashConfig['btnClass'] }}">
                                    OK
                                </button>
                            </div>
                        </div>
                    </div>
                @endif

                @if($errors->any())
                    <div x-data="{ show: true }" x-show="show" class="mb-5 rounded-xl border border-rose-300 bg-rose-50 p-4 text-xs text-rose-900 shadow-2xs">
                        <div class="flex items-center justify-between border-b border-rose-200/80 pb-2 mb-2">
                            <div class="flex items-center gap-2 font-medium uppercase tracking-wider text-rose-900">
                                <svg class="h-4 w-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <span>Please fix the following validation errors:</span>
                            </div>
                            <button @click="show = false" class="text-rose-700 hover:text-rose-900 text-sm cursor-pointer">&times;</button>
                        </div>
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    {{-- Centered Native HTML5 Confirm Modal Dialog --}}
    <dialog id="html5-confirm-dialog" class="fixed inset-0 m-auto backdrop:bg-slate-900/60 backdrop:backdrop-blur-xs rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl max-w-md w-[calc(100%-2rem)] transition-all">
        <div class="p-6">
            <div class="flex items-start gap-4">
                <div id="html5-confirm-icon-bg" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-red-100 text-red-600 shadow-2xs">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                    </svg>
                </div>
                <div class="space-y-1">
                    <h3 id="html5-confirm-title" class="text-base font-semibold text-slate-900">Confirm Action</h3>
                    <p id="html5-confirm-message" class="text-xs text-slate-600 leading-relaxed">Are you sure you want to proceed?</p>
                </div>
            </div>

            <div class="mt-6 flex items-center justify-end gap-2.5 border-t border-slate-100 pt-4">
                <button type="button" id="html5-confirm-cancel-btn" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                    No, Cancel
                </button>
                <button type="button" id="html5-confirm-submit-btn" class="rounded-xl bg-red-600 px-4.5 py-2 text-xs font-extrabold text-white shadow-sm hover:bg-red-700 transition cursor-pointer">
                    Yes, Delete
                </button>
            </div>
        </div>
    </dialog>

    <script>
        window.confirmAction = function(options) {
            const dialog = document.getElementById('html5-confirm-dialog');
            if (!dialog) return Promise.resolve(confirm(options.message || 'Are you sure you want to delete this?'));

            const titleEl = document.getElementById('html5-confirm-title');
            const msgEl = document.getElementById('html5-confirm-message');
            const submitBtn = document.getElementById('html5-confirm-submit-btn');
            const cancelBtn = document.getElementById('html5-confirm-cancel-btn');
            const iconBg = document.getElementById('html5-confirm-icon-bg');

            titleEl.textContent = options.title || 'Confirm Delete';
            msgEl.textContent = options.message || 'Are you sure you want to proceed?';
            submitBtn.textContent = options.confirmText || 'Yes, Delete';
            cancelBtn.textContent = options.cancelText || 'No, Cancel';

            if (options.variant === 'warning') {
                submitBtn.className = 'rounded-xl bg-amber-600 hover:bg-amber-700 px-4.5 py-2 text-xs font-extrabold text-white shadow-sm transition cursor-pointer';
                iconBg.className = 'flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-amber-700 shadow-2xs';
            } else if (options.variant === 'primary') {
                submitBtn.className = 'rounded-xl bg-blue-800 hover:bg-blue-900 px-4.5 py-2 text-xs font-extrabold text-white shadow-sm transition cursor-pointer';
                iconBg.className = 'flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-blue-100 text-blue-800 shadow-2xs';
            } else {
                submitBtn.className = 'rounded-xl bg-red-600 hover:bg-red-700 px-4.5 py-2 text-xs font-extrabold text-white shadow-sm transition cursor-pointer';
                iconBg.className = 'flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-red-100 text-red-600 shadow-2xs';
            }

            if (dialog.open) {
                dialog.close();
            }
            dialog.showModal();

            return new Promise((resolve) => {
                const handleConfirm = () => {
                    cleanup();
                    dialog.close();
                    resolve(true);
                };

                const handleCancel = () => {
                    cleanup();
                    if (dialog.open) dialog.close();
                    resolve(false);
                };

                const handleBackdropClick = (event) => {
                    if (event.target === dialog) {
                        handleCancel();
                    }
                };

                const cleanup = () => {
                    submitBtn.removeEventListener('click', handleConfirm);
                    cancelBtn.removeEventListener('click', handleCancel);
                    dialog.removeEventListener('cancel', handleCancel);
                    dialog.removeEventListener('click', handleBackdropClick);
                };

                submitBtn.addEventListener('click', handleConfirm);
                cancelBtn.addEventListener('click', handleCancel);
                dialog.addEventListener('cancel', handleCancel);
                dialog.addEventListener('click', handleBackdropClick);
            });
        };

        // Global Event Delegation for forms using data-confirm OR any HTTP DELETE form
        document.addEventListener('submit', function(e) {
            const form = e.target;
            if (!form || form.tagName !== 'FORM') return;

            const isDeleteForm = Boolean(form.querySelector('input[name="_method"][value="DELETE"], input[name="_method"][value="delete"]'));
            const message = form.getAttribute('data-confirm') || (isDeleteForm ? 'Are you sure you want to delete this record?' : null);

            if (message && !form.dataset.confirmed) {
                e.preventDefault();
                window.confirmAction({
                    title: form.getAttribute('data-confirm-title') || (isDeleteForm ? 'Confirm Delete' : 'Confirmation Required'),
                    message: message,
                    confirmText: form.getAttribute('data-confirm-btn') || 'Yes, Delete',
                    cancelText: form.getAttribute('data-confirm-cancel') || 'No, Cancel',
                    variant: form.getAttribute('data-confirm-variant') || 'danger'
                }).then((confirmed) => {
                    if (confirmed) {
                        form.dataset.confirmed = "true";
                        form.submit();
                    }
                });
            }
        });

        // Seamless Live Search (AJAX partial DOM update — continuous typing, zero page reload)
        (() => {
            let debounceTimer = null;
            let activeController = null;

            const buildSearchUrl = (form) => {
                const action = form.getAttribute('action') || window.location.pathname;
                const url = new URL(action, window.location.origin);
                const formData = new FormData(form);
                for (const [key, rawVal] of formData.entries()) {
                    const val = typeof rawVal === 'string' ? rawVal.trim() : '';
                    if (val !== '') {
                        url.searchParams.set(key, val);
                    }
                }
                url.searchParams.delete('page');
                url.searchParams.delete('projects_page');
                return url.toString();
            };

            const performLiveSearch = async (form) => {
                const targets = Array.from(document.querySelectorAll('[data-live-results]'));
                if (targets.length === 0) {
                    return false;
                }

                if (activeController) {
                    activeController.abort();
                }
                activeController = new AbortController();

                const url = buildSearchUrl(form);
                targets.forEach((el) => {
                    el.style.transition = 'opacity 120ms ease';
                    el.style.opacity = '0.6';
                });

                try {
                    const res = await fetch(url, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'text/html',
                        },
                        credentials: 'same-origin',
                        signal: activeController.signal,
                    });

                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }

                    const html = await res.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const freshTargets = Array.from(doc.querySelectorAll('[data-live-results]'));

                    if (freshTargets.length !== targets.length) {
                        window.location.assign(url);
                        return true;
                    }

                    targets.forEach((currentEl, idx) => {
                        currentEl.innerHTML = freshTargets[idx].innerHTML;
                        currentEl.style.opacity = '1';
                    });

                    const currentSync = Array.from(document.querySelectorAll('[data-live-sync]'));
                    const freshSync = Array.from(doc.querySelectorAll('[data-live-sync]'));
                    if (currentSync.length === freshSync.length) {
                        currentSync.forEach((el, idx) => {
                            el.innerHTML = freshSync[idx].innerHTML;
                        });
                    }

                    window.history.replaceState({}, '', url);
                    return true;
                } catch (err) {
                    if (err && err.name === 'AbortError') {
                        return true;
                    }
                    targets.forEach((el) => { el.style.opacity = '1'; });
                    return false;
                }
            };

            document.addEventListener('input', (e) => {
                const input = e.target;
                if (!input || !input.matches('form[method="GET"] input[name="search"], form[method="GET"] input[type="search"]')) {
                    return;
                }
                const form = input.form;
                if (!form || !document.querySelector('[data-live-results]')) {
                    return;
                }

                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    performLiveSearch(form);
                }, 220);
            });

            document.addEventListener('submit', (e) => {
                const form = e.target;
                if (!form || form.tagName !== 'FORM') return;
                if ((form.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return;
                if (!form.querySelector('input[name="search"], input[type="search"]')) return;
                if (!document.querySelector('[data-live-results]')) return;

                clearTimeout(debounceTimer);
                e.preventDefault();
                performLiveSearch(form).then((handled) => {
                    if (!handled) {
                        form.submit();
                    }
                });
            });
        })();

        // Auto-submit GET filter dropdowns when explicitly marked with data-auto-submit
        document.addEventListener('change', function(e) {
            const select = e.target;
            if (select.matches('form[method="GET"] select[data-auto-submit]')) {
                if (select.form) {
                    select.form.submit();
                }
            }
        });
    </script>

    @stack('scripts')
</body>
</html>
