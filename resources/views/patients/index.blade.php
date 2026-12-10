<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patients - Curve x GHL Sync</title>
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
        <aside class="w-64 shrink-0 bg-curveNavy text-white flex flex-col justify-between">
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

            <div class="p-4 border-t border-white/10 text-xs text-slate-300">
                <div class="flex items-center justify-between">
                    <span>Sync Status</span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 font-semibold">
                        Active
                    </span>
                </div>
            </div>
        </aside>

        {{-- Main Content --}}
        <div class="flex-1 min-w-0 flex flex-col">
            <header
                class="bg-white border-b border-slate-200 px-6 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl font-bold text-curveNavy">Patients</h1>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Curve Dental patient records & appointment counts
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

            <main class="p-6 space-y-6">
                {{-- Search Bar --}}
                <form method="GET" action="/patients"
                    class="bg-white border border-slate-200 rounded-xl p-4 flex flex-col sm:flex-row gap-3 shadow-sm">
                    <input type="text" name="search" value="{{ $search }}"
                        placeholder="Search by Name, Curve ID, Email, or Phone..."
                        class="flex-1 bg-white border border-slate-300 focus:border-curveOrange focus:ring-1 focus:ring-curveOrange rounded-lg px-4 py-2 text-sm text-curveNavy placeholder-slate-400 outline-none">
                    <div class="flex items-center gap-2">
                        <button type="submit"
                            class="px-4 py-2 rounded-lg text-sm font-semibold bg-curveNavy hover:bg-curveNavyLight text-white transition cursor-pointer">
                            Search
                        </button>
                        @if ($search !== '')
                            <a href="/patients"
                                class="px-4 py-2 rounded-lg text-sm font-medium bg-white hover:bg-slate-100 border border-slate-300 text-curveNavy transition">
                                Clear
                            </a>
                        @endif
                    </div>
                </form>

                {{-- Patients Table --}}
                <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr
                                    class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase tracking-wider text-curveNavy">
                                    <th class="py-3.5 px-4">Patient Name</th>
                                    <th class="py-3.5 px-4">Curve ID</th>
                                    <th class="py-3.5 px-4">Contact</th>
                                    <th class="py-3.5 px-4">Appointments</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 text-sm">
                                @forelse ($patients as $patient)
                                    @php
                                        $fullName = trim(($patient->first_name ?? '') . ' ' . ($patient->last_name ?? ''));
                                        $phone = $patient->phone ?? $patient->cell_phone ?? '—';
                                        $apptCount = (int) ($appointmentCountsByCurveId[(string) $patient->curve_id] ?? 0);
                                        $detailKey = $patient->curve_id ?: $patient->id;
                                    @endphp
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="py-3.5 px-4 font-medium text-curveNavy">
                                            <a href="/patients/{{ $detailKey }}"
                                                class="hover:text-curveOrange underline decoration-curveOrange/40 underline-offset-4">
                                                {{ $fullName !== '' ? $fullName : '—' }}
                                            </a>
                                        </td>
                                        <td class="py-3.5 px-4 font-mono text-xs text-slate-600">
                                            {{ $patient->curve_id ?: '—' }}
                                        </td>
                                        <td class="py-3.5 px-4 text-slate-700">
                                            <div>{{ $phone }}</div>
                                            @if (!empty($patient->email))
                                                <div class="text-xs text-slate-500">{{ $patient->email }}</div>
                                            @endif
                                        </td>
                                        <td class="py-3.5 px-4">
                                            <span
                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-curveNavy border border-slate-200">
                                                {{ $apptCount }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="py-10 px-4 text-center text-slate-500">
                                            No patients found.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($patients->hasPages())
                        <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                            {{ $patients->links() }}
                        </div>
                    @endif
                </div>
            </main>
        </div>
    </div>
</body>

</html>