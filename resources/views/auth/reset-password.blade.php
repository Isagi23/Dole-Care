<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset Password — DOLE-CARE</title>

    <link rel="icon" type="image/png" href="{{ asset('logo dole.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('logo dole.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col justify-center bg-background font-sans text-foreground antialiased">
    <div class="relative z-10 sm:mx-auto sm:w-full sm:max-w-md px-4 py-8">
        <div class="text-center">
            <div class="inline-block rounded-2xl bg-white p-3 shadow-xs border border-border">
                <img src="{{ asset('logo dole.png') }}" alt="DOLE Official Logo" class="h-14 w-14 object-contain">
            </div>
            <h1 class="mt-3 text-2xl font-bold tracking-tight text-foreground">Set New Password</h1>
            <p class="mt-1 text-xs font-medium text-muted-foreground">
                Choose a new password for your DOLE-CARE account. All active sessions will be signed out for security.
            </p>
        </div>

        <div class="mt-6 rounded-2xl border border-border bg-white p-7 shadow-xs">
            @if(session('error') || $errors->any())
                <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-[#CE1126]/25 bg-[#FDF1F2] p-3.5 text-xs font-medium text-[#CE1126]">
                    <svg class="h-5 w-5 text-[#CE1126] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ session('error') ?: $errors->first() }}</span>
                </div>
            @endif

            <form action="{{ route('password.store') }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <div>
                    <label for="reset-email" class="mb-1.5 block text-xs font-semibold text-slate-700">Email Address</label>
                    <input id="reset-email" type="email" name="email" value="{{ old('email', $email) }}" required readonly
                           class="w-full rounded-xl border border-input bg-muted/40 px-4 py-2.5 text-sm text-slate-700">
                    @error('email')<p class="mt-1 text-[11px] font-medium text-[#CE1126]">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="reset-password" class="mb-1.5 block text-xs font-semibold text-slate-700">New Password</label>
                    <input id="reset-password" type="password" name="password" required autofocus autocomplete="new-password" placeholder="Min. 8 characters"
                           class="w-full rounded-xl border {{ $errors->has('password') ? 'border-[#CE1126]' : 'border-input' }} bg-white px-4 py-2.5 text-sm text-foreground">
                    @error('password')<p class="mt-1 text-[11px] font-medium text-[#CE1126]">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="reset-password-confirm" class="mb-1.5 block text-xs font-semibold text-slate-700">Confirm New Password</label>
                    <input id="reset-password-confirm" type="password" name="password_confirmation" required autocomplete="new-password" placeholder="Re-enter new password"
                           class="w-full rounded-xl border border-input bg-white px-4 py-2.5 text-sm text-foreground">
                </div>

                <button type="submit"
                        class="w-full rounded-xl bg-[#0038A8] hover:bg-[#00297A] active:scale-[0.98] px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition cursor-pointer">
                    Reset Password
                </button>
            </form>

            <div class="mt-5 text-center text-xs text-slate-600">
                <a href="{{ route('login') }}" class="font-semibold text-[#0038A8] hover:underline">Back to Sign In</a>
            </div>
        </div>
    </div>
</body>
</html>
