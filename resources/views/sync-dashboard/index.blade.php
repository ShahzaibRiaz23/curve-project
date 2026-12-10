<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Curve x GHL Sync Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        curveNavy: '#0b2239',
                        curveNavyLight: '#163656',
                        curveOrange: '#f26522',
                        curveOrangeHover: '#d95314',
                    }
                }
            }
        }
    </script>
</head>

<body class="bg-slate-100 text-curveNavy min-h-screen antialiased">
    <div class="min-h-screen flex">

        {{-- Left Sidebar --}}
        <aside class="w-64 shrink-0 bg-curveNavy text-white flex flex-col justify-between h-screen sticky top-0 overflow-y-auto">
            <div>
                <div class="px-5 py-5 border-b border-white/10 flex items-center gap-3">
                    <span
                        class="w-9 h-9 rounded-lg bg-curveOrange text-white font-bold flex items-center justify-center text-base">
                        C
                    </span>
                    <div class="min-w-0">
                        <p class="font-bold text-sm leading-tight truncate">Curve x GHL Sync</p>
                        <p class="text-[11px] text-slate-300 truncate mt-0.5">{{ $calendarOwnerName ?? '—' }}</p>
                    </div>
                </div>

                <nav class="p-3 space-y-1 text-sm font-medium">
                    <a href="{{ route('dashboard') }}"
                        class="flex items-center px-3.5 py-2.5 rounded-lg {{ request()->routeIs('dashboard') ? 'bg-curveOrange text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white transition' }}">
                        <span>Dashboard</span>
                    </a>

                    <a href="/appointments"
                        class="flex items-center justify-between px-3.5 py-2.5 rounded-lg {{ request()->is('appointments*') ? 'bg-curveOrange text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white transition' }}">
                        <span>Appointments</span>
                        <span
                            class="text-[11px] bg-white/20 px-2 py-0.5 rounded">{{ number_format($sidebarCounts['appointments'] ?? 0) }}</span>
                    </a>

                    <a href="/patients"
                        class="flex items-center justify-between px-3.5 py-2.5 rounded-lg {{ request()->is('patients*') ? 'bg-curveOrange text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white transition' }}">
                        <span>Patients</span>
                        <span
                            class="text-[11px] bg-white/20 px-2 py-0.5 rounded">{{ number_format($sidebarCounts['patients'] ?? 0) }}</span>
                    </a>

                    <a href="/operatories"
                        class="flex items-center justify-between px-3.5 py-2.5 rounded-lg {{ request()->is('operatories*') ? 'bg-curveOrange text-white font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white transition' }}">
                        <span>Operatories</span>
                        <span
                            class="text-[11px] bg-white/20 px-2 py-0.5 rounded">{{ number_format($sidebarCounts['operatories'] ?? 0) }}</span>
                    </a>
                </nav>
            </div>

            <div class="mt-auto p-4 border-t border-white/10 space-y-3 text-xs">
                <div class="flex items-center justify-between text-slate-300">
                    <span>Sync Status</span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 font-semibold">Active</span>
                </div>
                <div class="pt-3 border-t border-white/10 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-semibold text-white truncate">{{ auth()->user()->name ?? auth()->user()->first_name ?? 'Admin' }}</p>
                        <p class="text-[11px] text-slate-400 truncate">{{ auth()->user()->email ?? '' }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-curveOrange hover:bg-curveOrangeHover text-white transition cursor-pointer shrink-0">Logout</button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Main Content Area --}}
        <div class="flex-1 min-w-0 flex flex-col">

            {{-- Top Bar --}}
            <header
                class="bg-white border-b border-slate-200 px-6 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl font-bold text-curveNavy">Dashboard Overview</h1>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Curve Dental & GoHighLevel synchronization summary
                    </p>
                </div>

                <form action="{{ route('dashboard.sync') }}" method="POST">
                    @csrf
                    <button type="submit"
                        class="inline-flex items-center justify-center px-4 py-2 rounded-lg text-sm font-semibold bg-curveOrange hover:bg-curveOrangeHover text-white transition cursor-pointer">
                        Sync Now
                    </button>
                </form>
            </header>

            {{-- Page Body --}}
            <main class="p-6 space-y-6">

                @if (session('status'))
                    <div
                        class="bg-white border-l-4 border-l-emerald-600 border border-slate-200 text-curveNavy px-4 py-3 rounded-xl text-sm">
                        <span class="font-semibold text-emerald-700">Synced:</span> {{ session('status') }}
                    </div>
                @endif

                @if (session('error'))
                    <div
                        class="bg-white border-l-4 border-l-curveOrange border border-slate-200 text-curveNavy px-4 py-3 rounded-xl text-sm">
                        <span class="font-semibold text-curveOrange">Attention:</span> {{ session('error') }}
                    </div>
                @endif

                {{-- Main Stats --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                    <div class="bg-white border border-slate-200 rounded-xl p-5">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Synced Appointments</p>
                        <p class="text-3xl font-bold text-curveNavy mt-2">
                            {{ number_format($stats['ghl_linked_count'] ?? 0) }}</p>
                        <p class="text-xs text-slate-500 mt-2">
                            Out of <span
                                class="font-semibold text-curveNavy">{{ number_format($stats['total_appointments'] ?? 0) }}</span>
                            total
                        </p>
                    </div>

                    <div class="bg-white border border-slate-200 rounded-xl p-5">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Needs Sync</p>
                        <p class="text-3xl font-bold text-curveOrange mt-2">
                            {{ number_format($stats['unsynced_count'] ?? 0) }}</p>
                        <p class="text-xs text-slate-500 mt-2">Pending GoHighLevel sync</p>
                    </div>

                    <div class="bg-white border border-slate-200 rounded-xl p-5">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active Appointments</p>
                        <p class="text-3xl font-bold text-curveNavy mt-2">
                            {{ number_format($stats['active_count'] ?? 0) }}</p>
                        <p class="text-xs text-slate-500 mt-2">
                            Cancelled: <span
                                class="font-semibold text-curveNavy">{{ number_format($stats['cancelled_count'] ?? 0) }}</span>
                        </p>
                    </div>

                    <div class="bg-white border border-slate-200 rounded-xl p-5">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Last Updated</p>
                        <p class="text-lg font-bold text-curveNavy mt-2">
                            {{ !empty($stats['last_synced_at']) ? \Carbon\Carbon::parse($stats['last_synced_at'])->diffForHumans() : 'Not synced yet' }}
                        </p>
                        <p class="text-xs text-slate-500 mt-2">
                            {{ !empty($stats['last_synced_at']) ? \Carbon\Carbon::parse($stats['last_synced_at'])->format('M d, Y · h:i A') : 'Run Sync Now' }}
                        </p>
                    </div>
                </div>

                {{-- Quick Navigation Cards --}}
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <a href="/appointments"
                        class="bg-white border border-slate-200 hover:border-curveOrange rounded-xl p-5 transition block">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Appointments</p>
                        <p class="text-2xl font-bold text-curveNavy mt-1.5">
                            {{ number_format($stats['total_appointments'] ?? 0) }}</p>
                        <p class="text-xs text-slate-500 mt-2">Filter by status, operatory, or search →</p>
                    </a>

                    <a href="/patients"
                        class="bg-white border border-slate-200 hover:border-curveOrange rounded-xl p-5 transition block">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Patients</p>
                        <p class="text-2xl font-bold text-curveNavy mt-1.5">
                            {{ number_format($stats['total_patients'] ?? 0) }}</p>
                        <p class="text-xs text-slate-500 mt-2">Browse Curve patients & sync details →</p>
                    </a>

                    <a href="/operatories"
                        class="bg-white border border-slate-200 hover:border-curveOrange rounded-xl p-5 transition block">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Operatories</p>
                        <p class="text-2xl font-bold text-curveNavy mt-1.5">
                            {{ number_format($stats['total_operatories'] ?? 0) }}</p>
                        <p class="text-xs text-slate-500 mt-2">View clinic operatories & status →</p>
                    </a>
                </div>

            </main>
        </div>
    </div>
</body>

</html>