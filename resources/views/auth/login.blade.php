<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign In — DOLE-CARE</title>

    <link rel="icon" type="image/png" href="{{ asset('logo dole.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('logo dole.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="relative min-h-full overflow-x-hidden bg-[#F8F9FB] font-sans text-slate-900 antialiased">
    {{-- Crisp Architectural Drafting Backdrop --}}
    <svg class="pointer-events-none fixed inset-0 h-full w-full select-none" aria-hidden="true" preserveAspectRatio="xMidYMid slice" viewBox="0 0 1440 900" fill="none">
        <defs>
            <marker id="draft-arrow" viewBox="0 0 8 8" refX="6" refY="4" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M1 1.5L6.5 4L1 6.5" stroke="#94A3B8" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
            </marker>
        </defs>

        {{-- Top-left concentric compass arcs & technical dimension lines --}}
        <g stroke="#CBD5E1" stroke-width="1.15">
            <circle cx="0" cy="0" r="215"/>
            <circle cx="0" cy="0" r="142"/>
            <circle cx="0" cy="0" r="78" stroke-dasharray="4 5"/>
            <line x1="0" y1="92" x2="365" y2="92" marker-end="url(#draft-arrow)"/>
            <line x1="56" y1="125" x2="56" y2="420" marker-start="url(#draft-arrow)" marker-end="url(#draft-arrow)"/>
            <line x1="12" y1="12" x2="176" y2="176"/>
            <line x1="286" y1="0" x2="286" y2="92" stroke-dasharray="3 4"/>
            {{-- Precision tick marks on left axis --}}
            <line x1="48" y1="210" x2="64" y2="210"/>
            <line x1="48" y1="305" x2="64" y2="305"/>
            <line x1="185" y1="86" x2="185" y2="98"/>
        </g>

        {{-- Top-center geometric compass arc & reference axes --}}
        <g stroke="#CBD5E1" stroke-width="1.15">
            <circle cx="650" cy="0" r="126"/>
            <circle cx="650" cy="0" r="74" stroke-dasharray="4 5"/>
            <line x1="650" y1="0" x2="650" y2="215" marker-end="url(#draft-arrow)"/>
            <line x1="555" y1="142" x2="775" y2="142" marker-end="url(#draft-arrow)"/>
            <line x1="555" y1="0" x2="618" y2="128" stroke-dasharray="3 4"/>
        </g>

        {{-- Top-right dot matrix grid & diagonal hatch strip --}}
        <g fill="#94A3B8" opacity="0.55">
            <circle cx="1150" cy="44" r="1.5"/><circle cx="1172" cy="44" r="1.5"/><circle cx="1194" cy="44" r="1.5"/><circle cx="1216" cy="44" r="1.5"/><circle cx="1238" cy="44" r="1.5"/><circle cx="1260" cy="44" r="1.5"/><circle cx="1282" cy="44" r="1.5"/><circle cx="1304" cy="44" r="1.5"/>
            <circle cx="1150" cy="66" r="1.5"/><circle cx="1172" cy="66" r="1.5"/><circle cx="1194" cy="66" r="1.5"/><circle cx="1216" cy="66" r="1.5"/><circle cx="1238" cy="66" r="1.5"/><circle cx="1260" cy="66" r="1.5"/><circle cx="1282" cy="66" r="1.5"/><circle cx="1304" cy="66" r="1.5"/>
            <circle cx="1150" cy="88" r="1.5"/><circle cx="1172" cy="88" r="1.5"/><circle cx="1194" cy="88" r="1.5"/><circle cx="1216" cy="88" r="1.5"/><circle cx="1238" cy="88" r="1.5"/><circle cx="1260" cy="88" r="1.5"/><circle cx="1282" cy="88" r="1.5"/><circle cx="1304" cy="88" r="1.5"/>
            <circle cx="1150" cy="110" r="1.5"/><circle cx="1172" cy="110" r="1.5"/><circle cx="1194" cy="110" r="1.5"/><circle cx="1216" cy="110" r="1.5"/><circle cx="1238" cy="110" r="1.5"/><circle cx="1260" cy="110" r="1.5"/><circle cx="1282" cy="110" r="1.5"/><circle cx="1304" cy="110" r="1.5"/>
            <circle cx="1150" cy="132" r="1.5"/><circle cx="1172" cy="132" r="1.5"/><circle cx="1194" cy="132" r="1.5"/><circle cx="1216" cy="132" r="1.5"/><circle cx="1238" cy="132" r="1.5"/><circle cx="1260" cy="132" r="1.5"/><circle cx="1282" cy="132" r="1.5"/><circle cx="1304" cy="132" r="1.5"/>
        </g>
        <g stroke="#94A3B8" stroke-width="1.2" opacity="0.65">
            <line x1="1276" y1="224" x2="1288" y2="200"/><line x1="1286" y1="224" x2="1298" y2="200"/><line x1="1296" y1="224" x2="1308" y2="200"/><line x1="1306" y1="224" x2="1318" y2="200"/><line x1="1316" y1="224" x2="1328" y2="200"/><line x1="1326" y1="224" x2="1338" y2="200"/><line x1="1336" y1="224" x2="1348" y2="200"/><line x1="1346" y1="224" x2="1358" y2="200"/><line x1="1356" y1="224" x2="1368" y2="200"/>
        </g>

        {{-- Right-edge drafting ruler lines & dimension guides --}}
        <g stroke="#CBD5E1" stroke-width="1.15">
            <line x1="1215" y1="305" x2="1440" y2="305" marker-start="url(#draft-arrow)"/>
            <line x1="1386" y1="275" x2="1386" y2="735" marker-start="url(#draft-arrow)" marker-end="url(#draft-arrow)"/>
            <line x1="1225" y1="535" x2="1440" y2="535" stroke-dasharray="4 5"/>
            <line x1="1378" y1="420" x2="1394" y2="420"/>
            <line x1="1378" y1="620" x2="1394" y2="620"/>
        </g>

        {{-- Bottom-left layered organic contour waves --}}
        <g stroke="#CBD5E1" stroke-width="1.15">
            <path d="M-20 580 C 65 635, 85 725, 165 805 C 205 845, 240 875, 275 920"/>
            <path d="M-20 615 C 55 670, 72 755, 142 830 C 178 868, 208 890, 232 920"/>
            <path d="M-20 650 C 45 705, 60 785, 120 855 C 150 888, 172 902, 190 920"/>
            <path d="M-20 685 C 35 738, 48 812, 98 875 C 122 902, 138 912, 150 920"/>
            <path d="M-20 720 C 25 768, 36 836, 76 892 C 92 910, 102 916, 112 920"/>
        </g>

        {{-- Bottom-right concentric drafting circle & baseline --}}
        <g stroke="#CBD5E1" stroke-width="1.15">
            <circle cx="1015" cy="900" r="150"/>
            <circle cx="1015" cy="900" r="98" stroke-dasharray="4 5"/>
            <line x1="1150" y1="842" x2="1440" y2="842" marker-start="url(#draft-arrow)"/>
        </g>

        {{-- Fine registration crosshairs (+) & subtle coordinate dots --}}
        <g stroke="#94A3B8" stroke-width="1.25" opacity="0.75">
            <line x1="600" y1="54" x2="614" y2="54"/><line x1="607" y1="47" x2="607" y2="61"/>
            <line x1="1116" y1="212" x2="1130" y2="212"/><line x1="1123" y1="205" x2="1123" y2="219"/>
            <line x1="60" y1="566" x2="74" y2="566"/><line x1="67" y1="559" x2="67" y2="573"/>
            <line x1="652" y1="760" x2="666" y2="760"/><line x1="659" y1="753" x2="659" y2="767"/>
        </g>
        <g fill="#CBD5E1">
            <circle cx="56" cy="92" r="3"/>
            <circle cx="650" cy="142" r="3"/>
            <circle cx="1386" cy="305" r="3"/>
        </g>
    </svg>

    {{-- Main Split-Screen Container with Generous Breathing Room Between Form & SVG --}}
    <main class="relative z-10 mx-auto grid min-h-screen max-w-[1320px] grid-cols-1 items-center gap-12 px-6 py-10 sm:px-10 lg:grid-cols-12 lg:gap-20 lg:px-14 xl:gap-28">
        {{-- Left Column: Official DOLE Header + Clean Pure-White Login Card --}}
        <section class="flex flex-col items-center lg:col-span-5">
            {{-- Official DOLE Logo & Title Lockup --}}
            <div class="flex flex-col items-center text-center">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-16 w-16 items-center justify-center rounded-2xl border border-slate-200 bg-white p-2 shadow-xs">
                        <img src="{{ asset('logo dole.png') }}" alt="DOLE Official Seal" class="h-12 w-12 object-contain">
                    </div>
                    <div class="text-left">
                        <span class="block text-xs font-semibold uppercase tracking-[0.14em] text-[#0038A8]">DOLE Bukidnon</span>
                        <span class="block text-2xl font-bold tracking-tight text-slate-900 leading-none mt-0.5">DOLE-CARE</span>
                        <span class="block text-xs font-medium text-slate-500 mt-1">TUPAD Duplication &amp; Registry</span>
                    </div>
                </div>

                <h1 class="mt-6 text-2xl font-bold tracking-tight text-slate-900">Sign in to DOLE-CARE</h1>
                <p class="mt-1.5 text-sm text-slate-500">
                    Manage TUPAD beneficiary masterlists and verification queues
                </p>
            </div>

            {{-- Clean White Login Card (Top Color Bar Removed) --}}
            <div class="mt-6 w-full max-w-[404px] rounded-2xl border border-slate-200 bg-white p-7 shadow-[0_14px_34px_-14px_rgba(15,23,42,0.08)] sm:p-8">
                @if(session('error') || $errors->any())
                    <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-[#CE1126]/25 bg-[#FDF1F2] p-3.5 text-xs font-medium text-[#CE1126]">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-[#CE1126]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>{{ session('error') ?: $errors->first() }}</span>
                    </div>
                @endif

                @if(session('warning'))
                    <div role="alert" class="mb-5 flex items-start gap-2.5 rounded-xl border border-[#FCD116]/80 bg-[#FEF9E2] p-3.5 text-xs font-medium text-[#8A6100]">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-[#B47E00]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                        </svg>
                        <span>{{ session('warning') }}</span>
                    </div>
                @endif

                @if(session('status'))
                    <div class="mb-5 flex items-start gap-2.5 rounded-xl border border-[#059669]/25 bg-[#ECFDF5] p-3.5 text-xs font-medium text-[#059669]">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-[#059669]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>{{ session('status') }}</span>
                    </div>
                @endif

                <form action="{{ route('login') }}" method="POST" class="space-y-4">
                    @csrf

                    {{-- Email Input with Leading Envelope Icon --}}
                    <div>
                        <label for="login-email" class="mb-1.5 block text-xs font-semibold text-slate-700">Email Address</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/>
                                </svg>
                            </span>
                            <input id="login-email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                                   placeholder="staff@dole-bukidnon.gov.ph"
                                   class="w-full rounded-xl border {{ $errors->has('email') ? 'border-[#CE1126] bg-[#FDF1F2]/40' : 'border-slate-300 bg-white' }} py-2.5 pl-10 pr-4 text-sm text-slate-900 placeholder:text-slate-400 transition-colors">
                        </div>
                        @error('email')
                            <p class="mt-1 text-xs font-medium text-[#CE1126]">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Password Input with Leading Lock Icon, Right Forgot Link & Eye Toggle --}}
                    <div x-data="{ showPass: false }">
                        <div class="mb-1.5 flex items-center justify-between">
                            <label for="login-password" class="block text-xs font-semibold text-slate-700">Password</label>
                            <a href="{{ route('password.request') }}" class="text-xs font-medium text-[#0038A8] hover:underline">
                                Forgot?
                            </a>
                        </div>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/>
                                </svg>
                            </span>
                            <input id="login-password" :type="showPass ? 'text' : 'password'" name="password" required autocomplete="current-password"
                                   placeholder="Enter your password"
                                   class="w-full rounded-xl border {{ $errors->has('password') ? 'border-[#CE1126] bg-[#FDF1F2]/40' : 'border-slate-300 bg-white' }} py-2.5 pl-10 pr-11 text-sm text-slate-900 placeholder:text-slate-400 transition-colors">
                            <button type="button" @click="showPass = !showPass"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 transition-colors hover:text-[#0038A8] focus:outline-none cursor-pointer"
                                    tabindex="-1" aria-label="Toggle password visibility">
                                <svg x-show="!showPass" class="h-4.5 w-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.638 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <svg x-show="showPass" x-cloak style="display: none;" class="h-4.5 w-4.5 text-[#0038A8]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                </svg>
                            </button>
                        </div>
                        @error('password')
                            <p class="mt-1 text-xs font-medium text-[#CE1126]">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Remember Me --}}
                    <div class="flex items-center justify-between pt-0.5 text-xs">
                        <label class="flex cursor-pointer select-none items-center gap-2 font-medium text-slate-600">
                            <input type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 text-[#0038A8] focus:ring-[#0038A8]/25">
                            <span>Remember me</span>
                        </label>
                    </div>

                    {{-- Primary Sign In CTA Button --}}
                    <button type="submit"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#0038A8] px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-[#00297A] active:scale-[0.99] cursor-pointer">
                        <span>Sign in</span>
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                        </svg>
                    </button>
                </form>

                {{-- Create / Request Account Footer Link --}}
                <div class="mt-5 border-t border-slate-200 pt-4 text-center text-xs text-slate-500">
                    New here?
                    <a href="{{ route('register') }}" class="ml-1 font-semibold text-[#0038A8] hover:underline">
                        Request an account
                    </a>
                </div>
            </div>

            <p class="mt-5 text-center text-xs text-slate-400">
                Department of Labor and Employment &middot; Bukidnon Field Office
            </p>
        </section>

        {{-- Right Column: Animated Duotone Isometric Kanban Board + Archive Folder Box Scene --}}
        <section class="hidden items-center justify-end lg:col-span-7 lg:flex lg:pl-8 xl:pl-12" aria-label="DOLE-CARE verification board and beneficiary archive box illustration">
            <div class="w-full max-w-[600px]">
                <img src="{{ asset('images/dole-login-isometric.svg') }}?v={{ filemtime(public_path('images/dole-login-isometric.svg')) }}"
                     alt="DOLE-CARE verification board, archive folder box, ID card, and padlock"
                     class="h-auto w-full select-none drop-shadow-[0_18px_36px_rgba(0,56,168,0.07)]">
            </div>
        </section>
    </main>
</body>
</html>
