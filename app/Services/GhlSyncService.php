<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CurveAppointment;
use App\Models\CurvePatient;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GhlSyncService
{
    protected string $baseUrl;
    protected string $accessToken;
    protected string $locationId;

    public function __construct()
    {
        $this->baseUrl = (string) config('services.ghl.base_url', env('GHL_API_BASE_URL', 'https://services.leadconnectorhq.com'));
        $this->accessToken = (string) config('services.ghl.access_token', env('GHL_ACCESS_TOKEN'));
        $this->locationId = (string) config('services.ghl.location_id', env('GHL_LOCATION_ID'));
    }

    public function testConnection(): void
    {
        $url = "{$this->baseUrl}/contacts/?locationId={$this->locationId}&limit=1";

        try {
            $response = Http::withHeaders($this->getHeaders())->get($url);

            echo "Status Code: " . $response->status() . PHP_EOL;

            if ($response->successful()) {
                echo "SUCCESS! GHL API connected." . PHP_EOL;
            } else {
                echo "ERROR: " . $response->body() . PHP_EOL;
            }
        } catch (Exception $e) {
            echo "EXCEPTION: " . $e->getMessage() . PHP_EOL;
        }
    }

    public function syncPatientToGhl(CurvePatient $patient): bool
    {
        if (empty($patient->email) && empty($patient->phone)) {
            Log::warning("GHL Sync skipped: CurvePatient {$patient->id} has neither email nor phone.");
            return false;
        }

        $payload = array_filter([
            'locationId' => $this->locationId,
            'firstName' => $patient->first_name ?? null,
            'lastName' => $patient->last_name ?? null,
            'email' => $patient->email ?: null,
            'phone' => $patient->phone ?: null,
            'tags' => ['Curve Patient'],
        ], fn($value) => $value !== null);

        try {
            if (!empty($patient->ghl_contact_id)) {
                $url = "{$this->baseUrl}/contacts/{$patient->ghl_contact_id}";
                $response = Http::withHeaders($this->getHeaders())->put($url, $payload);
            } else {
                $url = "{$this->baseUrl}/contacts/";
                $response = Http::withHeaders($this->getHeaders())->post($url, $payload);
            }

            if ($response->failed()) {
                Log::error("GHL patient sync failed for CurvePatient {$patient->id}: " . $response->body());
                return false;
            }

            $ghlContactId = $response->json('contact.id') ?? $response->json('id') ?? $patient->ghl_contact_id;

            if ($ghlContactId) {
                $patient->forceFill([
                    'ghl_contact_id' => $ghlContactId,
                    'ghl_synced_at' => now(),
                ])->save();

                return true;
            }

            return false;
        } catch (Exception $e) {
            Log::error("GHL patient sync exception for CurvePatient {$patient->id}: " . $e->getMessage());
            return false;
        }
    }

    public function syncAppointmentToGhl(CurveAppointment $appointment, string $calendarId): bool
    {
        $patient = $appointment->patient ?? CurvePatient::where('curve_id', $appointment->curve_patient_id)->first();

        if (!$patient) {
            Log::warning("GHL appointment sync skipped: CurvePatient not found for appointment {$appointment->id}.");
            return false;
        }

        if (empty($patient->ghl_contact_id) && !$this->syncPatientToGhl($patient)) {
            Log::warning("GHL appointment sync skipped: Could not sync patient {$patient->id} to GHL.");
            return false;
        }

        $tz = $appointment->timezone ?: 'America/Toronto';
        $startTime = Carbon::parse($appointment->start_time, $tz);
        $endTime = $startTime->copy()->addMinutes((int) ($appointment->length_minutes ?: 30));

        $payload = [
            'calendarId' => $calendarId,
            'locationId' => $this->locationId,
            'contactId' => $patient->ghl_contact_id,
            'startTime' => $startTime->toIso8601String(),
            'endTime' => $endTime->toIso8601String(),
            'title' => "Curve Appointment #{$appointment->curve_id}",
            'appointmentStatus' => 'confirmed',
            'ignoreFreeSlotValidation' => true,
        ];

        try {
            if (!empty($appointment->ghl_appointment_id)) {
                $url = "{$this->baseUrl}/calendars/events/appointments/{$appointment->ghl_appointment_id}";
                $response = Http::withHeaders($this->getCalendarHeaders())->put($url, $payload);
            } else {
                $url = "{$this->baseUrl}/calendars/events/appointments";
                $response = Http::withHeaders($this->getCalendarHeaders())->post($url, $payload);
            }

            if ($response->failed()) {
                Log::error("GHL appointment sync failed for CurveAppointment {$appointment->id}: " . $response->body());
                return false;
            }

            $ghlAppointmentId = $response->json('id')
                ?? $response->json('appointment.id')
                ?? $response->json('event.id')
                ?? $appointment->ghl_appointment_id;

            if ($ghlAppointmentId) {
                $appointment->forceFill([
                    'ghl_appointment_id' => $ghlAppointmentId,
                    'ghl_synced_at' => now(),
                ])->save();

                return true;
            }

            return false;
        } catch (Exception $e) {
            Log::error("GHL appointment sync exception for CurveAppointment {$appointment->id}: " . $e->getMessage());
            return false;
        }
    }
    protected function getHeaders(): array
    {
        return [
            'Authorization' => "Bearer {$this->accessToken}",
            'Version' => '2021-07-28',
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

    protected function getCalendarHeaders(): array
    {
        return [
            'Authorization' => "Bearer {$this->accessToken}",
            'Version' => '2021-04-15',
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }
}