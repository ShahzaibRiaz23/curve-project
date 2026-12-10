<?php

namespace App\Http\Controllers;

use App\Models\CurveAppointment;
use App\Models\CurveOperatory;
use App\Models\CurvePatient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $totalAppointments = CurveAppointment::count();
        $syncedAppointments = CurveAppointment::whereNotNull('ghl_opportunity_id')->count();
        $needsSyncAppointments = max(0, $totalAppointments - $syncedAppointments);
        $activeAppointments = CurveAppointment::where('status', 'Active')->count();
        $cancelledAppointments = CurveAppointment::where('status', 'Cancelled')->count();
        $totalPatients = CurvePatient::count();
        $totalOperatories = CurveOperatory::count();

        $lastSyncedAt = CurveAppointment::whereNotNull('synced_at')->latest('synced_at')->value('synced_at')
            ?? DB::table('settings')->where('key', 'last_synced_at')->value('value');

        $recentAppointments = CurveAppointment::with(['patient', 'operatory'])
            ->latest('id')
            ->limit(5)
            ->get();

        return view('dashboard.index', compact(
            'totalAppointments',
            'syncedAppointments',
            'needsSyncAppointments',
            'activeAppointments',
            'cancelledAppointments',
            'totalPatients',
            'totalOperatories',
            'lastSyncedAt',
            'recentAppointments'
        ));
    }

    public function syncNow(): RedirectResponse
    {
        Artisan::call('integrations:sync');

        return redirect()
            ->route('dashboard')
            ->with('status', 'Sync command triggered successfully.');
    }
}