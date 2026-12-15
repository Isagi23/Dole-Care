<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign In — DOLE-CARE</title>
    
    {{-- Official DOLE Favicon / Web Icon & Desktop App Manifest --}}
    <link rel="icon" type="image/png" href="{{ asset('dole-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('dole-logo.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1e3a8a">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col justify-center bg-slate-50 font-sans text-slate-900 antialiased selection:bg-blue-800 selection:text-white">
    <div class="relative z-10 sm:mx-auto sm:w-full sm:max-w-md px-4 py-8">
        {{-- Official DOLE Logo Header --}}
        <div class="text-center">
            <div class="inline-block rounded-2xl bg-white p-2.5 shadow-xs border border-slate-200/80">
                <img src="{{ asset('dole-logo.png') }}" alt="DOLE Official Logo" class="h-16 w-16 object-contain rounded-xl bg-white">
            </div>
            <h2 class="mt-4 text-2xl font-black tracking-tight text-slate-900">DOLE-CARE</h2>
            <p class="mt-1 text-xs font-bold text-blue-800">Comprehensive Assistance and Resource Eligibility System</p>
        </div>

        {{-- Login Card --}}
        <div class="mt-6 rounded-2xl border border-slate-200/80 bg-white p-8 shadow-sm">
            @if(session('error') || $errors->any())
                <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs font-semibold text-red-800 shadow-2xs">
                    <svg class="h-5 w-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('error') ?: $errors->first() }}</span>
                </div>
            @endif

            @if(session('warning'))
                <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs font-semibold text-amber-900 shadow-2xs">
                    <svg class="h-5 w-5 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                    <span>{{ session('warning') }}</span>
                </div>
            @endif

            @if(session('status'))
                <div class="mb-5 flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs font-semibold text-emerald-800 shadow-2xs">
                    <svg class="h-5 w-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            <form action="{{ route('login') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="login-email" class="mb-1.5 block text-xs font-bold text-slate-700">Email Address</label>
                    <input id="login-email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                           placeholder="staff@dole-bukidnon.gov.ph"
                           class="w-full rounded-xl border {{ $errors->has('email') ? 'border-red-400 bg-red-50/30 focus:border-red-600 focus:ring-red-600/20' : 'border-slate-300 bg-white focus:border-blue-800 focus:ring-blue-800/20' }} px-4 py-2.5 text-sm text-slate-900 placeholder-slate-400 transition-colors focus:outline-none focus:ring-2">
                    @error('email')
                        <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div x-data="{ showPass: false }">
                    <div class="mb-1.5 flex items-center justify-between">
                        <label for="login-password" class="block text-xs font-bold text-slate-700">Password</label>
                        <a href="{{ route('password.request') }}" class="text-xs font-semibold text-blue-800 hover:underline">
                            Forgot password?
                        </a>
                    </div>
                    <div class="relative">
                        <input id="login-password" :type="showPass ? 'text' : 'password'" name="password" required autocomplete="current-password" placeholder="••••••••"
                               class="w-full rounded-xl border {{ $errors->has('password') ? 'border-red-400 bg-red-50/30 focus:border-red-600 focus:ring-red-600/20' : 'border-slate-300 bg-white focus:border-blue-800 focus:ring-blue-800/20' }} px-4 py-2.5 pr-11 text-sm text-slate-900 placeholder-slate-400 transition-colors focus:outline-none focus:ring-2">
                        <button type="button" @click="showPass = !showPass" class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-blue-800 focus:outline-none transition-colors cursor-pointer" tabindex="-1" aria-label="Toggle password visibility">
                            {{-- Eye icon (Hidden state) --}}
                            <svg x-show="!showPass" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            {{-- Eye slash icon (Visible state) --}}
                            <svg x-show="showPass" x-cloak class="h-5 w-5 text-blue-800" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>
                    @error('password')
                        <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-between text-xs pt-0.5">
                    <label class="flex items-center gap-2 cursor-pointer text-slate-600 font-semibold select-none">
                        <input type="checkbox" name="remember" class="rounded border-slate-300 bg-slate-50 text-blue-800 focus:ring-blue-800/20">
                        Remember me
                    </label>
                </div>

                <button type="submit"
                        class="w-full rounded-xl bg-blue-800 hover:bg-blue-900 active:scale-[0.98] px-4 py-2.5 text-sm font-bold text-white shadow-xs transition-[background-color,transform] cursor-pointer">
                    Sign In to Portal
                </button>
            </form>

            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-center text-xs text-slate-600">
                Need an Encoder or Viewer account?
                <a href="{{ route('register') }}" class="ml-1 font-bold text-blue-800 hover:underline">
                    Request Account
                </a>
            </div>

            <div class="mt-5 border-t border-slate-100 pt-4 text-center text-[11px] font-semibold text-slate-500">
                <p>DOLE-CARE &middot; Department of Labor and Employment — Bukidnon Field Office</p>
                <p class="mt-1.5 text-[10px] font-normal leading-relaxed text-slate-400">
                    Authorized personnel only. Personal beneficiary data is protected under Republic Act No. 10173 (Data Privacy Act of 2012) and all portal activity is recorded in the system audit trail.
                </p>
            </div>
        </div>
    </div>
</body>
</html>
