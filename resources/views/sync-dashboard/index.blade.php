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
<body class="bg-slate-50 text-curveNavy min-h-screen antialiased">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        {{-- Header & Sync Trigger --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-white border border-slate-200 border-t-4 border-t-curveOrange rounded-xl p-6 shadow-sm">
            <div>
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-curveOrange text-white font-bold text-base shadow-sm">
                        C
                    </span>
                    <div>
                        <div class="flex items-center gap-2.5">
                            <h1 class="text-2xl font-bold tracking-tight text-curveNavy">Curve x GHL Sync Dashboard</h1>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-curveOrange/10 text-curveOrange border border-curveOrange/25">
                                Active Sync
                            </span>
                        </div>
                        <p class="text-sm text-slate-600 mt-0.5">
                            Monitor Curve appointments and GoHighLevel sync status in one place.
                        </p>
                    </div>
                </div>
            </div>

            <form action="{{ route('dashboard.sync') }}" method="POST" class="flex items-center gap-3">
                @csrf
                <button
                    type="submit"
                    class="inline-flex items-center justify-center px-5 py-2.5 rounded-lg text-sm font-semibold bg-curveOrange hover:bg-curveOrangeHover text-white transition cursor-pointer shadow-sm"
                >
                    Sync Now
                </button>
            </form>
        </div>

        {{-- Status / Error Alerts --}}
        @if (session('status'))
            <div class="bg-white border-l-4 border-l-emerald-600 border border-slate-200 text-curveNavy px-4 py-3.5 rounded-xl text-sm shadow-sm">
                <span class="font-semibold text-emerald-700">Synced:</span> {{ session('status') }}
            </div>
        @endif

        @if (session('error'))
            <div class="bg-white border-l-4 border-l-curveOrange border border-slate-200 text-curveNavy px-4 py-3.5 rounded-xl text-sm shadow-sm">
                <span class="font-semibold text-curveOrange">Attention:</span> {{ session('error') }}
            </div>
        @endif

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Synced Appointments</p>
                <p class="text-3xl font-bold text-curveNavy mt-2">{{ number_format($stats['ghl_linked_count']) }}</p>
                <p class="text-xs text-slate-600 mt-2">
                    Out of <span class="font-semibold text-curveNavy">{{ number_format($stats['total_appointments']) }}</span> total appointments
                </p>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Needs Sync</p>
                <p class="text-3xl font-bold text-curveOrange mt-2">{{ number_format($stats['unsynced_count']) }}</p>
                <p class="text-xs text-slate-600 mt-2">Appointments waiting for GHL sync</p>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Appointments Overview</p>
                <p class="text-3xl font-bold text-curveNavy mt-2">{{ number_format($stats['active_count']) }} <span class="text-sm font-medium text-slate-500">Active</span></p>
                <p class="text-xs text-slate-600 mt-2">
                    Cancelled: <span class="font-semibold text-curveNavy">{{ number_format($stats['cancelled_count']) }}</span> · Patients: <span class="font-semibold text-curveNavy">{{ number_format($stats['total_patients']) }}</span>
                </p>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Last Updated</p>
                <p class="text-lg font-bold text-curveNavy mt-2">
                    {{ $stats['last_synced_at'] ? \Carbon\Carbon::parse($stats['last_synced_at'])->diffForHumans() : 'Not synced yet' }}
                </p>
                <p class="text-xs text-slate-600 mt-2">
                    {{ $stats['last_synced_at'] ? \Carbon\Carbon::parse($stats['last_synced_at'])->format('M d, Y · h:i A') : 'Run Sync Now to start' }}
                </p>
            </div>
        </div>

        {{-- Search & Quick Filter Bar --}}
        <form method="GET" action="{{ route('dashboard') }}" class="bg-white border border-slate-200 rounded-xl p-4 flex flex-col sm:flex-row gap-3 shadow-sm">
            <input
                type="text"
                name="search"
                value="{{ $search }}"
                placeholder="Search by Patient Name, Curve ID, GHL ID, or Patient ID..."
                class="flex-1 bg-white border border-slate-300 focus:border-curveOrange focus:ring-1 focus:ring-curveOrange rounded-lg px-4 py-2 text-sm text-curveNavy placeholder-slate-400 outline-none"
            >

            <select
                name="filter"
                class="bg-white border border-slate-300 focus:border-curveOrange focus:ring-1 focus:ring-curveOrange rounded-lg px-4 py-2 text-sm text-curveNavy outline-none"
            >
                <option value="">All Appointments</option>
                <option value="Active" @selected($filter === 'Active')>Active Only</option>
                <option value="Cancel" @selected($filter === 'Cancel')>Cancelled Only</option>
                <option value="unsynced" @selected($filter === 'unsynced')>Needs Sync Only</option>
            </select>

            <div class="flex items-center gap-2">
                <button
                    type="submit"
                    class="px-4 py-2 rounded-lg text-sm font-semibold bg-curveNavy hover:bg-curveNavyLight text-white transition cursor-pointer"
                >
                    Apply Filter
                </button>
                @if ($search !== '' || $filter !== '')
                    <a
                        href="{{ route('dashboard') }}"
                        class="px-4 py-2 rounded-lg text-sm font-medium bg-white hover:bg-slate-100 border border-slate-300 text-curveNavy transition"
                    >
                        Clear
                    </a>
                @endif
            </div>
        </form>

        {{-- Appointments Table --}}
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-base font-bold text-curveNavy">Appointments</h2>
                <span class="text-xs text-slate-600 font-medium">Calendar: {{ $calendarOwnerName ?? '—' }}</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase tracking-wider text-curveNavy">
                            <th class="py-3.5 px-4">Patient Name</th>
                            <th class="py-3.5 px-4">Appointment Time</th>
                            <th class="py-3.5 px-4">Duration</th>
                            <th class="py-3.5 px-4">Appointment Status</th>
                            <th class="py-3.5 px-4">Sync Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 text-sm">
                        @forelse ($appointments as $appt)
                            @php
                                $patient = $patientsByCurveId->get((string) $appt->curve_patient_id);
                                $patientName = $patient
                                    ? trim(($patient->first_name ?? '') . ' ' . ($patient->last_name ?? ''))
                                    : '';
                                $providerName = $providerNamesByApptId->get((string) $appt->id, '');
                                $formattedTime = $appt->start_time
                                    ? \Carbon\Carbon::parse($appt->start_time)->format('M d, Y · h:i A')
                                    : '—';
                                $syncedAtFormatted = $appt->ghl_synced_at
                                    ? \Carbon\Carbon::parse($appt->ghl_synced_at)->format('M d, Y · h:i A')
                                    : 'Not synced yet';

                                $modalPayload = [
                                    'patient_name' => $patientName !== '' ? $patientName : '—',
                                    'curve_patient_id' => $appt->curve_patient_id ?: '—',
                                    'ghl_contact_id' => $patient->ghl_contact_id ?? 'Not synced',
                                    'email' => $patient->email ?? '—',
                                    'phone' => $patient->phone ?? $patient->cell_phone ?? '—',
                                    'provider_name' => $providerName !== '' ? $providerName : '—',
                                    'curve_appointment_id' => $appt->curve_id ?: '—',
                                    'ghl_appointment_id' => $appt->ghl_appointment_id ?: 'Not assigned yet',
                                    'appointment_time' => $formattedTime,
                                    'timezone' => $appt->timezone ?: '—',
                                    'duration' => $appt->length_minutes ? $appt->length_minutes . ' mins' : '—',
                                    'appointment_status' => $appt->status ?: 'Unknown',
                                    'sync_status' => $appt->ghl_appointment_id ? 'Synced' : 'Needs Sync',
                                    'synced_at' => $syncedAtFormatted,
                                ];
                            @endphp
                            <tr
                                class="hover:bg-slate-50 transition cursor-pointer js-patient-row"
                                data-patient='@json($modalPayload)'
                            >
                                <td class="py-3.5 px-4 font-medium text-curveNavy underline decoration-curveOrange/40 underline-offset-4">
                                    {{ $patientName !== '' ? $patientName : '—' }}
                                </td>
                                <td class="py-3.5 px-4 text-curveNavy font-medium">
                                    {{ $formattedTime }}
                                    @if ($appt->timezone)
                                        <span class="block text-xs font-normal text-slate-500">{{ $appt->timezone }}</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-slate-700">
                                    {{ $appt->length_minutes ? $appt->length_minutes . ' mins' : '—' }}
                                </td>
                                <td class="py-3.5 px-4">
                                    @if ($appt->status === 'Active')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Active
                                        </span>
                                    @elseif ($appt->status === 'Cancel')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-curveOrange/10 text-curveOrange border border-curveOrange/30">
                                            Cancelled
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                            {{ $appt->status ?? 'Unknown' }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-xs">
                                    @if ($appt->ghl_appointment_id)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Synced
                                        </span>
                                        @if ($appt->ghl_synced_at)
                                            <span class="block text-slate-500 mt-1">{{ \Carbon\Carbon::parse($appt->ghl_synced_at)->format('M d · h:i A') }}</span>
                                        @endif
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full font-semibold bg-curveOrange/10 text-curveOrange border border-curveOrange/30">
                                            Needs Sync
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 px-4 text-center text-slate-500">
                                    No appointments match your current filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($appointments->hasPages())
                <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                    {{ $appointments->links() }}
                </div>
            @endif
        </div>

    </div>

    {{-- Patient & Appointment Detail Popup Modal --}}
    <div
        id="patientDetailModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalPatientName"
    >
        <div id="patientDetailCard" class="w-full max-w-xl bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden">
            <div class="px-6 py-4 bg-curveNavy text-white flex items-center justify-between">
                <div>
                    <p class="text-[11px] uppercase tracking-wider text-slate-300 font-semibold">Patient & Sync Details</p>
                    <h3 id="modalPatientName" class="text-lg font-bold mt-0.5">—</h3>
                </div>
                <button
                    type="button"
                    id="closePatientModal"
                    class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-base font-bold transition cursor-pointer"
                    aria-label="Close modal"
                >
                    &times;
                </button>
            </div>

            <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                    <p class="text-xs font-semibold text-slate-500 uppercase">Provider</p>
                    <p id="modalProviderName" class="font-semibold text-curveNavy mt-1">—</p>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                    <p class="text-xs font-semibold text-slate-500 uppercase">Sync Status</p>
                    <p id="modalSyncStatus" class="font-semibold text-curveNavy mt-1">—</p>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                    <p class="text-xs font-semibold text-slate-500 uppercase">Appointment Time</p>
                    <p id="modalAppointmentTime" class="font-semibold text-curveNavy mt-1">—</p>
                    <p id="modalTimezone" class="text-xs text-slate-500 mt-0.5">—</p>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                    <p class="text-xs font-semibold text-slate-500 uppercase">Duration & Status</p>
                    <p id="modalDuration" class="font-semibold text-curveNavy mt-1">—</p>
                    <p id="modalAppointmentStatus" class="text-xs text-slate-600 mt-0.5">—</p>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                    <p class="text-xs font-semibold text-slate-500 uppercase">Phone & Email</p>
                    <p id="modalPhone" class="font-medium text-curveNavy mt-1">—</p>
                    <p id="modalEmail" class="text-xs text-slate-600 mt-0.5 break-all">—</p>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                    <p class="text-xs font-semibold text-slate-500 uppercase">Last Synced</p>
                    <p id="modalSyncedAt" class="font-medium text-curveNavy mt-1">—</p>
                </div>

                <div class="sm:col-span-2 bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-1.5 text-xs font-mono text-slate-700">
                    <div><span class="font-sans font-semibold text-slate-500">Curve Patient ID:</span> <span id="modalCurvePatientId">—</span></div>
                    <div><span class="font-sans font-semibold text-slate-500">Curve Appt ID:</span> <span id="modalCurveApptId">—</span></div>
                    <div><span class="font-sans font-semibold text-slate-500">GHL Contact ID:</span> <span id="modalGhlContactId">—</span></div>
                    <div><span class="font-sans font-semibold text-slate-500">GHL Appt ID:</span> <span id="modalGhlApptId">—</span></div>
                </div>
            </div>

            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex justify-end">
                <button
                    type="button"
                    id="closePatientModalBtn"
                    class="px-4 py-2 rounded-lg text-sm font-semibold bg-curveNavy hover:bg-curveNavyLight text-white transition cursor-pointer"
                >
                    Close
                </button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('patientDetailModal');
            const closeBtn = document.getElementById('closePatientModal');
            const closeFooterBtn = document.getElementById('closePatientModalBtn');

            const setText = (id, value) => {
                const el = document.getElementById(id);
                if (el) {
                    el.textContent = value || '—';
                }
            };

            const openModal = (data) => {
                setText('modalPatientName', data.patient_name);
                setText('modalProviderName', data.provider_name);
                setText('modalSyncStatus', data.sync_status);
                setText('modalAppointmentTime', data.appointment_time);
                setText('modalTimezone', data.timezone);
                setText('modalDuration', data.duration);
                setText('modalAppointmentStatus', 'Status: ' + (data.appointment_status || 'Unknown'));
                setText('modalPhone', data.phone);
                setText('modalEmail', data.email);
                setText('modalSyncedAt', data.synced_at);
                setText('modalCurvePatientId', data.curve_patient_id);
                setText('modalCurveApptId', data.curve_appointment_id);
                setText('modalGhlContactId', data.ghl_contact_id);
                setText('modalGhlApptId', data.ghl_appointment_id);

                modal.classList.remove('hidden');
                modal.classList.add('flex');
            };

            const closeModal = () => {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            };

            document.querySelectorAll('.js-patient-row').forEach((row) => {
                row.addEventListener('click', function () {
                    try {
                        const payload = JSON.parse(this.getAttribute('data-patient') || '{}');
                        openModal(payload);
                    } catch (e) {
                        console.error('Failed to parse patient payload', e);
                    }
                });
            });

            closeBtn?.addEventListener('click', closeModal);
            closeFooterBtn?.addEventListener('click', closeModal);

            modal?.addEventListener('click', function (event) {
                if (event.target === modal) {
                    closeModal();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                    closeModal();
                }
            });
        });
    </script>
</body>
</html>