<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Request Account — DOLE-CARE</title>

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
            <h1 class="mt-3 text-xl font-black tracking-tight text-slate-900">Request Staff Account</h1>
            <p class="mt-1 text-xs font-medium text-slate-500">Encoder &amp; Viewer requests require administrator approval before access is granted.</p>
        </div>

        <div class="mt-6 rounded-2xl border border-slate-200/80 bg-white p-7 shadow-sm">
            @if(session('error') || $errors->any())
                <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs font-semibold text-red-800 shadow-2xs">
                    <svg class="h-5 w-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('error') ?: $errors->first() }}</span>
                </div>
            @endif

            <form action="{{ route('register.perform') }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label for="reg-name" class="mb-1.5 block text-xs font-bold text-slate-700">Full Name *</label>
                    <input id="reg-name" type="text" name="name" value="{{ old('name') }}" required autofocus placeholder="e.g. Maria Santos"
                           class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                    @error('name')
                        <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="reg-email" class="mb-1.5 block text-xs font-bold text-slate-700">Official Email Address *</label>
                    <input id="reg-email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" placeholder="name@dole-bukidnon.gov.ph"
                           class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                    @error('email')
                        <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="reg-employee-id" class="mb-1.5 block text-xs font-bold text-slate-700">Employee ID</label>
                        <input id="reg-employee-id" type="text" name="employee_id" value="{{ old('employee_id') }}" placeholder="e.g. BUK-2026-042"
                               class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                        @error('employee_id')
                            <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="reg-role" class="mb-1.5 block text-xs font-bold text-slate-700">Requested Role *</label>
                        <select id="reg-role" name="role" required
                                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-900 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20 cursor-pointer">
                            <option value="Encoder" {{ old('role', 'Encoder') === 'Encoder' ? 'selected' : '' }}>Encoder</option>
                            <option value="Viewer" {{ old('role') === 'Viewer' ? 'selected' : '' }}>Viewer</option>
                        </select>
                        @error('role')
                            <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="reg-password" class="mb-1.5 block text-xs font-bold text-slate-700">Password *</label>
                    <input id="reg-password" type="password" name="password" required autocomplete="new-password" placeholder="Min. 8 chars with uppercase, number &amp; symbol"
                           class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                    <p class="mt-1 text-[11px] text-slate-500">Must be at least 8 characters and include uppercase, lowercase, a number, and a special character (e.g. @, #, !, $).</p>
                    @error('password')
                        <p class="mt-1 text-[11px] font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="reg-password-confirmation" class="mb-1.5 block text-xs font-bold text-slate-700">Confirm Password *</label>
                    <input id="reg-password-confirmation" type="password" name="password_confirmation" required autocomplete="new-password" placeholder="Re-enter password"
                           class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-800/20">
                </div>

                <button type="submit"
                        class="w-full rounded-xl bg-blue-800 hover:bg-blue-900 active:scale-[0.98] px-4 py-2.5 text-sm font-bold text-white shadow-xs transition cursor-pointer">
                    Submit Account Request
                </button>
            </form>

            <div class="mt-5 border-t border-slate-100 pt-4 text-center text-xs text-slate-600">
                Already have an approved account?
                <a href="{{ route('login') }}" class="ml-1 font-bold text-blue-800 hover:underline">
                    Back to Sign In
                </a>
                <p class="mt-2.5 text-[10px] leading-relaxed text-slate-400">
                    Data Privacy Notice (RA 10173): Submitted staff details are used solely for DOLE-CARE access verification and audit logging.
                </p>
            </div>
        </div>
    </div>
</body>
</html>
