<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Curve x GHL Sync')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: { curveNavy: '#0b2239', curveOrange: '#f26522' } } } };
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'],'build')
</head>

<body class="bg-slate-100 text-slate-900 antialiased">
    <div class="min-h-screen flex">
        {{-- Left Dark Sidebar --}}
        <aside class="w-64 shrink-0 bg-[#0b2239] text-white flex flex-col justify-between min-h-screen">
            <div>
                {{-- Brand Header --}}
                <div class="p-4 border-b border-white/10 flex items-center gap-3">
                    <span class="w-9 h-9 rounded-lg bg-[#f26522] text-white font-bold text-sm flex items-center justify-center shrink-0">
                        C
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-white truncate">Curve x GHL Sync</p>
                        <p class="text-xs text-slate-400 truncate">Dr. Ricardo Chang DDS</p>
                    </div>
                </div>

                {{-- Navigation Links --}}
                <nav class="p-3 space-y-1 text-sm font-medium">
                    <a href="{{ Route::has('dashboard') ? route('dashboard') : '/dashboard' }}"
                        class="flex items-center justify-between px-3 py-2.5 rounded-lg transition {{ request()->routeIs('dashboard') ? 'bg-[#f26522] text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                        <span>Dashboard</span>
                    </a>

                    <a href="{{ Route::has('appointments.index') ? route('appointments.index') : '/appointments' }}"
                        class="flex items-center justify-between px-3 py-2.5 rounded-lg transition {{ request()->routeIs('appointments.*') ? 'bg-[#f26522] text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                        <span>Appointments</span>
                        @if (isset($sidebarCounts['appointments']))
                            <span class="px-2 py-0.5 text-xs rounded bg-white/10 text-slate-200">
                                {{ number_format($sidebarCounts['appointments']) }}
                            </span>
                        @endif
                    </a>

                    <a href="{{ Route::has('patients.index') ? route('patients.index') : '/patients' }}"
                        class="flex items-center justify-between px-3 py-2.5 rounded-lg transition {{ request()->routeIs('patients.*') ? 'bg-[#f26522] text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                        <span>Patients</span>
                        @if (isset($sidebarCounts['patients']))
                            <span class="px-2 py-0.5 text-xs rounded bg-white/10 text-slate-200">
                                {{ number_format($sidebarCounts['patients']) }}
                            </span>
                        @endif
                    </a>

                    <a href="{{ Route::has('operatories.index') ? route('operatories.index') : '/operatories' }}"
                        class="flex items-center justify-between px-3 py-2.5 rounded-lg transition {{ request()->routeIs('operatories.*') ? 'bg-[#f26522] text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                        <span>Operatories</span>
                        @if (isset($sidebarCounts['operatories']))
                            <span class="px-2 py-0.5 text-xs rounded bg-white/10 text-slate-200">
                                {{ number_format($sidebarCounts['operatories']) }}
                            </span>
                        @endif
                    </a>
                </nav>
            </div>

            {{-- Sidebar Footer: Sync Status, User Info & Logout --}}
            <div class="mt-auto p-4 border-t border-white/10 space-y-3">
                <div class="flex items-center justify-between text-xs">
                    <span class="text-slate-400">Sync Status</span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 font-medium">
                        Active
                    </span>
                </div>

                <div class="pt-3 border-t border-white/10 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-white truncate">
                            {{ auth()->user()->name ?? auth()->user()->first_name ?? 'Admin' }}
                        </p>
                        <p class="text-[11px] text-slate-400 truncate">
                            {{ auth()->user()->email ?? 'admin@curveghlsync.com' }}
                        </p>
                    </div>

                    <form method="POST" action="{{ Route::has('logout') ? route('logout') : '/logout' }}">
                        @csrf
                        <button
                            type="submit"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-[#f26522] hover:bg-[#d95516] text-white transition cursor-pointer shrink-0"
                        >
                            Logout
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Main Content Area --}}
        <div class="flex-1 min-w-0 flex flex-col">
            <main class="flex-1 p-6">
                @if (session('status'))
                    <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-4 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800">
                        {{ $errors->first() }}
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>

</html>