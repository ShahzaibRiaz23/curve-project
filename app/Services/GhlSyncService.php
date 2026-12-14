<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CurveAppointment;
use App\Models\CurvePatient;
use App\Models\GhlLocation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GhlSyncService
{
    protected string $baseUrl;
    protected string $accessToken;
    protected string $locationId;
    protected ?GhlLocation $activeLocation = null;

    public function __construct(?GhlLocation $location = null)
    {
        $this->baseUrl = (string) config('services.ghl.base_url', env('GHL_API_BASE_URL', 'https://services.leadconnectorhq.com'));
        $this->applyLocation($location);
    }

    public function forLocation(?GhlLocation $location): static
    {
        $clone = clone $this;
        $clone->applyLocation($location);

        return $clone;
    }

    protected function applyLocation(?GhlLocation $location): void
    {
        $this->activeLocation = $location;

        if ($location) {
            $this->accessToken = trim((string) $location->access_token) !== ''
                ? trim((string) $location->access_token)
                : (string) config('services.ghl.access_token', '');
            $this->locationId = trim((string) $location->ghl_location_id) !== ''
                ? trim((string) $location->ghl_location_id)
                : (string) config('services.ghl.location_id', '');

            return;
        }

        $this->accessToken = (string) config('services.ghl.access_token', '');
        $this->locationId = (string) config('services.ghl.location_id', '');
    }

    public function resolveLocationForPatient(CurvePatient $patient): ?GhlLocation
    {
        if (!empty($patient->ghl_location_id)) {
            $byGhlId = GhlLocation::where('ghl_location_id', (string) $patient->ghl_location_id)->first();
            if ($byGhlId) {
                return $byGhlId;
            }

            if (is_numeric($patient->ghl_location_id)) {
                $byPk = GhlLocation::find((int) $patient->ghl_location_id);
                if ($byPk) {
                    return $byPk;
                }
            }
        }

        $clinicId = (string) ($patient->curve_clinic_id ?? data_get($patient->raw, 'clinicId', ''));
        if ($clinicId !== '') {
            $byClinic = GhlLocation::where('curve_clinic_id', $clinicId)->first();
            if ($byClinic) {
                return $byClinic;
            }
        }

        return $this->activeLocation;
    }

    public function resolveLocationForAppointment(CurveAppointment $appointment, ?CurvePatient $patient = null): ?GhlLocation
    {
        if (!empty($appointment->ghl_location_id)) {
            $byGhlId = GhlLocation::where('ghl_location_id', (string) $appointment->ghl_location_id)->first();
            if ($byGhlId) {
                return $byGhlId;
            }

            if (is_numeric($appointment->ghl_location_id)) {
                $byPk = GhlLocation::find((int) $appointment->ghl_location_id);
                if ($byPk) {
                    return $byPk;
                }
            }
        }

        $clinicId = (string) ($appointment->curve_clinic_id ?? data_get($appointment->raw, 'clinicId', ''));
        if ($clinicId !== '') {
            $byClinic = GhlLocation::where('curve_clinic_id', $clinicId)->first();
            if ($byClinic) {
                return $byClinic;
            }
        }

        if ($patient) {
            return $this->resolveLocationForPatient($patient);
        }

        return $this->activeLocation;
    }

    public function testConnection(): void
    {
        $url = "{$this->baseUrl}/contacts/?locationId={$this->locationId}&limit=1";

        try {
            $response = $this->httpClient()->get($url);

            echo "Status Code: " . $response->status() . PHP_EOL;

            if ($response->successful()) {
                echo "SUCCESS! GHL API connected." . PHP_EOL;
            } else {
                echo "ERROR: " . $response->body() . PHP_EOL;
            }
        } catch (Throwable $e) {
            echo "EXCEPTION: " . $e->getMessage() . PHP_EOL;
        }
    }

    public function syncPatientToGhl(CurvePatient $patient): bool
    {
        $resolvedLocation = $this->resolveLocationForPatient($patient);
        if ($resolvedLocation && $resolvedLocation->ghl_location_id !== $this->locationId) {
            return $this->forLocation($resolvedLocation)->syncPatientToGhl($patient);
        }

        if ($this->accessToken === '' || $this->locationId === '') {
            Log::error('GHL patient sync requires an access token and location ID.');

            return false;
        }

        $isUpdate = !empty($patient->ghl_contact_id);
        $payload = $this->patientPayload($patient, !$isUpdate);

        if (!$isUpdate && empty($payload['email']) && empty($payload['phone'])) {
            Log::info('GHL patient sync skipped [reason=missing_contact]', [
                'patient_id' => $patient->id,
                'curve_id' => $patient->curve_id,
            ]);

            return false;
        }

        $syncHash = $this->hashPayload($payload);

        if ($isUpdate && hash_equals((string) $patient->ghl_sync_hash, $syncHash)) {
            return true;
        }

        try {
            $duplicateContactConflict = false;

            if ($isUpdate) {
                $url = "{$this->baseUrl}/contacts/{$patient->ghl_contact_id}";
                $response = $this->httpClient()->put($url, $payload);
            } else {
                $url = "{$this->baseUrl}/contacts/upsert";
                $payload['tags'] = ['Curve Patient'];
                $response = $this->httpClient()->post($url, $payload);

                if (
                    $response->status() === 400
                    && str_contains(strtolower($response->body()), 'invalid country calling code')
                    && isset($payload['phone'])
                ) {
                    unset($payload['phone']);
                    if (!empty($payload['email'])) {
                        $response = $this->httpClient()->post($url, $payload);
                    }
                }

                $duplicateContactId = (string) $response->json('meta.contactId', '');
                if ($response->status() === 400 && $duplicateContactId !== '') {
                    $alreadyLinked = CurvePatient::where('ghl_contact_id', $duplicateContactId)
                        ->where('id', '!=', $patient->id)
                        ->exists();

                    if (!$alreadyLinked) {
                        $existingResponse = $this->httpClient()
                            ->get("{$this->baseUrl}/contacts/{$duplicateContactId}");
                        $existingContact = $existingResponse->json('contact', []);

                        if ($existingResponse->successful() && is_array($existingContact)) {
                            $patient->forceFill(['ghl_contact_id' => $duplicateContactId])->save();
                            $updatePayload = $this->patientPayload($patient, false);
                            $syncHash = $this->hashPayload($updatePayload);
                            $response = $this->httpClient()
                                ->put("{$this->baseUrl}/contacts/{$duplicateContactId}", $updatePayload);
                        } else {
                            $duplicateContactConflict = true;
                        }
                    } else {
                        $duplicateContactConflict = true;
                    }
                }
            }

            if ($response->failed()) {
                $body = $response->json();
                $validationFields = is_array($body['errors'] ?? null) ? array_keys($body['errors']) : [];
                Log::error("GHL patient sync failed for CurvePatient {$patient->id}.", [
                    'http_status' => $response->status(),
                    'location_id' => $this->locationId,
                    'validation_fields' => $validationFields,
                    'duplicate_contact_conflict' => $duplicateContactConflict,
                    'response_body' => $response->body(),
                ]);

                return false;
            }

            $ghlContactId = $response->json('contact.id') ?? $response->json('id') ?? $patient->ghl_contact_id;

            if ($ghlContactId) {
                $patient->forceFill([
                    'ghl_contact_id' => $ghlContactId,
                    'ghl_location_id' => $this->locationId,
                    'ghl_synced_at' => now(),
                    'ghl_sync_hash' => $syncHash,
                ])->save();

                return true;
            }

            return false;
        } catch (Throwable $e) {
            Log::error("GHL patient sync exception for CurvePatient {$patient->id}: " . $e->getMessage());

            return false;
        }
    }

    public function syncAppointmentToGhl(CurveAppointment $appointment, string $calendarId): bool
    {
        try {
            $patient = $appointment->patient ?? CurvePatient::where('curve_id', $appointment->curve_patient_id)->first();
            $resolvedLocation = $this->resolveLocationForAppointment($appointment, $patient);

            if ($resolvedLocation && $resolvedLocation->ghl_location_id !== $this->locationId) {
                return $this->forLocation($resolvedLocation)->syncAppointmentToGhl($appointment, $calendarId);
            }

            return $this->syncAppointmentToGhlInternal($appointment, $calendarId, $patient);
        } catch (Throwable $e) {
            Log::error("GHL appointment sync exception for CurveAppointment {$appointment->id}: " . $e->getMessage());

            return false;
        }
    }

    protected function syncAppointmentToGhlInternal(
        CurveAppointment $appointment,
        string $calendarId,
        ?CurvePatient $patient = null
    ): bool {
        if ($this->accessToken === '' || $this->locationId === '' || $calendarId === '') {
            Log::error("GHL appointment sync configuration is incomplete for CurveAppointment {$appointment->id}.");

            return false;
        }

        if (!empty($appointment->start_time)) {
            $timezone = $appointment->timezone ?: config('app.timezone', 'UTC');
            $localStartTime = $appointment->start_time instanceof Carbon
                ? $appointment->start_time->format('Y-m-d H:i:s')
                : (string) $appointment->start_time;

            $appointmentDate = Carbon::parse($localStartTime, $timezone);
            $todayStart = Carbon::now($timezone)->startOfDay();

            if ($appointmentDate->lt($todayStart)) {
                Log::info("GHL appointment sync skipped past appointment {$appointment->id} (start_time: {$appointment->start_time}).");

                return true;
            }
        }

        $patient = $patient ?? $appointment->patient ?? CurvePatient::where('curve_id', $appointment->curve_patient_id)->first();

        if (!$patient) {
            Log::warning("GHL appointment sync skipped: CurvePatient not found for appointment {$appointment->id}.");

            return false;
        }

        if (empty($patient->ghl_contact_id) && !$this->syncPatientToGhl($patient)) {
            $contact = $this->resolveContactDetails($patient);

            if ($contact['email'] === '' && $contact['phone'] === '') {
                Log::info('GHL appointment sync skipped [reason=missing_patient_contact]', [
                    'appointment_id' => $appointment->id,
                    'curve_id' => $appointment->curve_id,
                    'patient_id' => $patient->id,
                    'curve_patient_id' => $patient->curve_id,
                ]);

                return true;
            }

            Log::warning("GHL appointment sync skipped: Could not sync patient {$patient->id} to GHL.");

            return false;
        }

        $payload = $this->appointmentPayload(
            $appointment,
            $patient,
            $calendarId,
            empty($appointment->ghl_appointment_id)
        );
        $syncHash = $this->hashPayload($payload);

        if ($appointment->ghl_appointment_id && hash_equals((string) $appointment->ghl_sync_hash, $syncHash)) {
            $this->syncOpportunityForAppointment($appointment, $patient);

            return true;
        }

        if (
            $appointment->ghl_appointment_id
            && $appointment->ghl_synced_at
            && Carbon::parse($appointment->ghl_synced_at)->gt(now()->subSeconds(15))
        ) {
            Log::debug("GHL appointment sync skipped echo/loop for CurveAppointment {$appointment->id}.");
            $this->syncOpportunityForAppointment($appointment, $patient);

            return true;
        }

        try {
            if (!empty($appointment->ghl_appointment_id)) {
                $url = "{$this->baseUrl}/calendars/events/appointments/{$appointment->ghl_appointment_id}";
                $response = $this->httpClient()->put($url, $payload);
            } else {
                $url = "{$this->baseUrl}/calendars/events/appointments";
                $response = $this->httpClient()->post($url, $payload);
            }

            if ($response->failed()) {
                Log::error("GHL appointment sync failed for CurveAppointment {$appointment->id} with HTTP {$response->status()}.", [
                    'location_id' => $this->locationId,
                    'response_body' => $response->body(),
                ]);

                return false;
            }

            $ghlAppointmentId = $response->json('id')
                ?? $response->json('appointment.id')
                ?? $response->json('event.id')
                ?? $appointment->ghl_appointment_id;

            if ($ghlAppointmentId) {
                $appointment->forceFill([
                    'ghl_appointment_id' => $ghlAppointmentId,
                    'ghl_location_id' => $this->locationId,
                    'ghl_synced_at' => now(),
                    'ghl_sync_hash' => $syncHash,
                ])->save();

                $this->syncOpportunityForAppointment($appointment, $patient);

                return true;
            }

            return false;
        } catch (Throwable $e) {
            Log::error("GHL appointment sync exception for CurveAppointment {$appointment->id}: " . $e->getMessage());

            return false;
        }
    }

    public function handleWebhookPayload(array $payload): array
    {
        return app(GhlAppointmentImportService::class)->handleWebhookPayload($payload);
    }

    public function syncAppointmentsFromGhl(): array
    {
        return app(GhlAppointmentImportService::class)->syncAppointments();
    }

    public function calendarIdForAppointment(CurveAppointment $appointment): string
    {
        $location = $this->resolveLocationForAppointment($appointment);
        if ($location && trim((string) $location->calendar_id) !== '') {
            return trim((string) $location->calendar_id);
        }

        $calendarId = (string) config('services.ghl.calendar_id', '');
        if ($calendarId !== '') {
            return $calendarId;
        }

        foreach ((array) config('services.ghl.curve_calendar_map', []) as $mappedCalendarId => $mapping) {
            if ((string) ($mapping['clinic_id'] ?? '') === (string) $appointment->curve_clinic_id) {
                return (string) $mappedCalendarId;
            }
        }

        throw new \RuntimeException('No GHL calendar is configured for this Curve appointment.');
    }

    public function markPatientSyncedFromGhl(CurvePatient $patient): void
    {
        $payload = $this->patientPayload($patient, false);
        $patient->forceFill([
            'ghl_synced_at' => now(),
            'ghl_sync_hash' => $this->hashPayload($payload),
        ])->save();
    }

    public function markAppointmentSyncedFromGhl(CurveAppointment $appointment, string $calendarId): void
    {
        $patient = $appointment->patient ?? CurvePatient::where('curve_id', $appointment->curve_patient_id)->first();
        if (!$patient || !$patient->ghl_contact_id) {
            throw new \RuntimeException("GHL contact is not linked to the patient for Curve appointment {$appointment->id}.");
        }

        $payload = $this->appointmentPayload($appointment, $patient, $calendarId);
        $appointment->forceFill([
            'ghl_synced_at' => now(),
            'ghl_sync_hash' => $this->hashPayload($payload),
        ])->save();
    }

    protected function resolveContactDetails(CurvePatient $patient): array
    {
        $email = $this->normalizeEmail((string) $patient->email);
        $phone = $this->normalizePhone((string) $patient->phone);

        $raw = is_array($patient->raw) ? $patient->raw : [];

        if ($phone === '') {
            foreach (['cellPhone.number', 'homePhone.number', 'workPhone.number'] as $path) {
                $candidate = $this->normalizePhone((string) data_get($raw, $path, ''));
                if ($candidate !== '') {
                    $phone = $candidate;
                    break;
                }
            }
        }

        if ($email === '' || $phone === '') {
            $fallbackCurveIds = array_values(array_filter([
                (string) ($raw['householdHeadContactId'] ?? data_get($raw, 'headOfHousehold.id', '')),
                (string) ($raw['responsiblePartyContactId'] ?? ''),
            ], fn (string $id) => $id !== '' && $id !== (string) $patient->curve_id));

            if ($fallbackCurveIds !== []) {
                $relatives = CurvePatient::whereIn('curve_id', $fallbackCurveIds)->get();
                foreach ($fallbackCurveIds as $relCurveId) {
                    $relative = $relatives->firstWhere('curve_id', $relCurveId);
                    if (!$relative) {
                        continue;
                    }

                    if ($email === '') {
                        $email = $this->normalizeEmail((string) $relative->email);
                    }
                    if ($phone === '') {
                        $phone = $this->normalizePhone((string) $relative->phone);
                    }

                    if ($email !== '' && $phone !== '') {
                        break;
                    }
                }
            }
        }

        return [
            'email' => $email,
            'phone' => $phone,
        ];
    }

    protected function normalizeEmail(string $email): string
    {
        $trimmed = trim($email);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_EMAIL) === false) {
            return '';
        }

        return $trimmed;
    }

    protected function normalizePhone(string $phone): string
    {
        $trimmed = trim($phone);
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if (
            $trimmed === ''
            || preg_match('/^[+0-9().\-\s]+$/D', $trimmed) !== 1
            || strlen($digits) < 7
            || strlen($digits) > 15
        ) {
            return '';
        }

        if (substr($trimmed, 0, 1) === '+') {
            return '+' . $digits;
        }

        if (strlen($digits) === 10) {
            return '+1' . $digits;
        }

        if (strlen($digits) === 11 && substr($digits, 0, 1) === '1') {
            return '+' . $digits;
        }

        return '+' . $digits;
    }

    protected function patientPayload(CurvePatient $patient, bool $includeLocation = true): array
    {
        $contact = $this->resolveContactDetails($patient);
        $firstName = trim((string) $patient->first_name);
        $lastName = trim((string) $patient->last_name);

        $data = [
            'firstName' => $firstName ?: null,
            'lastName' => $lastName ?: null,
            'email' => $contact['email'] ?: null,
            'phone' => $contact['phone'] ?: null,
        ];

        if ($includeLocation) {
            $data = ['locationId' => $this->locationId] + $data;
        }

        return array_filter($data, fn ($value) => $value !== null);
    }

    protected function duplicateContactMatchesPatient(array $contact, CurvePatient $patient): bool
    {
        $contactDetails = $this->resolveContactDetails($patient);
        $patientEmail = strtolower($contactDetails['email']);
        $contactEmail = strtolower(trim((string) ($contact['email'] ?? '')));
        if ($patientEmail !== '') {
            return $patientEmail === $contactEmail;
        }

        $patientPhone = preg_replace('/\D+/', '', $contactDetails['phone']) ?? '';
        $contactPhone = preg_replace('/\D+/', '', (string) ($contact['phone'] ?? '')) ?? '';
        $patientFirstName = strtolower(trim((string) $patient->first_name));
        $patientLastName = strtolower(trim((string) $patient->last_name));
        $contactFirstName = strtolower(trim((string) ($contact['firstName'] ?? '')));
        $contactLastName = strtolower(trim((string) ($contact['lastName'] ?? '')));

        return $patientPhone !== ''
            && $patientPhone === $contactPhone
            && $patientFirstName !== ''
            && $patientLastName !== ''
            && $patientFirstName === $contactFirstName
            && $patientLastName === $contactLastName;
    }

    protected function resolveDurationMinutes(CurveAppointment $appointment): int
    {
        if (!empty($appointment->length_minutes) && (int) $appointment->length_minutes > 0) {
            return (int) $appointment->length_minutes;
        }

        $rawLength = is_array($appointment->raw) ? ($appointment->raw['length'] ?? null) : null;
        if (is_numeric($rawLength) && (int) $rawLength > 0) {
            return (int) $rawLength;
        }

        return 30;
    }

    protected function appointmentPayload(
        CurveAppointment $appointment,
        CurvePatient $patient,
        string $calendarId,
        bool $forCreate = true
    ): array {
        $rawTimezone = is_array($appointment->raw) ? ($appointment->raw['timezone'] ?? null) : null;
        $timezone = $appointment->timezone ?: ($rawTimezone ?: 'America/Toronto');
        $localStartTime = $appointment->start_time instanceof Carbon
            ? $appointment->start_time->format('Y-m-d H:i:s')
            : (string) $appointment->start_time;
        $startTime = Carbon::parse($localStartTime, $timezone);
        $endTime = $startTime->copy()->addMinutes($this->resolveDurationMinutes($appointment));

        $payload = [
            'calendarId' => $calendarId,
            'startTime' => $startTime->toIso8601String(),
            'endTime' => $endTime->toIso8601String(),
            'title' => "Curve Appointment #{$appointment->curve_id}",
            'appointmentStatus' => $this->ghlStatus($appointment->status),
            'ignoreFreeSlotValidation' => true,
        ];

        $assignedUserId = trim((string) ($this->activeLocation?->assigned_user_id ?? ''));
        if ($assignedUserId === '') {
            $assignedUserId = (string) config('services.ghl.assigned_user_id', '');
        }
        if ($assignedUserId !== '') {
            $payload['assignedUserId'] = $assignedUserId;
        }

        if ($forCreate) {
            $payload['locationId'] = $this->locationId;
            $payload['contactId'] = $patient->ghl_contact_id;
        }

        return $payload;
    }

    protected function resolveOpportunityMonetaryValue(CurveAppointment $appointment): ?float
    {
        $curveAppointmentId = trim((string) $appointment->curve_id);
        if ($curveAppointmentId === '') {
            return 0.0;
        }

        try {
            $entries = $this->fetchLedgerEntriesForAppointment($appointment);
            if ($entries === null) {
                return null;
            }

            if ($entries === []) {
                return 0.0;
            }

            $total = 0.0;
            foreach ($entries as $entry) {
                if (!is_array($entry)) {
                    continue;
                }

                $entryAppointmentId = (string) (
                    data_get($entry, 'appointment.id')
                    ?? (is_string(data_get($entry, 'appointment.href'))
                        ? basename((string) data_get($entry, 'appointment.href'))
                        : null)
                    ?? data_get($entry, 'appointmentId')
                    ?? data_get($entry, 'appointment_id')
                    ?? ''
                );

                if ($entryAppointmentId !== $curveAppointmentId) {
                    continue;
                }

                $rawAmount = data_get($entry, 'calculations.production')
                    ?? data_get($entry, 'amount')
                    ?? 0;

                if (is_numeric($rawAmount)) {
                    $total += (float) $rawAmount;
                }
            }

            return round($total, 2);
        } catch (Throwable $e) {
            $onceKey = 'curve_ledger_exception_' . sha1($e::class . '|' . $e->getMessage());
            if (Cache::add($onceKey, true, now()->addHour())) {
                Log::debug("Could not resolve ledger revenue for CurveAppointment {$appointment->id}: " . $e->getMessage());
            }

            return null;
        }
    }

    protected function fetchLedgerEntriesForAppointment(CurveAppointment $appointment): ?array
    {
        if (!class_exists(CurveAuth::class)) {
            return null;
        }

        $timezone = $appointment->timezone ?: config('app.timezone', 'America/Toronto');
        $baseDate = $appointment->start_time instanceof Carbon
            ? $appointment->start_time->copy()->timezone($timezone)
            : Carbon::parse((string) ($appointment->start_time ?: now()), $timezone);
        $appointmentDate = $baseDate->copy()->startOfDay();

        $curveNow = CurveAuth::serverNow();
        if (!$curveNow) {
            if (Cache::add('curve_server_clock_unavailable', true, now()->addHour())) {
                Log::warning('Curve server Date header unavailable; skipping ledger lookup until Curve time can be read.');
            }

            return null;
        }

        $latestEndDate = $curveNow
            ->copy()
            ->setTimezone($timezone)
            ->startOfDay()
            ->subDay();

        if ($appointmentDate->gte($latestEndDate)) {
            return [];
        }

        $startDateCarbon = $appointmentDate->copy()->subDay();
        $endDateCarbon = $appointmentDate->copy()->addDays(2);
        if ($endDateCarbon->gt($latestEndDate)) {
            $endDateCarbon = $latestEndDate->copy();
        }

        if ($startDateCarbon->gte($endDateCarbon)) {
            return [];
        }

        $startDate = $startDateCarbon->format('Y-m-d');
        $endDate = $endDateCarbon->format('Y-m-d');

        $cacheKey = 'curve_ledger_entries_' . sha1($startDate . '|' . $endDate);
        $cachedEntries = Cache::get($cacheKey);
        if (is_array($cachedEntries)) {
            return $cachedEntries;
        }

        $response = CurveAuth::get('/ledger_entry', [
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);

        if (!$response->successful()) {
            $body = $response->body();
            $onceKey = 'curve_ledger_error_' . sha1($response->status() . '|' . $body);
            if (Cache::add($onceKey, true, now()->addHour())) {
                Log::warning("Curve /ledger_entry returned HTTP {$response->status()} for appointment {$appointment->curve_id}.", [
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                    'body' => $body,
                ]);
            }

            return null;
        }

        $data = $response->json();

        $entries = is_array($data) && isset($data['objects']) && is_array($data['objects'])
            ? $data['objects']
            : [];
        Cache::put($cacheKey, $entries, now()->addMinutes(30));

        return $entries;
    }

    protected function syncOpportunityForAppointment(CurveAppointment $appointment, CurvePatient $patient): void
    {
        if (empty($patient->ghl_contact_id)) {
            return;
        }

        $pipelineId = trim((string) ($this->activeLocation?->pipeline_id ?? ''));
        if ($pipelineId === '') {
            $pipelineId = (string) config('services.ghl.pipeline_id', '4Ka0TP76ee1AiaQIHp8a');
        }

        $stageId = trim((string) ($this->activeLocation?->appointment_stage_id ?? ''));
        if ($stageId === '') {
            $stageId = (string) config('services.ghl.appointment_stage_id', 'd2e26dbd-cae2-4c01-8c28-77078b709666');
        }

        $patientName = trim("{$patient->first_name} {$patient->last_name}");
        $opportunityName = $patientName !== ''
            ? "{$patientName} - Appt #{$appointment->curve_id}"
            : "Curve Appointment #{$appointment->curve_id}";

        $monetaryValue = $this->resolveOpportunityMonetaryValue($appointment);
        if ($monetaryValue === null) {
            return;
        }

        $updatePayload = [
            'pipelineId' => $pipelineId,
            'pipelineStageId' => $stageId,
            'name' => $opportunityName,
            'status' => 'open',
            'monetaryValue' => $monetaryValue,
        ];

        $createPayload = $updatePayload + [
            'locationId' => $this->locationId,
            'contactId' => (string) $patient->ghl_contact_id,
        ];

        $opportunityHash = $this->hashPayload($createPayload);
        $savedOpportunityHash = (string) ($appointment->ghl_opportunity_sync_hash ?? '');
        if ($savedOpportunityHash !== '' && hash_equals($savedOpportunityHash, $opportunityHash)) {
            return;
        }

        try {
            $existingOpportunityId = $this->findExistingOpportunityId((string) $patient->ghl_contact_id, $pipelineId);

            if ($existingOpportunityId) {
                $response = $this->httpClient()
                    ->put("{$this->baseUrl}/opportunities/{$existingOpportunityId}", $updatePayload);
            } else {
                $response = $this->httpClient()
                    ->post("{$this->baseUrl}/opportunities/", $createPayload);

                $existingIdFromError = (string) $response->json('meta.existingId', '');
                if ($response->status() === 400 && $existingIdFromError !== '') {
                    $response = $this->httpClient()
                        ->put("{$this->baseUrl}/opportunities/{$existingIdFromError}", $updatePayload);
                }
            }

            if ($response->failed()) {
                Log::error("GHL opportunity sync failed for CurveAppointment {$appointment->id} with HTTP {$response->status()}.", [
                    'location_id' => $this->locationId,
                    'response_body' => $response->body(),
                ]);

                return;
            }

            $appointment->forceFill([
                'ghl_opportunity_sync_hash' => $opportunityHash,
            ])->save();
        } catch (Throwable $e) {
            Log::error("GHL opportunity sync exception for CurveAppointment {$appointment->id}: " . $e->getMessage());
        }
    }

    protected function findExistingOpportunityId(string $contactId, string $pipelineId): ?string
    {
        $response = $this->httpClient()
            ->get("{$this->baseUrl}/opportunities/search", [
                'locationId' => $this->locationId,
                'pipelineId' => $pipelineId,
                'contactId' => $contactId,
            ]);

        if ($response->failed()) {
            throw new \RuntimeException("GHL opportunity search failed with HTTP {$response->status()}: {$response->body()}");
        }

        $opportunities = $response->json('opportunities', []);

        if (!is_array($opportunities) || $opportunities === []) {
            return null;
        }

        $firstId = $opportunities[0]['id'] ?? null;

        return is_string($firstId) && $firstId !== '' ? $firstId : null;
    }

    protected function ghlStatus(?string $status): string
    {
        $status = strtolower((string) $status);

        return match ($status) {
            'cancel', 'cancelled', 'canceled' => 'cancelled',
            'showed', 'completed' => 'showed',
            'noshow', 'no show', 'no-show' => 'noshow',
            'new', 'pending' => 'new',
            default => 'confirmed',
        };
    }

    protected function hashPayload(array $payload): string
    {
        ksort($payload);

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    protected function httpClient()
    {
        return Http::timeout(60)
            ->retry(3, 500, function ($exception): bool {
                if ($exception instanceof ConnectionException) {
                    return true;
                }

                if ($exception instanceof RequestException) {
                    $status = $exception->response->status();

                    return $status === 429 || $exception->response->serverError();
                }

                return false;
            }, false)
            ->withHeaders([
                'Authorization' => "Bearer {$this->accessToken}",
                'Version' => 'v3',
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]);
    }
}