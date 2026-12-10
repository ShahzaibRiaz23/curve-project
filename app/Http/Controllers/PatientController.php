<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CurveAppointment;
use App\Models\CurvePatient;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PatientController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));

        $query = CurvePatient::query()->orderByDesc('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) like ?", ["%{$search}%"])
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('cell_phone', 'like', "%{$search}%")
                    ->orWhere('curve_id', 'like', "%{$search}%");
            });
        }

        $patients = $query->paginate(15)->withQueryString();

        $curveIds = $patients->getCollection()
            ->pluck('curve_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $appointmentCountsByCurveId = $curveIds !== []
            ? CurveAppointment::query()
                ->selectRaw('curve_patient_id, COUNT(*) as total_appts')
                ->whereIn('curve_patient_id', $curveIds)
                ->groupBy('curve_patient_id')
                ->pluck('total_appts', 'curve_patient_id')
            : collect();

        $calendarOwnerName = config('services.ghl.calendar_owner_name')
            ?? env('GHL_CALENDAR_OWNER_NAME', 'Dr. Ricardo Chang DDS');

        return view('patients.index', [
            'patients' => $patients,
            'appointmentCountsByCurveId' => $appointmentCountsByCurveId,
            'calendarOwnerName' => $calendarOwnerName,
            'search' => $search,
        ]);
    }

    public function show(string $id): View
    {
        $patient = CurvePatient::query()
            ->where('id', $id)
            ->orWhere('curve_id', $id)
            ->firstOrFail();

        $appointments = CurveAppointment::query()
            ->where('curve_patient_id', $patient->curve_id)
            ->orderByDesc('start_time')
            ->orderByDesc('id')
            ->get();

        $calendarOwnerName = config('services.ghl.calendar_owner_name')
            ?? env('GHL_CALENDAR_OWNER_NAME', 'Dr. Ricardo Chang DDS');

        return view('patients.show', [
            'patient' => $patient,
            'appointments' => $appointments,
            'calendarOwnerName' => $calendarOwnerName,
        ]);
    }
}