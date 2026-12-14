<?php

declare(strict_types=1);

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\CurveSyncController;
use App\Http\Controllers\OperatoryController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\SyncDashboardController;
use App\Http\Controllers\TestAppointmentSyncController;
use App\Http\Middleware\VerifyCurveSyncKey;
use App\Models\GhlLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', fn () => view('auth.login'))->name('login');

    Route::post('/login', function (Request $request) {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        return back()->withErrors([
            'email' => 'Invalid email or password.',
        ])->onlyInput('email');
    });
});

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/', [SyncDashboardController::class, 'index'])->name('home');
    Route::get('/dashboard', [SyncDashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/sync', [SyncDashboardController::class, 'sync'])->name('dashboard.sync');

    Route::get('/appointments', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
    Route::get('/patients/{id}', [PatientController::class, 'show'])->name('patients.show');
    Route::get('/operatories', [OperatoryController::class, 'index'])->name('operatories.index');
});

Route::prefix('curve/sync')->middleware(['throttle:10,1', VerifyCurveSyncKey::class])->group(function (): void {
    Route::post('all', [CurveSyncController::class, 'all']);
    Route::post('clinics', [CurveSyncController::class, 'clinics']);
    Route::post('operatories', [CurveSyncController::class, 'operatories']);
    Route::post('providers', [CurveSyncController::class, 'providers']);
    Route::post('appointment-tags', [CurveSyncController::class, 'appointmentTags']);
});

Route::prefix('test/appointment')->middleware([VerifyCurveSyncKey::class])->group(function (): void {
    Route::match(['get', 'post'], 'create', [TestAppointmentSyncController::class, 'testCreateAppointment']);
    Route::match(['get', 'post'], 'update/{id?}', [TestAppointmentSyncController::class, 'testUpdateAppointment']);
    Route::match(['get', 'post'], 'cancel/{id?}', [TestAppointmentSyncController::class, 'testCancelAppointment']);
});

Route::middleware(['auth'])->group(function (): void {
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
});