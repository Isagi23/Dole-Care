<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Request Account — DOLE-CARE</title>

    <link rel="icon" type="image/png" href="{{ asset('logo dole.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('logo dole.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col justify-center bg-slate-50 font-sans text-slate-900 antialiased">
    <div class="relative z-10 sm:mx-auto sm:w-full sm:max-w-lg px-4 py-8">
        <div class="text-center">
            <div class="inline-block rounded-2xl bg-white p-3 shadow-xs border border-slate-200">
                <img src="{{ asset('logo dole.png') }}" alt="DOLE Official Logo" class="h-14 w-14 object-contain">
            </div>
            <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900">Request Staff Account</h1>
            <p class="mt-1 text-xs font-medium text-slate-500">
                Register as an <strong class="text-slate-900">Encoder</strong> or <strong class="text-slate-900">Viewer</strong>. An administrator will review and approve your access.
            </p>
        </div>

        <div class="mt-6 rounded-2xl border border-slate-200 bg-white p-7 shadow-xs">
            @if(session('error') || $errors->any())
                <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-[#CE1126]/25 bg-[#FDF1F2] p-3.5 text-xs font-medium text-[#CE1126]">
                    <svg class="h-5 w-5 text-[#CE1126] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('error') ?: $errors->first() }}</span>
                </div>
            @endif

            <form action="{{ route('register.perform') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="reg-name" class="mb-1.5 block text-xs font-semibold text-slate-700">Full Name *</label>
                    <input id="reg-name" type="text" name="name" value="{{ old('name') }}" required autofocus placeholder="e.g. Maria Clara Santos"
                           class="w-full rounded-xl border {{ $errors->has('name') ? 'border-[#CE1126]' : 'border-slate-300' }} bg-white px-4 py-2.5 text-sm text-slate-900">
                    @error('name')<p class="mt-1 text-[11px] font-medium text-[#CE1126]">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="reg-email" class="mb-1.5 block text-xs font-semibold text-slate-700">Email Address *</label>
                    <input id="reg-email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" placeholder="staff@dole-bukidnon.gov.ph"
                           class="w-full rounded-xl border {{ $errors->has('email') ? 'border-[#CE1126]' : 'border-slate-300' }} bg-white px-4 py-2.5 text-sm text-slate-900">
                    @error('email')<p class="mt-1 text-[11px] font-medium text-[#CE1126]">{{ $message }}</p>@enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="reg-employee-id" class="mb-1.5 block text-xs font-semibold text-slate-700">Employee ID <span class="font-normal text-slate-500">(optional)</span></label>
                        <input id="reg-employee-id" type="text" name="employee_id" value="{{ old('employee_id') }}" placeholder="e.g. BUK-2026-042"
                               class="w-full rounded-xl border {{ $errors->has('employee_id') ? 'border-[#CE1126]' : 'border-slate-300' }} bg-white px-4 py-2.5 text-sm text-slate-900">
                        @error('employee_id')<p class="mt-1 text-[11px] font-medium text-[#CE1126]">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="reg-role" class="mb-1.5 block text-xs font-semibold text-slate-700">Requested Role *</label>
                        <select id="reg-role" name="role" required
                                class="w-full rounded-xl border {{ $errors->has('role') ? 'border-[#CE1126]' : 'border-slate-300' }} bg-white px-3.5 py-2.5 text-sm font-medium text-slate-900 cursor-pointer">
                            <option value="">Select role...</option>
                            @foreach($roles as $roleOption)
                                <option value="{{ $roleOption }}" {{ old('role') === $roleOption ? 'selected' : '' }}>{{ $roleOption }}</option>
                            @endforeach
                        </select>
                        @error('role')<p class="mt-1 text-[11px] font-medium text-[#CE1126]">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="reg-password" class="mb-1.5 block text-xs font-semibold text-slate-700">Password *</label>
                        <input id="reg-password" type="password" name="password" required autocomplete="new-password" placeholder="Min. 8 chars + special character"
                               class="w-full rounded-xl border {{ $errors->has('password') ? 'border-[#CE1126]' : 'border-slate-300' }} bg-white px-4 py-2.5 text-sm text-slate-900">
                        <p class="mt-1 text-[11px] text-slate-500">Must be at least 8 characters with a special character (e.g. @, #, !, $).</p>
                        @error('password')<p class="mt-1 text-[11px] font-medium text-[#CE1126]">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="reg-password-confirm" class="mb-1.5 block text-xs font-semibold text-slate-700">Confirm Password *</label>
                        <input id="reg-password-confirm" type="password" name="password_confirmation" required autocomplete="new-password" placeholder="Re-enter password"
                               class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900">
                    </div>
                </div>

                <button type="submit"
                        class="w-full rounded-xl bg-[#0038A8] hover:bg-[#00297A] active:scale-[0.98] px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition cursor-pointer">
                    Submit Account Request
                </button>
            </form>

            <div class="mt-5 text-center text-xs text-slate-600">
                Already have an approved account?
                <a href="{{ route('login') }}" class="font-semibold text-[#0038A8] hover:underline ml-1">Back to Sign In</a>
            </div>
        </div>
    </div>
</body>
</html>
