<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Operatories - Curve x GHL Sync</title>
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
                    <h1 class="text-xl font-bold text-curveNavy">Operatories</h1>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Curve Dental operatories, bookable status & appointment counts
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
                <form method="GET" action="/operatories"
                    class="bg-white border border-slate-200 rounded-xl p-4 flex flex-col sm:flex-row gap-3 shadow-sm">
                    <input type="text" name="search" value="{{ $search }}"
                        placeholder="Search by Operatory Name or Curve ID..."
                        class="flex-1 bg-white border border-slate-300 focus:border-curveOrange focus:ring-1 focus:ring-curveOrange rounded-lg px-4 py-2 text-sm text-curveNavy placeholder-slate-400 outline-none">
                    <div class="flex items-center gap-2">
                        <button type="submit"
                            class="px-4 py-2 rounded-lg text-sm font-semibold bg-curveNavy hover:bg-curveNavyLight text-white transition cursor-pointer">
                            Search
                        </button>
                        @if ($search !== '')
                            <a href="/operatories"
                                class="px-4 py-2 rounded-lg text-sm font-medium bg-white hover:bg-slate-100 border border-slate-300 text-curveNavy transition">
                                Clear
                            </a>
                        @endif
                    </div>
                </form>

                {{-- Operatories Table --}}
                <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr
                                    class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase tracking-wider text-curveNavy">
                                    <th class="py-3.5 px-4">Operatory Name</th>
                                    <th class="py-3.5 px-4">Curve ID</th>
                                    <th class="py-3.5 px-4">Status</th>
                                    <th class="py-3.5 px-4">Bookable</th>
                                    <th class="py-3.5 px-4">Appointments</th>
                                    <th class="py-3.5 px-4">Updated</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 text-sm">
                                @forelse ($operatories as $op)
                                    @php
                                        $opKey = (string) ($op->curve_id ?? $op->id);
                                        $apptCount = (int) ($appointmentCountsByOperatory[$opKey] ?? 0);
                                        $updatedLabel = $op->curve_updated_at
                                            ? $op->curve_updated_at->format('M d, Y · h:i A')
                                            : ($op->updated_at ? $op->updated_at->format('M d, Y · h:i A') : '—');
                                    @endphp
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="py-3.5 px-4 font-medium text-curveNavy">
                                            {{ $op->name ?? ('Operatory #' . $opKey) }}
                                        </td>
                                        <td class="py-3.5 px-4 font-mono text-xs text-slate-600">
                                            {{ $op->curve_id ?: '—' }}
                                        </td>
                                        <td class="py-3.5 px-4">
                                            @if ($op->is_active ?? true)
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                    Active
                                                </span>
                                            @else
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                                    Inactive
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-3.5 px-4">
                                            @if ($op->is_bookable ?? false)
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-curveOrange/10 text-curveOrange border border-curveOrange/30">
                                                    Bookable
                                                </span>
                                            @else
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                                    Not Bookable
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-3.5 px-4">
                                            <span
                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-curveNavy border border-slate-200">
                                                {{ $apptCount }}
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-4 text-xs text-slate-500">
                                            {{ $updatedLabel }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="py-10 px-4 text-center text-slate-500">
                                            No operatories found.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($operatories->hasPages())
                        <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                            {{ $operatories->links() }}
                        </div>
                    @endif
                </div>
            </main>
        </div>
    </div>
</body>

</html>