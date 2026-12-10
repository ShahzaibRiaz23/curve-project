<?php

namespace App\Providers;

use App\Models\CurveAppointment;
use App\Models\CurveOperatory;
use App\Models\CurvePatient;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::composer('*', function ($view): void {
            static $sidebarCounts = null;

            if ($sidebarCounts === null) {
                $sidebarCounts = [
                    'appointments' => CurveAppointment::count(),
                    'patients'     => CurvePatient::count(),
                    'operatories'  => CurveOperatory::count(),
                ];
            }

            $view->with('sidebarCounts', $sidebarCounts);
        });
    }
}