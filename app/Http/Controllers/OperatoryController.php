<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CurveAppointment;
use App\Models\CurveOperatory;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperatoryController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));

        $query = CurveOperatory::query()->orderBy('name')->orderBy('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('curve_id', 'like', "%{$search}%");
            });
        }

        $operatories = $query->paginate(15)->withQueryString();

        $operatoryCurveIds = $operatories->getCollection()
            ->pluck('curve_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $appointmentCountsByOperatory = $operatoryCurveIds !== []
            ? CurveAppointment::query()
                ->selectRaw('curve_operatory_id, COUNT(*) as total_appts')
                ->whereIn('curve_operatory_id', $operatoryCurveIds)
                ->groupBy('curve_operatory_id')
                ->pluck('total_appts', 'curve_operatory_id')
            : collect();

        $calendarOwnerName = config('services.ghl.calendar_owner_name')
            ?? env('GHL_CALENDAR_OWNER_NAME', 'Dr. Ricardo Chang DDS');

        return view('operatories.index', [
            'operatories' => $operatories,
            'appointmentCountsByOperatory' => $appointmentCountsByOperatory,
            'calendarOwnerName' => $calendarOwnerName,
            'search' => $search,
        ]);
    }
}