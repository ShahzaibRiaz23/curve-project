<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CurveAppointment;
use App\Models\CurveOperatory;
use App\Models\CurvePatient;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $filter = trim((string) $request->input('filter', ''));
        $operatoryId = trim((string) $request->input('operatory_id', ''));

        $query = CurveAppointment::query()->orderByDesc('start_time')->orderByDesc('id');

        if ($filter === 'Active') {
            $query->where('status', 'Active');
        } elseif ($filter === 'Cancel') {
            $query->where('status', 'Cancel');
        } elseif ($filter === 'unsynced') {
            $query->whereNull('ghl_appointment_id');
        }

        if ($operatoryId !== '') {
            $query->where('curve_operatory_id', $operatoryId);
        }

        if ($search !== '') {
            $matchingPatientIds = CurvePatient::query()
                ->where(function ($pq) use ($search): void {
                    $pq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) like ?", ["%{$search}%"]);
                })
                ->pluck('curve_id')
                ->filter()
                ->values()
                ->all();

            $query->where(function ($q) use ($search, $matchingPatientIds): void {
                $q->where('curve_id', 'like', "%{$search}%")
                    ->orWhere('ghl_appointment_id', 'like', "%{$search}%")
                    ->orWhere('curve_patient_id', 'like', "%{$search}%")
                    ->orWhere('ghl_appointment_status', 'like', "%{$search}%");

                if ($matchingPatientIds !== []) {
                    $q->orWhereIn('curve_patient_id', $matchingPatientIds);
                }
            });
        }

        $appointments = $query->paginate(15)->withQueryString();

        $patientIdsOnPage = $appointments->getCollection()
            ->pluck('curve_patient_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $patientsByCurveId = $patientIdsOnPage !== []
            ? CurvePatient::query()
                ->whereIn('curve_id', $patientIdsOnPage)
                ->get()
                ->keyBy(fn (CurvePatient $p): string => (string) $p->curve_id)
            : collect();

        $providerNamesByApptId = $appointments->getCollection()
            ->mapWithKeys(function (CurveAppointment $appt): array {
                $raw = $appt->raw;
                if (is_string($raw)) {
                    $decoded = json_decode($raw, true);
                    $raw = is_array($decoded) ? $decoded : [];
                } elseif (! is_array($raw)) {
                    $raw = [];
                }

                $name = trim((string) (
                    $raw['providerName']
                    ?? $raw['provider_name']
                    ?? $appt->provider_name
                    ?? ''
                ));

                return [(string) $appt->id => $name];
            });

        $operatories = CurveOperatory::query()->orderBy('name')->get();
        $calendarOwnerName = config('services.ghl.calendar_owner_name')
            ?? env('GHL_CALENDAR_OWNER_NAME', 'Dr. Ricardo Chang DDS');

        return view('appointments.index', [
            'appointments' => $appointments,
            'patientsByCurveId' => $patientsByCurveId,
            'providerNamesByApptId' => $providerNamesByApptId,
            'operatories' => $operatories,
            'calendarOwnerName' => $calendarOwnerName,
            'search' => $search,
            'filter' => $filter,
            'operatoryId' => $operatoryId,
        ]);
    }
}