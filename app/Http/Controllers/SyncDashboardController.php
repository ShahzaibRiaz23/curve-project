<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CurveAppointment;
use App\Models\CurveOperatory;
use App\Models\CurvePatient;
use App\Services\GhlAppointmentImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SyncDashboardController extends Controller
{
    public function index(): View
    {
        $totalAppointments = CurveAppointment::count();
        $ghlLinkedCount = CurveAppointment::whereNotNull('ghl_appointment_id')->count();
        $unsyncedCount = max(0, $totalAppointments - $ghlLinkedCount);
        $activeCount = CurveAppointment::where('status', 'Active')->count();
        $cancelledCount = CurveAppointment::where('status', 'Cancel')->count();
        $totalPatients = CurvePatient::count();
        $totalOperatories = CurveOperatory::count();
        $lastSyncedAt = CurveAppointment::whereNotNull('ghl_synced_at')->max('ghl_synced_at');

        $calendarOwnerName = config('services.ghl.calendar_owner_name')
            ?? env('GHL_CALENDAR_OWNER_NAME', 'Dr. Ricardo Chang DDS');

        return view('sync-dashboard.index', [
            'calendarOwnerName' => $calendarOwnerName,
            'stats' => [
                'total_appointments' => $totalAppointments,
                'ghl_linked_count' => $ghlLinkedCount,
                'unsynced_count' => $unsyncedCount,
                'active_count' => $activeCount,
                'cancelled_count' => $cancelledCount,
                'total_patients' => $totalPatients,
                'total_operatories' => $totalOperatories,
                'last_synced_at' => $lastSyncedAt,
            ],
        ]);
    }

    public function sync(GhlAppointmentImportService $importService): RedirectResponse
    {
        try {
            $importService->syncAppointments();

            return redirect()
                ->route('dashboard')
                ->with('status', 'Appointments synced with GoHighLevel successfully.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('dashboard')
                ->with('error', 'Sync failed: ' . $e->getMessage());
        }
    }
}