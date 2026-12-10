<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Sign In - Curve x GHL Sync')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: { curveNavy: '#0b2239', curveOrange: '#f26522' } } } };
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <div class="min-h-screen grid lg:grid-cols-2">
        {{-- Left Brand Panel --}}
        <div class="hidden lg:flex flex-col justify-between bg-[#0b2239] text-white p-12 relative overflow-hidden">
            <div class="relative z-10 flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl bg-[#f26522] text-white font-bold text-base flex items-center justify-center shadow-lg shadow-[#f26522]/30">
                    C
                </span>
                <div>
                    <p class="text-base font-bold tracking-tight text-white">Curve x GHL Sync</p>
                    <p class="text-xs text-slate-400">Curve Dental &amp; GoHighLevel Portal</p>
                </div>
            </div>

            <div class="relative z-10 max-w-md space-y-5">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-medium bg-white/10 text-orange-300 border border-white/10">
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    Automated Clinic Sync
                </span>

                <h1 class="text-3xl font-bold leading-tight text-white">
                    Appointments, patients, and operatories sync—all in one place.
                </h1>

                <p class="text-sm text-slate-300 leading-relaxed">
                    Sign in to monitor Curve Dental synchronization status, inspect records, and manage integration settings securely.
                </p>

                <div class="pt-2 grid grid-cols-2 gap-3 text-xs">
                    <div class="rounded-xl bg-white/5 border border-white/10 p-3.5">
                        <p class="text-slate-400">Appointments &amp; Patients</p>
                        <p class="mt-1 font-semibold text-white">Real-time GHL Mapping</p>
                    </div>
                    <div class="rounded-xl bg-white/5 border border-white/10 p-3.5">
                        <p class="text-slate-400">Admin Access</p>
                        <p class="mt-1 font-semibold text-white">Role-protected Session</p>
                    </div>
                </div>
            </div>

            <div class="relative z-10 text-xs text-slate-400">
                &copy; {{ date('Y') }} Curve x GHL Sync. All rights reserved.
            </div>
        </div>

        {{-- Right Login Form Panel --}}
        <div class="flex items-center justify-center p-6 sm:p-10">
            @yield('content')
        </div>
    </div>
</body>

</html>