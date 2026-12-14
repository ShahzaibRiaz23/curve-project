<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CurveAppointment;
use App\Models\CurvePatient;
use App\Models\GhlLocation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class GhlAppointmentImportService
{
    /** @var array<string, array<string, mixed>> */
    protected array $contactCache = [];
    protected ?GhlLocation $activeLocation = null;

    public function __construct(
        protected GhlSyncService $ghlSyncService,
        protected PatientService $patientService,
        protected AppointmentService $appointmentService
    ) {
    }

    public function forLocation(?GhlLocation $location): static
    {
        $clone = clone $this;
        $clone->activeLocation = $location;

        return $clone;
    }

    public function syncAppointments(): array
    {
        $locations = $this->activeLocation
            ? collect([$this->activeLocation])
            : GhlLocation::where('is_active', true)->orderBy('id')->get();

        if ($locations->isEmpty()) {
            $fallbackLocationId = (string) config('services.ghl.location_id', '');
            $fallbackToken = (string) config('services.ghl.access_token', '');
            $fallbackCalendars = $this->calendarIds();

            if ($fallbackCalendars === []) {
                return $this->failedSummary('No GHL calendar ID is configured.');
            }

            if ($fallbackLocationId === '' || $fallbackToken === '') {
                return $this->failedSummary('GHL location ID and access token must be configured.');
            }

            return $this->syncAppointmentsForLocation(null, $fallbackLocationId, $fallbackToken, $fallbackCalendars);
        }

        $summary = [
            'entity' => 'ghl_appointments',
            'fetched' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        $hasAnyCalendar = false;

        foreach ($locations as $location) {
            $locationId = trim((string) $location->ghl_location_id);
            $accessToken = trim((string) $location->access_token);
            $calendarIds = $this->locationCalendarIds($location);

            if ($calendarIds === []) {
                continue;
            }

            $hasAnyCalendar = true;

            if ($locationId === '' || $accessToken === '') {
                $summary['errors'][] = [
                    'id' => $location->id,
                    'message' => "GHL location [{$location->name}] is missing location ID or access token.",
                ];

                continue;
            }

            $locSummary = $this->syncAppointmentsForLocation($location, $locationId, $accessToken, $calendarIds);
            $summary['fetched'] += $locSummary['fetched'];
            $summary['created'] += $locSummary['created'];
            $summary['updated'] += $locSummary['updated'];
            $summary['skipped'] += $locSummary['skipped'];
            foreach ($locSummary['errors'] as $err) {
                $summary['errors'][] = $err;
            }
        }

        if (!$hasAnyCalendar && $summary['errors'] === []) {
            return $this->failedSummary('No GHL calendar ID is configured.');
        }

        return $summary;
    }

    protected function syncAppointmentsForLocation(
        ?GhlLocation $location,
        string $locationId,
        string $accessToken,
        array $calendarIds
    ): array {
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

        $scopedImporter = $this->forLocation($location);
        $endpoint = rtrim((string) config('services.ghl.base_url'), '/') . '/calendars/events';

        foreach ($calendarIds as $calendarId) {
            try {
                $response = $this->httpClient($accessToken)
                    ->get($endpoint, [
                        'locationId' => $locationId,
                        'calendarId' => $calendarId,
                        'startTime' => $start->getTimestampMs(),
                        'endTime' => $end->getTimestampMs(),
                    ]);

                if ($response->failed()) {
                    Log::warning('GHL appointment list request failed.', [
                        'location_id' => $locationId,
                        'location_name' => $location?->name,
                        'calendar_id' => $calendarId,
                        'status' => $response->status(),
                        'body' => substr($response->body(), 0, 500),
                    ]);

                    throw new RuntimeException("GHL appointment list failed with HTTP {$response->status()} {$response->reason()}.");
                }

                $events = $response->json('events', []);
                if (!is_array($events)) {
                    throw new RuntimeException('GHL appointment list returned an invalid events collection.');
                }
            } catch (Throwable $e) {
                $summary['errors'][] = ['id' => $calendarId, 'message' => $e->getMessage()];

                continue;
            }

            foreach ($events as $event) {
                if (!is_array($event)) {
                    $summary['skipped']++;

                    continue;
                }

                $summary['fetched']++;

                try {
                    $eventWithLocation = $event;
                    if (empty($eventWithLocation['locationId'])) {
                        $eventWithLocation['locationId'] = $locationId;
                    }
                    if (empty($eventWithLocation['calendarId'])) {
                        $eventWithLocation['calendarId'] = $calendarId;
                    }

                    $result = $scopedImporter->syncAppointmentToCurve($eventWithLocation, 'poll');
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

    public function handleWebhookPayload(array $payload): array
    {
        $eventType = (string) ($payload['type'] ?? $payload['event'] ?? $payload['eventType'] ?? '');
        $data = $payload['appointment']
            ?? data_get($payload, 'data.appointment')
            ?? (is_array($payload['data'] ?? null) ? $payload['data'] : $payload);

        if (!is_array($data) || !str_contains(strtolower($eventType), 'appointment')) {
            Log::info('GHL webhook ignored', ['type' => $eventType]);

            return ['status' => 'ignored', 'reason' => 'Unhandled event type'];
        }

        $ghlLocationId = (string) (
            $data['locationId']
            ?? data_get($data, 'location.id')
            ?? $payload['locationId']
            ?? data_get($payload, 'location.id')
            ?? ''
        );
        $calendarId = (string) ($data['calendarId'] ?? data_get($data, 'calendar.id') ?? '');

        $location = $this->resolveLocation($ghlLocationId !== '' ? $ghlLocationId : null, $calendarId !== '' ? $calendarId : null);

        return $this->forLocation($location)->syncAppointmentToCurve($data, $eventType);
    }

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

        $eventLocationId = (string) ($event['locationId'] ?? data_get($event, 'location.id') ?? '');
        $eventCalendarId = (string) ($event['calendarId'] ?? data_get($event, 'calendar.id') ?? '');
        $location = $this->resolveLocation(
            $eventLocationId !== '' ? $eventLocationId : null,
            $eventCalendarId !== '' ? $eventCalendarId : null,
            $appointment
        );
        $scoped = $this->forLocation($location);
        $scopedSync = $this->ghlSyncService->forLocation($location);

        $ghlStatus = strtolower((string) ($event['appointmentStatus'] ?? $event['status'] ?? ''));
        $isCancelled = str_contains(strtolower($eventType), 'delete')
            || in_array($ghlStatus, ['cancel', 'cancelled', 'canceled'], true);

        if ($isCancelled) {
            if (!$appointment) {
                return ['status' => 'ignored', 'reason' => 'Cancelled GHL appointment is not linked locally'];
            }

            if (strtolower((string) $appointment->status) !== 'cancel') {
                $appointment = $this->appointmentService->cancelAppointment((string) $appointment->curve_id);
            }

            $appointment->forceFill([
                'ghl_appointment_id' => $ghlAppointmentId,
                'ghl_location_id' => $location?->ghl_location_id ?? $appointment->ghl_location_id,
                'status' => 'Cancel',
                'ghl_appointment_status' => $ghlStatus ?: 'deleted',
                'ghl_synced_at' => now(),
            ])->save();
            $calendarId = (string) ($eventCalendarId !== '' ? $eventCalendarId : $scopedSync->calendarIdForAppointment($appointment));
            $scopedSync->markAppointmentSyncedFromGhl($appointment, $calendarId);

            return [
                'status' => 'updated',
                'appointment_id' => (int) $appointment->id,
                'ghl_appointment_id' => $ghlAppointmentId,
            ];
        }

        $calendarId = $eventCalendarId;
        if ($calendarId === '' && $location && trim((string) $location->calendar_id) !== '') {
            $calendarId = trim((string) $location->calendar_id);
        }
        if ($calendarId === '') {
            $calendarId = (string) config('services.ghl.calendar_id', '');
        }
        if ($calendarId === '' && $appointment) {
            $calendarId = $scopedSync->calendarIdForAppointment($appointment);
        }
        if ($calendarId === '') {
            $calendarIds = $location ? $scoped->locationCalendarIds($location) : $scoped->calendarIds();
            $calendarId = count($calendarIds) === 1 ? $calendarIds[0] : '';
        }

        $mapping = $scoped->curveMapping($calendarId, $location);
        if (!$appointment && (!($mapping['clinic_id'] ?? null) || !($mapping['provider_id'] ?? null) || !($mapping['operatory_id'] ?? null))) {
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

        $accessToken = $scoped->resolveAccessToken($location);
        $contactData = $scoped->fetchContact($contactId, $accessToken);
        $contactData['id'] = $contactData['id'] ?? $contactId;
        $patient = $this->patientService->findOrCreateFromGhl(
            $contactData,
            (int) ($mapping['clinic_id'] ?? 0),
            (int) ($mapping['provider_id'] ?? 0)
        );

        $patientUpdates = [];
        if (!$patient->ghl_contact_id) {
            $patientUpdates['ghl_contact_id'] = $contactId;
        }
        if ($location && empty($patient->ghl_location_id)) {
            $patientUpdates['ghl_location_id'] = $location->ghl_location_id;
        }
        if ($patientUpdates !== []) {
            $patient->forceFill($patientUpdates)->save();
        }
        $scopedSync->markPatientSyncedFromGhl($patient);

        $timezone = (string) ($event['timezone'] ?? $appointment->timezone ?? 'America/Toronto');
        $startValue = $event['startTime'] ?? $event['start_time'] ?? null;
        if (!is_string($startValue) || trim($startValue) === '') {
            throw new RuntimeException('GHL appointment is missing startTime.');
        }

        $startTime = Carbon::parse($startValue)->timezone($timezone);
        $endValue = $event['endTime'] ?? $event['end_time'] ?? null;
        if (is_string($endValue) && strlen(trim($endValue)) > 0) {
            $endTime = Carbon::parse($endValue)->timezone($timezone);
            if ($endTime->lte($startTime)) {
                throw new RuntimeException('GHL appointment endTime must be later than startTime.');
            }
            $length = (int) $startTime->diffInMinutes($endTime);
        } else {
            $length = (int) ($appointment->length_minutes ?? 30);
        }

        if ($length <= 0) {
            throw new RuntimeException('GHL appointment duration must be greater than zero.');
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

        $changed = !$appointment
            || (int) $appointment->curve_patient_id !== (int) $patient->curve_id
            || (string) $appointment->start_time !== $startTime->format('Y-m-d H:i:s')
            || (int) $appointment->length_minutes !== $length
            || (string) $appointment->curve_clinic_id !== (string) $clinicId
            || (string) $appointment->curve_provider_id !== (string) $providerId
            || (string) $appointment->curve_operatory_id !== (string) $operatoryId
            || (string) $appointment->status !== $status;

        if (!$changed) {
            $appointment->forceFill([
                'ghl_appointment_id' => $ghlAppointmentId,
                'ghl_location_id' => $location?->ghl_location_id ?? $appointment->ghl_location_id,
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
            'ghl_location_id' => $location?->ghl_location_id ?? $appointment->ghl_location_id,
            'timezone' => $timezone,
            'status' => $status,
            'ghl_appointment_status' => $ghlStatus !== '' ? $ghlStatus : $appointment->ghl_appointment_status,
            'ghl_synced_at' => now(),
        ])->save();
        $scopedSync->markAppointmentSyncedFromGhl($appointment, $calendarId);

        return [
            'status' => $changed
                ? ($appointment->wasRecentlyCreated ? 'created' : 'updated')
                : ($ghlStatusChanged ? 'updated' : 'unchanged'),
            'appointment_id' => (int) $appointment->id,
            'ghl_appointment_id' => $ghlAppointmentId,
        ];
    }

    protected function resolveLocation(
        ?string $ghlLocationId = null,
        ?string $calendarId = null,
        ?CurveAppointment $appointment = null
    ): ?GhlLocation {
        if ($this->activeLocation && $ghlLocationId === null) {
            return $this->activeLocation;
        }

        if ($ghlLocationId !== null && trim($ghlLocationId) !== '') {
            $loc = GhlLocation::where('ghl_location_id', trim($ghlLocationId))->first();
            if ($loc) {
                return $loc;
            }
        }

        if ($calendarId !== null && trim($calendarId) !== '') {
            $cal = trim($calendarId);
            $loc = GhlLocation::where('calendar_id', $cal)->first();
            if ($loc) {
                return $loc;
            }

            $byJson = GhlLocation::where('calendar_ids', 'like', '%' . $cal . '%')->get();
            foreach ($byJson as $candidate) {
                $ids = is_array($candidate->calendar_ids) ? $candidate->calendar_ids : [];
                if (in_array($cal, $ids, true)) {
                    return $candidate;
                }
            }
        }

        if ($appointment) {
            if (!empty($appointment->ghl_location_id)) {
                $loc = GhlLocation::where('ghl_location_id', (string) $appointment->ghl_location_id)->first();
                if ($loc) {
                    return $loc;
                }
            }
            if (!empty($appointment->curve_clinic_id)) {
                $loc = GhlLocation::where('curve_clinic_id', (string) $appointment->curve_clinic_id)->first();
                if ($loc) {
                    return $loc;
                }
            }
        }

        return $this->activeLocation;
    }

    public function resolveAccessToken(?GhlLocation $location = null): string
    {
        $loc = $location ?? $this->activeLocation;
        if ($loc && trim((string) $loc->access_token) !== '') {
            return trim((string) $loc->access_token);
        }

        return (string) config('services.ghl.access_token', '');
    }

    public function fetchContact(string $contactId, ?string $accessToken = null): array
    {
        $token = $accessToken ?? $this->resolveAccessToken();
        $cacheKey = sha1($token . '|' . $contactId);

        if (isset($this->contactCache[$cacheKey])) {
            return $this->contactCache[$cacheKey];
        }

        $response = $this->httpClient($token)
            ->get(rtrim((string) config('services.ghl.base_url'), '/') . '/contacts/' . rawurlencode($contactId));

        if ($response->failed()) {
            throw new RuntimeException("GHL contact fetch failed with HTTP {$response->status()} {$response->reason()}.");
        }

        $contact = $response->json('contact') ?? $response->json();
        if (!is_array($contact) || empty($contact['id'])) {
            throw new RuntimeException("GHL contact [{$contactId}] response did not contain a contact ID.");
        }

        $this->contactCache[$cacheKey] = $contact;

        return $contact;
    }

    public function curveMapping(string $calendarId, ?GhlLocation $location = null): array
    {
        $loc = $location ?? $this->activeLocation;
        if ($loc) {
            return [
                'clinic_id' => $loc->curve_clinic_id,
                'provider_id' => $loc->curve_provider_id,
                'operatory_id' => $loc->curve_operatory_id,
            ];
        }

        $mappings = (array) config('services.ghl.curve_calendar_map', []);
        $mapping = $mappings[$calendarId] ?? $mappings['default'] ?? [];

        return is_array($mapping) ? $mapping : [];
    }

    public function locationCalendarIds(GhlLocation $location): array
    {
        $ids = [];
        if (is_array($location->calendar_ids)) {
            $ids = array_merge($ids, $location->calendar_ids);
        }
        if (trim((string) $location->calendar_id) !== '') {
            $ids[] = trim((string) $location->calendar_id);
        }

        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }

    public function calendarIds(): array
    {
        $locations = GhlLocation::where('is_active', true)->orderBy('id')->get();
        if ($locations->isNotEmpty()) {
            $allIds = [];
            foreach ($locations as $loc) {
                $allIds = array_merge($allIds, $this->locationCalendarIds($loc));
            }

            return array_values(array_unique($allIds));
        }

        $ids = (array) config('services.ghl.calendar_ids', []);
        $defaultId = (string) config('services.ghl.calendar_id', '');
        if ($defaultId !== '') {
            $ids[] = $defaultId;
        }

        $mappedIds = array_keys((array) config('services.ghl.curve_calendar_map', []));
        $ids = array_merge($ids, array_filter($mappedIds, fn($id): bool => (string) $id !== 'default'));

        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }

    protected function curveStatus(string $ghlStatus, ?string $existingStatus): string
    {
        return match ($ghlStatus) {
            'new', 'confirmed', 'active' => 'Active',
            default => $existingStatus ?: 'Active',
        };
    }

    protected function httpClient(?string $accessToken = null): PendingRequest
    {
        $token = $accessToken ?? $this->resolveAccessToken();

        return Http::timeout(30)
            ->retry(3, 500, function (Throwable $exception): bool {
                if ($exception instanceof ConnectionException) {
                    return true;
                }

                if ($exception instanceof RequestException) {
                    $status = $exception->response->status();

                    return $status === 429 || $exception->response->serverError();
                }

                return false;
            }, false)
            ->withHeaders($this->headers($token));
    }

    protected function headers(?string $accessToken = null): array
    {
        $token = $accessToken ?? $this->resolveAccessToken();
        $version = (string) config('services.ghl.api_version', '2021-07-28');

        return [
            'Authorization' => 'Bearer ' . $token,
            'Version' => $version !== '' ? $version : '2021-07-28',
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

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