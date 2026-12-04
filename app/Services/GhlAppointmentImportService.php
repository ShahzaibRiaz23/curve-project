<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;
use RuntimeException;
use App\Models\CurvePatient;
use Illuminate\Support\Carbon;
use App\Models\CurveAppointment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class GhlAppointmentImportService
{
    /** @var array<string, array<string, mixed>> */
    protected array $contactCache = [];

    public function __construct(
        protected GhlSyncService $ghlSyncService,
        protected PatientService $patientService,
        protected AppointmentService $appointmentService
    ) {}

    /**
     * Pull GHL appointments in the configured rolling window into Curve and the local database.
     *
     * @return array{entity: string, fetched: int, created: int, updated: int, skipped: int, errors: array<int, array{id: mixed, message: string}>}
     */
    public function syncAppointments(): array
    {
        $calendarIds = $this->calendarIds();
        if ($calendarIds === []) {
            return $this->failedSummary('No GHL calendar ID is configured.');
        }

        if (empty(config('services.ghl.location_id')) || empty(config('services.ghl.access_token'))) {
            return $this->failedSummary('GHL location ID and access token must be configured.');
        }

        // Fetch a little earlier to account for calendars whose local timezone is ahead of UTC.
        // Each event is then filtered against the start of its own local day before import.
        $start = Carbon::now()->subDay()->startOfDay();
        $end = Carbon::now()->addDays(max(1, (int) config('services.ghl.sync_lookahead_days', 365)))->endOfDay();
        $summary = [
            'entity' => 'ghl_appointments',
            'fetched' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        foreach ($calendarIds as $calendarId) {
            try {
                $response = Http::withHeaders($this->headers())
                    ->timeout(30)
                    ->get(rtrim((string) config('services.ghl.base_url'), '/').'/calendars/events', [
                        'locationId' => config('services.ghl.location_id'),
                        'calendarId' => $calendarId,
                        'startTime' => $start->getTimestampMs(),
                        'endTime' => $end->getTimestampMs(),
                    ]);

                if ($response->failed()) {
                    throw new RuntimeException("GHL appointment list failed with HTTP {$response->status()} {$response->reason()}.");
                }

                $events = $response->json('events', []);
                if (! is_array($events)) {
                    throw new RuntimeException('GHL appointment list returned an invalid events collection.');
                }
            } catch (Throwable $e) {
                $summary['errors'][] = ['id' => $calendarId, 'message' => $e->getMessage()];

                continue;
            }

            foreach ($events as $event) {
                if (! is_array($event)) {
                    $summary['skipped']++;

                    continue;
                }

                $summary['fetched']++;

                try {
                    $result = $this->syncAppointmentToCurve($event, 'poll');
                    $summary[$result['status'] === 'created' ? 'created' : ($result['status'] === 'updated' ? 'updated' : 'skipped')]++;
                } catch (Throwable $e) {
                    $summary['errors'][] = [
                        'id' => $event['id'] ?? $event['eventId'] ?? null,
                        'message' => $e->getMessage(),
                    ];
                }
            }
        }

        return $summary;
    }

    /**
     * Handle a GHL appointment webhook using the same import path as scheduled polling.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handleWebhookPayload(array $payload): array
    {
        $eventType = (string) ($payload['type'] ?? $payload['event'] ?? $payload['eventType'] ?? '');
        $data = $payload['appointment']
            ?? data_get($payload, 'data.appointment')
            ?? (is_array($payload['data'] ?? null) ? $payload['data'] : $payload);

        if (! is_array($data) || ! str_contains(strtolower($eventType), 'appointment')) {
            Log::info('GHL webhook ignored', ['type' => $eventType]);

            return ['status' => 'ignored', 'reason' => 'Unhandled event type'];
        }

        return $this->syncAppointmentToCurve($data, $eventType);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array{status: string, appointment_id?: int, ghl_appointment_id?: string, reason?: string}
     */
    protected function syncAppointmentToCurve(array $event, string $eventType): array
    {
        $ghlAppointmentId = (string) ($event['id'] ?? $event['eventId'] ?? $event['appointmentId'] ?? '');
        if ($ghlAppointmentId === '') {
            throw new RuntimeException('GHL appointment is missing its appointment ID.');
        }

        $startValue = $event['startTime'] ?? $event['start_time'] ?? null;
        if (is_string($startValue) && trim($startValue) !== '') {
            $timezone = (string) ($event['timezone'] ?? 'America/Toronto');
            $appointmentStart = Carbon::parse($startValue)->timezone($timezone);
            if ($appointmentStart->lt(Carbon::now($timezone)->startOfDay())) {
                return ['status' => 'skipped', 'reason' => 'Past GHL appointments are not imported'];
            }
        }

        $appointment = CurveAppointment::where('ghl_appointment_id', $ghlAppointmentId)->first();
        $ghlStatus = strtolower((string) ($event['appointmentStatus'] ?? $event['status'] ?? ''));
        $isCancelled = str_contains(strtolower($eventType), 'delete')
            || in_array($ghlStatus, ['cancel', 'cancelled', 'canceled'], true);

        if ($isCancelled) {
            if (! $appointment) {
                return ['status' => 'ignored', 'reason' => 'Cancelled GHL appointment is not linked locally'];
            }

            if (strtolower((string) $appointment->status) !== 'cancel') {
                $appointment = $this->appointmentService->cancelAppointment((string) $appointment->curve_id);
            }

            $appointment->forceFill([
                'ghl_appointment_id' => $ghlAppointmentId,
                'status' => 'Cancel',
                'ghl_appointment_status' => $ghlStatus ?: 'deleted',
                'ghl_synced_at' => now(),
            ])->save();
            $calendarId = (string) ($event['calendarId'] ?? $this->ghlSyncService->calendarIdForAppointment($appointment));
            $this->ghlSyncService->markAppointmentSyncedFromGhl($appointment, $calendarId);

            return [
                'status' => 'updated',
                'appointment_id' => (int) $appointment->id,
                'ghl_appointment_id' => $ghlAppointmentId,
            ];
        }

        $calendarId = (string) ($event['calendarId'] ?? '');
        if ($calendarId === '') {
            $calendarId = (string) config('services.ghl.calendar_id', '');
        }
        if ($calendarId === '' && $appointment) {
            $calendarId = $this->ghlSyncService->calendarIdForAppointment($appointment);
        }
        if ($calendarId === '') {
            $calendarIds = $this->calendarIds();
            $calendarId = count($calendarIds) === 1 ? $calendarIds[0] : '';
        }

        $mapping = $this->curveMapping($calendarId);
        if (! $appointment && (! ($mapping['clinic_id'] ?? null) || ! ($mapping['provider_id'] ?? null) || ! ($mapping['operatory_id'] ?? null))) {
            throw new RuntimeException("Curve clinic, provider, and operatory IDs are required for GHL calendar [{$calendarId}].");
        }

        $contactId = (string) ($event['contactId'] ?? data_get($event, 'contact.id', ''));
        if ($contactId === '' && $appointment) {
            $existingPatient = CurvePatient::where('curve_id', $appointment->curve_patient_id)->first();
            $contactId = (string) ($existingPatient->ghl_contact_id ?? '');
        }

        if ($contactId === '') {
            throw new RuntimeException('GHL appointment is missing a contact ID.');
        }

        $contactData = $this->fetchContact($contactId);
        $contactData['id'] = $contactData['id'] ?? $contactId;
        $patient = $this->patientService->findOrCreateFromGhl(
            $contactData,
            (int) ($mapping['clinic_id'] ?? 0),
            (int) ($mapping['provider_id'] ?? 0)
        );

        if (! $patient->ghl_contact_id) {
            $patient->forceFill(['ghl_contact_id' => $contactId])->save();
        }
        $this->ghlSyncService->markPatientSyncedFromGhl($patient);

        $timezone = (string) ($event['timezone'] ?? $appointment->timezone ?? 'America/Toronto');
        $startValue = $event['startTime'] ?? $event['start_time'] ?? null;
        if (! is_string($startValue) || trim($startValue) === '') {
            throw new RuntimeException('GHL appointment is missing startTime.');
        }

        $startTime = Carbon::parse($startValue)->timezone($timezone);
        $endValue = $event['endTime'] ?? $event['end_time'] ?? null;
        $length = is_string($endValue) && strlen(trim($endValue)) > 0
            ? (int) $startTime->diffInMinutes(Carbon::parse($endValue)->timezone($timezone), false)
            : (int) ($appointment->length_minutes ?? 30);
        if ($length <= 0) {
            throw new RuntimeException('GHL appointment endTime must be later than startTime.');
        }

        $clinicId = $mapping['clinic_id'] ?? $appointment?->curve_clinic_id;
        $providerId = $mapping['provider_id'] ?? $appointment?->curve_provider_id;
        $operatoryId = $mapping['operatory_id'] ?? $appointment?->curve_operatory_id;
        $curveData = [
            'patientId' => $patient->curve_id,
            'clinicId' => $clinicId,
            'providerId' => $providerId,
            'operatoryId' => $operatoryId,
            'startTime' => $startTime->format('Y-m-d H:i:s'),
            'length' => $length,
        ];
        $status = $this->curveStatus($ghlStatus, $appointment?->status);
        $ghlStatusChanged = $appointment
            && (string) $appointment->ghl_appointment_status !== $ghlStatus;

        $changed = ! $appointment
            || (int) $appointment->curve_patient_id !== (int) $patient->curve_id
            || (string) $appointment->start_time !== $startTime->format('Y-m-d H:i:s')
            || (int) $appointment->length_minutes !== $length
            || (string) $appointment->curve_clinic_id !== (string) $clinicId
            || (string) $appointment->curve_provider_id !== (string) $providerId
            || (string) $appointment->curve_operatory_id !== (string) $operatoryId
            || (string) $appointment->status !== $status;

        if (! $changed) {
            $appointment->forceFill([
                'ghl_appointment_id' => $ghlAppointmentId,
                'ghl_appointment_status' => $ghlStatus !== '' ? $ghlStatus : $appointment->ghl_appointment_status,
                'ghl_synced_at' => now(),
            ])->save();
        } elseif ($appointment) {
            $appointment = $this->appointmentService->updateAppointment((string) $appointment->curve_id, $curveData);
        } else {
            $appointment = $this->appointmentService->createAppointment($curveData);
        }

        $appointment->forceFill([
            'ghl_appointment_id' => $ghlAppointmentId,
            'timezone' => $timezone,
            'status' => $status,
            'ghl_appointment_status' => $ghlStatus !== '' ? $ghlStatus : $appointment->ghl_appointment_status,
            'ghl_synced_at' => now(),
        ])->save();
        $this->ghlSyncService->markAppointmentSyncedFromGhl($appointment, $calendarId);

        return [
            'status' => $changed
                ? ($appointment->wasRecentlyCreated ? 'created' : 'updated')
                : ($ghlStatusChanged ? 'updated' : 'unchanged'),
            'appointment_id' => (int) $appointment->id,
            'ghl_appointment_id' => $ghlAppointmentId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function fetchContact(string $contactId): array
    {
        if (isset($this->contactCache[$contactId])) {
            return $this->contactCache[$contactId];
        }

        $response = Http::withHeaders($this->headers())
            ->timeout(30)
            ->get(rtrim((string) config('services.ghl.base_url'), '/').'/contacts/'.rawurlencode($contactId));

        if ($response->failed()) {
            throw new RuntimeException("GHL contact fetch failed with HTTP {$response->status()} {$response->reason()}.");
        }

        $contact = $response->json('contact') ?? $response->json();
        if (! is_array($contact) || empty($contact['id'])) {
            throw new RuntimeException("GHL contact [{$contactId}] response did not contain a contact ID.");
        }

        $this->contactCache[$contactId] = $contact;

        return $contact;
    }

    /**
     * @return array{clinic_id?: int, provider_id?: int, operatory_id?: int}
     */
    protected function curveMapping(string $calendarId): array
    {
        $mappings = (array) config('services.ghl.curve_calendar_map', []);
        $mapping = $mappings[$calendarId] ?? $mappings['default'] ?? [];

        return is_array($mapping) ? $mapping : [];
    }

    /**
     * @return array<int, string>
     */
    protected function calendarIds(): array
    {
        $ids = (array) config('services.ghl.calendar_ids', []);
        $defaultId = (string) config('services.ghl.calendar_id', '');
        if ($defaultId !== '') {
            $ids[] = $defaultId;
        }

        $mappedIds = array_keys((array) config('services.ghl.curve_calendar_map', []));
        $ids = array_merge($ids, array_filter($mappedIds, fn ($id): bool => (string) $id !== 'default'));

        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }

    protected function curveStatus(string $ghlStatus, ?string $existingStatus): string
    {
        return match ($ghlStatus) {
            'new', 'confirmed', 'active' => 'Active',
            default => $existingStatus ?: 'Active',
        };
    }

    /**
     * @return array<string, string>
     */
    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.(string) config('services.ghl.access_token'),
            'Version' => 'v3',
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

    /**
     * @return array{entity: string, fetched: int, created: int, updated: int, skipped: int, errors: array<int, array{id: mixed, message: string}>}
     */
    protected function failedSummary(string $message): array
    {
        return [
            'entity' => 'ghl_appointments',
            'fetched' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => [['id' => null, 'message' => $message]],
        ];
    }
}
