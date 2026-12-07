<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CurveAppointment;
use App\Models\CurvePatient;
use App\Services\CurveAuth;
use App\Services\GhlSyncService;
use App\Services\PatientService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Throwable;

class VerifyCurveGhlIntegrationCommand extends Command
{
    protected $signature = 'integrations:verify-curve-ghl';
    protected $description = 'Verify Curve and GHL sync rules without sending live API requests';

    /** @var array<int, array{check: string, status: string, details: string}> */
    private array $results = [];

    public function handle(): int
    {
        $original = [
            'token' => config('services.ghl.access_token'),
            'location' => config('services.ghl.location_id'),
            'base' => config('services.ghl.base_url'),
            'calendar' => config('services.ghl.calendar_id'),
            'curve_token_url' => config('services.curve.token_url'),
        ];

        config([
            'services.ghl.access_token' => 'verify-token',
            'services.ghl.location_id' => 'verify-location',
            'services.ghl.base_url' => 'https://verify.invalid',
            'services.ghl.calendar_id' => 'verify-calendar',
            'services.curve.token_url' => 'https://verify.invalid/connect/token',
        ]);

        try {
            $this->verifyPastAppointmentIsSkipped();
            $this->verifyTodayAppointmentIsProcessed();
            $this->verifyMissingContactIsSafe();
            $this->verifyDatabaseRows();
            $this->verifyTimeoutAndRetries();
            $this->verifyCurve405Fallback();
        } finally {
            config([
                'services.ghl.access_token' => $original['token'],
                'services.ghl.location_id' => $original['location'],
                'services.ghl.base_url' => $original['base'],
                'services.ghl.calendar_id' => $original['calendar'],
                'services.curve.token_url' => $original['curve_token_url'],
            ]);
            Http::preventStrayRequests(false);
        }

        $this->table(['Check', 'Status', 'Details'], $this->results);

        return collect($this->results)->contains(fn (array $row): bool => $row['status'] === 'FAILED')
            ? self::FAILURE
            : self::SUCCESS;
    }

    private function verifyPastAppointmentIsSkipped(): void
    {
        $timezone = config('app.timezone', 'UTC');
        $start = Carbon::now($timezone)->startOfDay()->subSecond();
        $appointment = $this->appointment($start);

        $this->resetHttpFakes();
        Http::preventStrayRequests();
        Http::fake();

        try {
            $ok = app(GhlSyncService::class)->syncAppointmentToGhl($appointment, 'verify-calendar');
            $sent = Http::recorded()->count() > 0;
            $this->record(
                'Past appointment skipped',
                $ok && ! $sent,
                'start_time before today 00:00:00 makes no HTTP request'
            );
        } catch (Throwable $e) {
            $this->record('Past appointment skipped', false, $e->getMessage());
        }
    }

    private function verifyTodayAppointmentIsProcessed(): void
    {
        $timezone = config('app.timezone', 'UTC');
        $start = Carbon::now($timezone)->startOfDay()->addDay();
        $patient = $this->patient(['ghl_contact_id' => 'verify-contact']);
        $appointment = $this->appointment($start, $patient);

        $fakeRequests = [];
        $this->resetHttpFakes();
        Http::preventStrayRequests();
        Http::fake(function (ClientRequest $request) use (&$fakeRequests) {
            $method = strtoupper($request->method());
            $url = $request->url();
            $fakeRequests[] = "{$method} {$url}";
            $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');

            if (str_contains($path, '/calendars/events/appointments')) {
                return Http::response([
                    'id' => 'verify-ghl-appointment-id',
                    'appointment' => ['id' => 'verify-ghl-appointment-id'],
                    'event' => ['id' => 'verify-ghl-appointment-id'],
                ], 200);
            }

            if (str_contains($path, '/opportunities/search')) {
                return Http::response(['opportunities' => []], 200);
            }

            if (str_contains($path, '/opportunities')) {
                return Http::response([
                    'id' => 'verify-opportunity-id',
                    'opportunity' => ['id' => 'verify-opportunity-id'],
                ], 200);
            }

            return Http::response(['id' => 'verify-ok'], 200);
        });

        try {
            DB::beginTransaction();
            $appointment->save();

            $ok = app(GhlSyncService::class)->syncAppointmentToGhl($appointment, 'verify-calendar');
            $appointmentRequests = Http::recorded(function (ClientRequest $request): bool {
                $path = (string) parse_url($request->url(), PHP_URL_PATH);
                return str_contains($path, '/calendars/events/appointments');
            });
            $processed = $appointmentRequests->isNotEmpty();

            $details = 'start_time >= today 00:00:00 reaches appointment API';
            if (! $ok || ! $processed) {
                $responseBody = $appointmentRequests->first()[1]->body() ?? 'no response';
                $details .= '; ok='.($ok ? 'true' : 'false')
                    .'; response: '.$responseBody
                    .'; requests: '.(implode(' | ', $fakeRequests) ?: 'none');
            }

            $this->record('Today/future appointment processed', $ok && $processed, $details);
        } catch (Throwable $e) {
            $this->record('Today/future appointment processed', false, $e->getMessage());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }

    private function verifyMissingContactIsSafe(): void
    {
        $patient = $this->patient(['email' => null, 'phone' => null, 'ghl_contact_id' => null]);

        $this->resetHttpFakes();
        Http::preventStrayRequests();
        Http::fake();

        try {
            $ok = app(GhlSyncService::class)->syncPatientToGhl($patient);
            $this->record(
                'Missing phone/email handled',
                ! $ok && Http::recorded()->count() === 0,
                'patient is skipped without a request or exception'
            );
        } catch (Throwable $e) {
            $this->record('Missing phone/email handled', false, $e->getMessage());
        }
    }

    private function verifyDatabaseRows(): void
    {
        try {
            $appointment = CurveAppointment::find(2304);
            $patient = CurvePatient::where('curve_id', 24542)->first();

            $appointmentOk = $appointment !== null;
            $patientOk = $patient !== null && (string) $patient->ghl_contact_id === 'TSweHoxc6gOJLbZj45ff';

            $this->record(
                'CurveAppointment local DB check',
                $appointmentOk,
                $appointmentOk ? 'row id 2304 exists' : 'row id 2304 not found'
            );

            $this->record(
                'CurvePatient local DB check',
                $patientOk,
                $patient
                    ? 'curve_id 24542 '.($patientOk ? 'has expected GHL contact ID' : 'has unexpected GHL contact ID')
                    : 'curve_id 24542 not found'
            );
        } catch (Throwable $e) {
            $this->record('Local DB status checks', false, $e->getMessage());
        }
    }

    private function verifyTimeoutAndRetries(): void
    {
        try {
            $method = new ReflectionMethod(GhlSyncService::class, 'httpClient');
            $source = file_get_contents($method->getFileName());
            $start = $method->getStartLine() - 1;
            $body = implode("\n", array_slice(explode("\n", $source), $start, $method->getEndLine() - $method->getStartLine() + 1));

            $ok = preg_match('/Http::timeout\(60\)/', $body) === 1 && preg_match('/->retry\(3\s*,/', $body) === 1;
            $this->record(
                'GHL timeout/retry policy',
                $ok,
                $ok ? 'HTTP client config is 60s timeout and 3 retries' : 'Expected timeout(60) and retry(3, ...) in GhlSyncService::httpClient'
            );
        } catch (Throwable $e) {
            $this->record('GHL timeout/retry policy', false, $e->getMessage());
        }
    }

    private function verifyCurve405Fallback(): void
    {
        try {
            $patient = CurvePatient::where('curve_id', 24542)->first();
            if (! $patient) {
                $this->record('Curve API 405 reverse-update fallback', false, 'requires local CurvePatient curve_id 24542');
                return;
            }

            $originalName = $patient->first_name;
            DB::beginTransaction();

            try {
                Http::preventStrayRequests();
                CurveAuth::forgetToken();
                Cache::forget('curve_access_token');

                $tokenUrl = trim((string) config('services.curve.token_url'));
                $curveId = (string) $patient->curve_id;
                $patientPath = '/'.trim((string) config('services.curve.instance'), '/').'/patient/'.$curveId;
                $fakeRequests = [];

                $this->resetHttpFakes();
                Http::fake(function (ClientRequest $request) use ($tokenUrl, $patientPath, $curveId, &$fakeRequests) {
                    $method = strtoupper($request->method());
                    $url = $request->url();
                    $fakeRequests[] = "{$method} {$url}";

                    $data = $request->data();
                    $body = $request->body();
                    $isTokenRequest = ($tokenUrl !== '' && str_starts_with($url, $tokenUrl))
                        || $method === 'POST' && parse_url($url, PHP_URL_PATH) === parse_url($tokenUrl, PHP_URL_PATH)
                        || ($method === 'POST' && (
                            ($data['grant_type'] ?? null) === 'client_credentials'
                            || str_contains($body, 'grant_type=client_credentials')
                            || str_contains($url, 'oauth')
                            || str_contains($url, 'token')
                        ));

                    if ($isTokenRequest) {
                        return Http::response([
                            'access_token' => 'verify-curve-token',
                            'token_type' => 'Bearer',
                            'expires_in' => 3600,
                        ], 200);
                    }

                    $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');
                    if ($method === 'PUT' && (str_ends_with($path, $patientPath) || str_ends_with($path, '/patient/'.$curveId))) {
                        return Http::response(['message' => 'Method Not Allowed'], 405);
                    }

                    return Http::response([], 200);
                });

                app(PatientService::class)->findOrCreateFromGhl([
                    'id' => (string) $patient->ghl_contact_id,
                    'firstName' => ($originalName ?: 'Verify').' Diagnostic',
                ], 0, 0);

                $fresh = $patient->fresh();
                $putCount = Http::recorded(function (ClientRequest $request): bool {
                    return strtoupper($request->method()) === 'PUT'
                        && str_contains($request->url(), '/patient/');
                })->count();

                $ok = $fresh !== null && $fresh->first_name !== $originalName && $putCount >= 1;
                $details = $ok
                    ? '405 was handled; local change was verified then rolled back'
                    : '405 check failed; requests: '.(implode(' | ', $fakeRequests) ?: 'none');

                $this->record('Curve API 405 reverse-update fallback', $ok, $details);
            } finally {
                DB::rollBack();
                CurveAuth::forgetToken();
                Cache::forget('curve_access_token');
            }
        } catch (Throwable $e) {
            $this->record(
                'Curve API 405 reverse-update fallback',
                false,
                $e->getMessage().'; requests: '.(implode(' | ', $fakeRequests ?? []) ?: 'none')
            );
        }
    }

    private function appointment(Carbon $start, ?CurvePatient $patient = null): CurveAppointment
    {
        $patient ??= $this->patient(['ghl_contact_id' => null]);

        $appointment = new CurveAppointment([
            'curve_id' => 'verify-appointment',
            'curve_patient_id' => $patient->curve_id,
            'curve_clinic_id' => 1,
            'start_time' => $start,
            'timezone' => config('app.timezone', 'UTC'),
            'length_minutes' => 30,
        ]);

        $appointment->setRelation('patient', $patient);

        return $appointment;
    }

    private function patient(array $attributes = []): CurvePatient
    {
        return new CurvePatient($attributes + [
            'id' => 987654,
            'curve_id' => 987654,
            'first_name' => 'Verify',
            'last_name' => 'Patient',
            'email' => 'verify@example.invalid',
            'phone' => '+14165550123',
            'ghl_contact_id' => 'verify-contact',
        ]);
    }

    private function record(string $check, bool $passed, string $details): void
    {
        $this->results[] = [
            'check' => $check,
            'status' => $passed ? 'PASSED' : 'FAILED',
            'details' => $details,
        ];
    }

    private function resetHttpFakes(): void
    {
        Http::swap(new HttpFactory());
    }
}