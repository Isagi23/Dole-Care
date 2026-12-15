<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot Password — DOLE-CARE</title>

    <link rel="icon" type="image/png" href="{{ asset('dole-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('dole-logo.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col justify-center bg-slate-50 font-sans text-slate-900 antialiased selection:bg-blue-800 selection:text-white">
    <div class="relative z-10 sm:mx-auto sm:w-full sm:max-w-md px-4 py-8">
        <div class="text-center">
            <div class="inline-block rounded-2xl bg-white p-2.5 shadow-xs border border-slate-200/80">
                <img src="{{ asset('dole-logo.png') }}" alt="DOLE Official Logo" class="h-14 w-14 object-contain rounded-xl bg-white">
            </div>
            <h1 class="mt-3 text-xl font-black tracking-tight text-slate-900">Forgot Password</h1>
            <p class="mt-1 text-xs font-medium text-slate-500">Enter your registered email address and we will send a single-use reset link valid for 30 minutes.</p>
        </div>

        <div class="mt-6 rounded-2xl border border-slate-200/80 bg-white p-7 shadow-sm">
            @if(session('error') || $errors->any())
                <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs font-semibold text-red-800 shadow-2xs">
                    <svg class="h-5 w-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('error') ?: $errors->first() }}</span>
                </div>
            @endif

            @if(session('status'))
                <div class="mb-5 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs font-semibold text-emerald-800 shadow-2xs">
                    <svg class="h-5 w-5 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            <form action="{{ route('password.email') }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label for="forgot-email" class="mb-1.5 block text-xs font-bold text-slate-700">Email Address</label>
                    <input id="forgot-email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="staff@dole-bukidnon.gov.ph"
                           class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                    @error('email')
                        <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit"
                        class="w-full rounded-xl bg-blue-800 hover:bg-blue-900 active:scale-[0.98] px-4 py-2.5 text-sm font-bold text-white shadow-xs transition cursor-pointer">
                    Email Password Reset Link
                </button>
            </form>

            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-center text-xs text-slate-600">
                Working offline without email?
                <a href="{{ route('password.offline') }}" class="ml-1 font-bold text-blue-800 hover:underline">
                    Use Admin Recovery Code
                </a>
            </div>

            <div class="mt-5 border-t border-slate-100 pt-4 text-center text-xs text-slate-600">
                <a href="{{ route('login') }}" class="font-bold text-blue-800 hover:underline">
                    &larr; Back to Sign In
                </a>
            </div>
        </div>
    </div>
</body>
</html>
