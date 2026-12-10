@extends('layouts.app')

@section('title', 'Dashboard - Curve x GHL Sync')

@section('content')
<div class="space-y-6">
    <!-- Top Banner -->
    <div class="bg-white rounded-xl border border-slate-200 border-t-4 border-t-orange-500 p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-lg bg-orange-500 text-white font-bold flex items-center justify-center">C</span>
                <h1 class="text-xl font-bold text-slate-900">Curve x GHL Sync Dashboard</h1>
                <span class="px-2.5 py-0.5 text-xs font-medium rounded-full bg-orange-50 text-orange-700 border border-orange-200">
                    Active Sync
                </span>
            </div>
            <p class="text-sm text-slate-500 mt-1">
                Monitor Curve appointments, patients, operatories, and GoHighLevel sync status.
            </p>
        </div>

        <form action="{{ route('sync.now') }}" method="POST">
            @csrf
            <button type="submit" class="px-4 py-2.5 rounded-lg bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold transition cursor-pointer">
                Sync Now
            </button>
        </form>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Synced Appointments</p>
            <p class="text-3xl font-bold text-slate-900 mt-2">{{ number_format($syncedAppointments) }}</p>
            <p class="text-xs text-slate-500 mt-1">Out of {{ number_format($totalAppointments) }} total appointments</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Needs Sync</p>
            <p class="text-3xl font-bold text-orange-600 mt-2">{{ number_format($needsSyncAppointments) }}</p>
            <p class="text-xs text-slate-500 mt-1">Appointments waiting for GHL sync</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Appointments Overview</p>
            <p class="text-3xl font-bold text-slate-900 mt-2">
                {{ number_format($activeAppointments) }} <span class="text-sm font-medium text-slate-500">Active</span>
            </p>
            <p class="text-xs text-slate-500 mt-1">
                Cancelled: {{ number_format($cancelledAppointments) }} · Patients: {{ number_format($totalPatients) }} · Operatories: {{ number_format($totalOperatories) }}
            </p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Last Updated</p>
            <p class="text-2xl font-bold text-slate-900 mt-2">
                {{ $lastSyncedAt ? \Illuminate\Support\Carbon::parse($lastSyncedAt)->diffForHumans() : 'Not yet synced' }}
            </p>
            <p class="text-xs text-slate-500 mt-1">
                {{ $lastSyncedAt ? \Illuminate\Support\Carbon::parse($lastSyncedAt)->format('M d, Y · h:i A') : 'Run Sync Now to update' }}
            </p>
        </div>
    </div>

    <!-- Recent Appointments Preview -->
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">Recent Appointments</h2>
            <a href="/appointments" class="text-sm font-medium text-orange-600 hover:text-orange-700">
                View All →
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <th class="px-6 py-3">Patient</th>
                        <th class="px-6 py-3">Operatory</th>
                        <th class="px-6 py-3">Status</th>
                        <th class="px-6 py-3">Sync Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 text-sm">
                    @forelse ($recentAppointments as $appointment)
                        <tr>
                            <td class="px-6 py-3.5 font-medium text-slate-900">
                                {{ $appointment->patient->full_name ?? $appointment->patient->name ?? 'Unknown Patient' }}
                            </td>
                            <td class="px-6 py-3.5 text-slate-600">
                                {{ $appointment->operatory->name ?? '-' }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700">
                                    {{ $appointment->status ?? 'Active' }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5">
                                @if (!empty($appointment->ghl_opportunity_id))
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700">
                                        Synced
                                    </span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-50 text-amber-700">
                                        Needs Sync
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-6 text-center text-slate-500">
                                No appointments found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection