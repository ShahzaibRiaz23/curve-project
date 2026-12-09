<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\CurvePatient;
use Illuminate\Support\Carbon;
use App\Models\CurveAppointment;
use App\Services\GhlSyncService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;

class GhlSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ghl.base_url' => 'https://ghl.test',
            'services.ghl.access_token' => 'test-ghl-token',
            'services.ghl.location_id' => 'location-1',
            'services.ghl.calendar_id' => 'calendar-1',
            'services.ghl.calendar_ids' => ['calendar-1'],
            'services.ghl.curve_calendar_map' => [
                'calendar-1' => [
                    'clinic_id' => 11,
                    'provider_id' => 22,
                    'operatory_id' => 33,
                ],
            ],
            'services.ghl.sync_lookahead_days' => 7,
            'services.curve.api_base' => 'https://curve.test/v1',
            'services.curve.instance' => 'office',
            'services.curve.token_url' => 'https://curve.test/oauth/token',
            'services.curve.client_id' => 'curve-client',
            'services.curve.client_secret' => 'curve-secret',
        ]);

        Cache::forget('curve_access_token');
    }

    public function test_ghl_appointment_creates_and_links_curve_patient_and_appointment(): void
    {
        $startTime = Carbon::now()->addDay()->setTime(10, 0)->toIso8601String();
        $endTime = Carbon::parse($startTime)->addMinutes(30)->toIso8601String();

        Http::fake(function (ClientRequest $request) use ($startTime, $endTime) {
            $url = $request->url();
            $path = (string) parse_url($url, PHP_URL_PATH);

            if ($path === '/calendars/events') {
                return Http::response([
                    'events' => [[
                        'id' => 'ghl-appointment-1',
                        'calendarId' => 'calendar-1',
                        'contactId' => 'ghl-contact-1',
                        'startTime' => $startTime,
                        'endTime' => $endTime,
                        'appointmentStatus' => 'confirmed',
                    ]],
                ]);
            }

            if ($path === '/contacts/ghl-contact-1') {
                return Http::response([
                    'contact' => [
                        'id' => 'ghl-contact-1',
                        'firstName' => 'Sam',
                        'lastName' => 'Patient',
                        'email' => 'sam@example.test',
                        'phone' => '+14165550123',
                    ],
                ]);
            }

            if ($path === '/oauth/token') {
                return Http::response(['access_token' => 'curve-access-token', 'expires_in' => 3600]);
            }

            if ($path === '/v1/office/patient') {
                return Http::response([
                    'patient' => [
                        'id' => 501,
                        'firstName' => 'Sam',
                        'lastName' => 'Patient',
                        'email' => 'sam@example.test',
                        'cellPhone' => ['number' => '+14165550123'],
                        'preferredClinicId' => 11,
                    ],
                ]);
            }

            if ($path === '/v1/office/appointment') {
                return Http::response([
                    'appointment' => [
                        'id' => 'curve-appointment-1',
                        'patientId' => 501,
                        'clinicId' => 11,
                        'providerId' => 22,
                        'operatoryId' => 33,
                        'startTime' => Carbon::parse($startTime)->timezone('America/Toronto')->format('Y-m-d H:i:s'),
                        'length' => 30,
                        'appointmentStatus' => 'Active',
                        'timezone' => 'America/Toronto',
                    ],
                ]);
            }

            return Http::response([], 404);
        });

        $result = app(GhlSyncService::class)->syncAppointmentsFromGhl();

        $this->assertSame(1, $result['fetched']);
        $this->assertSame(1, $result['created']);
        $this->assertSame([], $result['errors']);
        $this->assertDatabaseHas('curve_patients', [
            'curve_id' => 501,
            'ghl_contact_id' => 'ghl-contact-1',
        ]);
        $this->assertDatabaseHas('curve_appointments', [
            'curve_id' => 'curve-appointment-1',
            'ghl_appointment_id' => 'ghl-appointment-1',
            'ghl_appointment_status' => 'confirmed',
            'curve_patient_id' => 501,
        ]);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->method() === 'POST'
            && str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/appointment')
            && (int) ($request->data()['clinicId'] ?? 0) === 11
        );
    }

    public function test_past_ghl_appointments_are_not_imported(): void
    {
        $pastStart = Carbon::now('America/Toronto')->subDay();
        Http::fake(function (ClientRequest $request) use ($pastStart) {
            if ((string) parse_url($request->url(), PHP_URL_PATH) === '/calendars/events') {
                return Http::response([
                    'events' => [[
                        'id' => 'past-ghl-appointment',
                        'calendarId' => 'calendar-1',
                        'contactId' => 'ghl-contact-past',
                        'startTime' => $pastStart->toIso8601String(),
                        'endTime' => $pastStart->copy()->addMinutes(30)->toIso8601String(),
                        'appointmentStatus' => 'confirmed',
                    ]],
                ]);
            }

            return Http::response([], 404);
        });

        $result = app(GhlSyncService::class)->syncAppointmentsFromGhl();

        $this->assertSame(1, $result['fetched']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame([], $result['errors']);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('curve_appointments', 0);
    }

    public function test_patient_changes_are_only_sent_to_ghl_when_sync_hash_changes(): void
    {
        $patient = CurvePatient::create([
            'curve_id' => 502,
            'first_name' => 'Sam',
            'last_name' => 'Patient',
            'email' => 'sam@example.test',
            'phone' => '+14165550123',
            'ghl_contact_id' => 'ghl-contact-2',
        ]);

        Http::fake([
            'ghl.test/contacts/ghl-contact-2' => Http::response([
                'contact' => ['id' => 'ghl-contact-2'],
            ]),
        ]);

        $service = app(GhlSyncService::class);

        $this->assertTrue($service->syncPatientToGhl($patient));
        $this->assertTrue($service->syncPatientToGhl($patient->fresh()));
        Http::assertSentCount(1);
    }

    public function test_duplicate_ghl_contact_is_linked_only_after_identity_matches(): void
    {
        $patient = CurvePatient::create([
            'curve_id' => 506,
            'first_name' => 'Morgan',
            'last_name' => 'Example',
            'email' => 'morgan@example.test',
            'phone' => '+14165550127',
        ]);

        Http::fake(function (ClientRequest $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'POST' && $path === '/contacts/upsert') {
                return Http::response([
                    'meta' => ['contactId' => 'ghl-contact-duplicate'],
                ], 400);
            }

            if ($request->method() === 'GET' && $path === '/contacts/ghl-contact-duplicate') {
                return Http::response([
                    'contact' => [
                        'id' => 'ghl-contact-duplicate',
                        'firstName' => 'Morgan',
                        'lastName' => 'Example',
                        'email' => 'morgan@example.test',
                        'phone' => '+14165550127',
                    ],
                ]);
            }

            if ($request->method() === 'PUT' && $path === '/contacts/ghl-contact-duplicate') {
                return Http::response(['contact' => ['id' => 'ghl-contact-duplicate']]);
            }

            return Http::response([], 404);
        });

        $this->assertTrue(app(GhlSyncService::class)->syncPatientToGhl($patient));
        $this->assertSame('ghl-contact-duplicate', $patient->fresh()->ghl_contact_id);
        Http::assertSentCount(3);
    }

    public function test_duplicate_contact_is_not_linked_when_email_does_not_match(): void
    {
        $patient = CurvePatient::create([
            'curve_id' => 507,
            'first_name' => 'Morgan',
            'last_name' => 'Example',
            'email' => 'morgan@example.test',
            'phone' => '+14165550127',
        ]);

        Http::fake(function (ClientRequest $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'POST' && $path === '/contacts/upsert') {
                return Http::response([
                    'meta' => ['contactId' => 'ghl-contact-different-person'],
                ], 400);
            }

            if ($request->method() === 'GET' && $path === '/contacts/ghl-contact-different-person') {
                return Http::response([
                    'contact' => [
                        'id' => 'ghl-contact-different-person',
                        'firstName' => 'Morgan',
                        'lastName' => 'Example',
                        'email' => 'other@example.test',
                        'phone' => '+14165550127',
                    ],
                ]);
            }

            return Http::response([], 404);
        });

        $this->assertFalse(app(GhlSyncService::class)->syncPatientToGhl($patient));
        $this->assertNull($patient->fresh()->ghl_contact_id);
        Http::assertSentCount(2);
    }

    public function test_invalid_email_and_phone_are_not_sent_as_contact_identifiers(): void
    {
        $patient = CurvePatient::create([
            'curve_id' => 508,
            'first_name' => 'Casey',
            'last_name' => 'Example',
            'email' => 'not-an-email',
            'phone' => '123',
        ]);

        Http::fake();

        $this->assertFalse(app(GhlSyncService::class)->syncPatientToGhl($patient));
        Http::assertNothingSent();
    }

    public function test_curve_appointment_is_sent_to_ghl_in_its_clinic_timezone(): void
    {
        $patient = CurvePatient::create([
            'curve_id' => 505,
            'first_name' => 'Taylor',
            'last_name' => 'Example',
            'email' => 'taylor@example.test',
            'phone' => '+14165550126',
            'ghl_contact_id' => 'ghl-contact-5',
        ]);
        $appointment = CurveAppointment::create([
            'curve_id' => 'curve-appointment-4',
            'curve_patient_id' => $patient->curve_id,
            'curve_clinic_id' => 11,
            'curve_provider_id' => '22',
            'curve_operatory_id' => 33,
            'status' => 'Active',
            'start_time' => '2026-12-10 10:00:00',
            'timezone' => 'America/Toronto',
            'length_minutes' => 30,
        ]);

        Http::fake([
            'ghl.test/contacts/ghl-contact-5' => Http::response([
                'contact' => ['id' => 'ghl-contact-5'],
            ]),
            'ghl.test/calendars/events/appointments' => Http::response([
                'id' => 'ghl-appointment-4',
            ]),
        ]);

        $this->assertTrue(app(GhlSyncService::class)->syncAppointmentToGhl($appointment, 'calendar-1'));

        $expectedStart = Carbon::parse('2026-12-10 10:00:00', 'America/Toronto')->toIso8601String();
        Http::assertSent(function (ClientRequest $request) use ($expectedStart): bool {
            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/calendars/events/appointments')
                && $request->data()['startTime'] === $expectedStart;
        });
    }

    public function test_ghl_appointment_reschedule_updates_the_matching_curve_appointment(): void
    {
        $patient = CurvePatient::create([
            'curve_id' => 503,
            'first_name' => 'Alex',
            'last_name' => 'Example',
            'email' => 'alex@example.test',
            'phone' => '+14165550124',
            'ghl_contact_id' => 'ghl-contact-3',
        ]);
        $oldStart = Carbon::now('America/Toronto')->addDay()->setTime(10, 0);
        $newStart = $oldStart->copy()->addHour();
        $appointment = CurveAppointment::create([
            'curve_id' => 'curve-appointment-2',
            'curve_patient_id' => $patient->curve_id,
            'curve_clinic_id' => 11,
            'curve_provider_id' => '22',
            'curve_operatory_id' => 33,
            'status' => 'Active',
            'start_time' => $oldStart->format('Y-m-d H:i:s'),
            'timezone' => 'America/Toronto',
            'length_minutes' => 30,
            'ghl_appointment_id' => 'ghl-appointment-2',
        ]);

        Http::fake(function (ClientRequest $request) use ($newStart) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/calendars/events') {
                return Http::response([
                    'events' => [[
                        'id' => 'ghl-appointment-2',
                        'calendarId' => 'calendar-1',
                        'contactId' => 'ghl-contact-3',
                        'startTime' => $newStart->toIso8601String(),
                        'endTime' => $newStart->copy()->addMinutes(30)->toIso8601String(),
                        'appointmentStatus' => 'confirmed',
                    ]],
                ]);
            }

            if ($path === '/contacts/ghl-contact-3') {
                return Http::response([
                    'contact' => [
                        'id' => 'ghl-contact-3',
                        'firstName' => 'Alex',
                        'lastName' => 'Example',
                        'email' => 'alex@example.test',
                        'phone' => '+14165550124',
                    ],
                ]);
            }

            if ($path === '/oauth/token') {
                return Http::response(['access_token' => 'curve-access-token', 'expires_in' => 3600]);
            }

            if ($path === '/v1/office/appointment/curve-appointment-2' && $request->method() === 'PUT') {
                return Http::response([
                    'appointment' => [
                        'id' => 'curve-appointment-2',
                        'patientId' => 503,
                        'clinicId' => 11,
                        'providerId' => 22,
                        'operatoryId' => 33,
                        'startTime' => $newStart->format('Y-m-d H:i:s'),
                        'length' => 30,
                        'appointmentStatus' => 'Active',
                        'timezone' => 'America/Toronto',
                    ],
                ]);
            }

            return Http::response([], 404);
        });

        $result = app(GhlSyncService::class)->syncAppointmentsFromGhl();

        $this->assertSame(1, $result['updated']);
        $this->assertSame([], $result['errors']);
        $this->assertSame(
            $newStart->format('Y-m-d H:i:s'),
            CurveAppointment::query()->findOrFail($appointment->id)->start_time->format('Y-m-d H:i:s')
        );
        $this->assertSame('confirmed', $appointment->fresh()->ghl_appointment_status);
    }

    public function test_ghl_appointment_cancellation_cancels_the_matching_curve_appointment(): void
    {
        $patient = CurvePatient::create([
            'curve_id' => 504,
            'first_name' => 'Jamie',
            'last_name' => 'Example',
            'email' => 'jamie@example.test',
            'phone' => '+14165550125',
            'ghl_contact_id' => 'ghl-contact-4',
        ]);
        $startTime = Carbon::now('America/Toronto')->addDay()->setTime(11, 0);
        $appointment = CurveAppointment::create([
            'curve_id' => 'curve-appointment-3',
            'curve_patient_id' => $patient->curve_id,
            'curve_clinic_id' => 11,
            'curve_provider_id' => '22',
            'curve_operatory_id' => 33,
            'status' => 'Active',
            'start_time' => $startTime->format('Y-m-d H:i:s'),
            'timezone' => 'America/Toronto',
            'length_minutes' => 30,
            'ghl_appointment_id' => 'ghl-appointment-3',
        ]);

        Http::fake(function (ClientRequest $request) use ($appointment, $patient, $startTime) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/oauth/token') {
                return Http::response(['access_token' => 'curve-access-token', 'expires_in' => 3600]);
            }

            if ($path === '/v1/office/appointment/curve-appointment-3/cancel') {
                return Http::response([
                    'appointment' => [
                        'id' => $appointment->curve_id,
                        'patientId' => $patient->curve_id,
                        'clinicId' => 11,
                        'providerId' => 22,
                        'operatoryId' => 33,
                        'startTime' => $startTime->format('Y-m-d H:i:s'),
                        'length' => 30,
                        'appointmentStatus' => 'Cancel',
                        'timezone' => 'America/Toronto',
                    ],
                ]);
            }

            return Http::response([], 404);
        });

        $result = app(GhlSyncService::class)->handleWebhookPayload([
            'type' => 'AppointmentDelete',
            'appointment' => [
                'id' => 'ghl-appointment-3',
                'calendarId' => 'calendar-1',
            ],
        ]);

        $this->assertSame('updated', $result['status']);
        $this->assertSame('Cancel', $appointment->fresh()->status);
    }

    public function test_ghl_webhook_requires_configured_secret(): void
    {
        config(['services.ghl.webhook_secret' => 'webhook-secret']);

        $this->mock(GhlSyncService::class, function ($mock): void {
            $mock->shouldReceive('handleWebhookPayload')
                ->once()
                ->andReturn(['status' => 'synced']);
        });

        $this->postJson('/api/webhooks/ghl', ['type' => 'AppointmentCreate'])
            ->assertForbidden();

        $this->postJson('/api/webhooks/ghl', ['type' => 'AppointmentCreate'], [
            'X-GHL-Webhook-Secret' => 'webhook-secret',
        ])->assertOk()->assertJsonPath('result.status', 'synced');
    }
}
