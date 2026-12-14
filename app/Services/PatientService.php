<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\Carbon;
use RuntimeException;
use Illuminate\Support\Arr;
use App\Models\CurvePatient;
use Illuminate\Support\Facades\Log;

class PatientService
{
    /**
     * Create a new patient in Curve Dental and persist to local database.
     *
     * @param  array<string, mixed>  $data  Patient payload fields
     * @param  string|null  $ghlContactId  Optional GHL Contact ID to link
     */
    public function createPatient(array $data, ?string $ghlContactId = null): CurvePatient
    {
        $payload = $this->formatCreatePayload($data);

        $response = CurveAuth::post('/patient', $payload);

        if ($response->failed()) {
            $status = $response->status();
            $errorMessage = $this->extractErrorMessage($response->json(), $response->reason());

            throw new RuntimeException("Curve API patient creation failed with HTTP {$status}: {$errorMessage}");
        }

        $responseData = $response->json();
        $patientData = $responseData['patient'] ?? $responseData;

        if (!isset($patientData['id'])) {
            throw new RuntimeException('Curve API patient creation succeeded but no patient ID was returned.');
        }

        $patientData = array_merge($payload, $patientData);

        return $this->savePatientToDatabase($patientData, $ghlContactId);
    }

    /**
     * Retrieve a patient by Curve ID (local DB first, or fetched from API if needed).
     */
    public function getPatient(int|string $curveId, bool $forceFresh = false): ?CurvePatient
    {
        if (!$forceFresh) {
            $existing = CurvePatient::where('curve_id', $curveId)->first();
            if ($existing) {
                return $existing;
            }
        }

        $response = CurveAuth::get("/patient/{$curveId}");

        if ($response->failed()) {
            return null;
        }

        $responseData = $response->json();
        $patientData = $responseData['patient'] ?? $responseData;

        if (!isset($patientData['id'])) {
            return null;
        }

        return $this->savePatientToDatabase($patientData);
    }

    /**
     * Find existing patient by GHL contact ID or email/phone, or create a new one.
     *
     * @param  array<string, mixed>  $ghlContactData
     */
    public function findOrCreateFromGhl(array $ghlContactData, int $preferredClinicId, int $defaultDentistId): CurvePatient
    {
        $ghlContactId = $ghlContactData['id'] ?? null;
        $email = $ghlContactData['email'] ?? null;
        $phone = $ghlContactData['phone'] ?? null;

        if ($ghlContactId) {
            $patient = CurvePatient::where('ghl_contact_id', $ghlContactId)->first();
            if ($patient) {
                return $this->updatePatientFromGhl($patient, $ghlContactData, (string) $ghlContactId);
            }
        }

        if ($email) {
            $patient = CurvePatient::where('email', $email)->first();
            if ($patient) {
                return $this->updatePatientFromGhl($patient, $ghlContactData, $ghlContactId ? (string) $ghlContactId : null);
            }
        }

        if ($phone) {
            $normPhone = $this->normalizePhoneDigits($phone);
            $patient = CurvePatient::where('phone', $phone)
                ->when($normPhone, fn($q) => $q->orWhere('phone', $normPhone))
                ->first();

            if ($patient) {
                return $this->updatePatientFromGhl($patient, $ghlContactData, $ghlContactId ? (string) $ghlContactId : null);
            }
        }

        if ($preferredClinicId <= 0 || $defaultDentistId <= 0) {
            throw new RuntimeException('Curve clinic and dentist IDs are required to create a patient from GHL.');
        }

        // Format and create in Curve
        $payload = [
            'firstName' => $ghlContactData['firstName'] ?? $ghlContactData['first_name'] ?? 'Guest',
            'lastName' => $ghlContactData['lastName'] ?? $ghlContactData['last_name'] ?? 'Patient',
            'email' => $email,
            'cellPhone' => $this->formatPhone($phone),
            'preferredClinicId' => $preferredClinicId,
            'defaultDentistId' => $defaultDentistId,
            'preferredContactMethod' => 'Cell phone',
        ];

        return $this->createPatient($payload, $ghlContactId);
    }

    /**
     * Update a matching Curve patient from a GHL contact.
     *
     * @param  array<string, mixed>  $ghlContactData
     */
    protected function updatePatientFromGhl(
        CurvePatient $patient,
        array $ghlContactData,
        ?string $ghlContactId
    ): CurvePatient {
        $payload = [];
        $attributes = [];

        $firstName = $ghlContactData['firstName'] ?? $ghlContactData['first_name'] ?? null;
        if ($firstName !== null && (string) $firstName !== (string) $patient->first_name) {
            $payload['firstName'] = (string) $firstName;
            $attributes['first_name'] = (string) $firstName;
        }

        $lastName = $ghlContactData['lastName'] ?? $ghlContactData['last_name'] ?? null;
        if ($lastName !== null && (string) $lastName !== (string) $patient->last_name) {
            $payload['lastName'] = (string) $lastName;
            $attributes['last_name'] = (string) $lastName;
        }

        if (array_key_exists('email', $ghlContactData) && $ghlContactData['email'] !== $patient->email) {
            $payload['email'] = $ghlContactData['email'];
            $attributes['email'] = $ghlContactData['email'];
        }

        if (array_key_exists('phone', $ghlContactData)) {
            $incomingPhone = $ghlContactData['phone'];
            if (!$this->phonesMatch($incomingPhone, $patient->phone)) {
                if ($incomingPhone !== null && $incomingPhone !== '') {
                    $formattedPhone = $this->formatPhone($incomingPhone);
                    if ($formattedPhone !== null) {
                        $payload['cellPhone'] = $formattedPhone;
                    }
                }
                $attributes['phone'] = $incomingPhone;
            }
        }

        if ($ghlContactId && $ghlContactId !== $patient->ghl_contact_id) {
            $attributes['ghl_contact_id'] = $ghlContactId;
        }

        if ($payload !== []) {
            $response = CurveAuth::put("/patient/{$patient->curve_id}", $payload);

            if ($response->failed()) {
                $status = $response->status();
                $errorMessage = $this->extractErrorMessage($response->json(), $response->reason());

                if ($status !== 405) {
                    throw new RuntimeException("Curve API patient update failed with HTTP {$status}: {$errorMessage}");
                }
                // Curve does not allow this PUT; keep the local fallback without logging per record.
            } else {
                $responseData = $response->json();
                $updatedPatient = $responseData['patient'] ?? $responseData;
                if (is_array($updatedPatient) && isset($updatedPatient['id'])) {
                    $currentData = is_array($patient->raw) ? $patient->raw : [];
                    $currentData['id'] = $patient->curve_id;
                    $currentData['firstName'] = $patient->first_name;
                    $currentData['lastName'] = $patient->last_name;
                    $currentData['email'] = $patient->email;
                    $currentData['cellPhone'] = ['number' => $patient->phone];

                    return $this->savePatientToDatabase(
                        array_merge($currentData, $payload, $updatedPatient),
                        $ghlContactId
                    );
                }
            }
        }

        if ($attributes !== []) {
            $patient->forceFill($attributes)->save();
        }

        return $patient->fresh() ?? $patient;
    }

    /**
     * Compare two phone values after stripping non-digit characters (and optional US +1 prefix).
     */
    protected function phonesMatch(mixed $first, mixed $second): bool
    {
        $normFirst = $this->normalizePhoneDigits($first);
        $normSecond = $this->normalizePhoneDigits($second);

        if ($normFirst === null && $normSecond === null) {
            return true;
        }

        if ($normFirst === null || $normSecond === null) {
            return false;
        }

        return $normFirst === $normSecond;
    }

    protected function normalizePhoneDigits(mixed $phone): ?string
    {
        if (is_array($phone)) {
            $phone = $phone['number'] ?? null;
        }

        if (!is_string($phone) && !is_numeric($phone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (!is_string($digits) || $digits === '') {
            return null;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Save/upsert API patient record to local database table.
     *
     * @param  array<string, mixed>  $patientData
     */
    public function savePatientToDatabase(array $patientData, ?string $ghlContactId = null): CurvePatient
    {
        $curveId = (int) $patientData['id'];

        $phone = data_get($patientData, 'cellPhone.number')
            ?: data_get($patientData, 'homePhone.number')
            ?: data_get($patientData, 'workPhone.number');

        $rawFiltered = Arr::except($patientData, CurvePatient::RAW_EXCLUDE);

        $attributes = [
            'first_name' => $patientData['firstName'] ?? null,
            'last_name' => $patientData['lastName'] ?? null,
            'email' => $patientData['email'] ?? null,
            'phone' => $phone,
            'status' => $patientData['status'] ?? 'New Patient',
            'preferred_clinic_curve_id' => isset($patientData['preferredClinicId']) ? (int) $patientData['preferredClinicId'] : null,
            'curve_created_at' => $this->parseDate($patientData['createdAt'] ?? null),
            'raw' => $rawFiltered,
        ];

        if ($ghlContactId) {
            $attributes['ghl_contact_id'] = $ghlContactId;
        }

        return CurvePatient::updateOrCreate(
            ['curve_id' => $curveId],
            $attributes
        );
    }

    /**
     * Format payload for Curve Dental patient creation API.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function formatCreatePayload(array $data): array
    {
        $payload = [
            'firstName' => (string) ($data['firstName'] ?? $data['first_name'] ?? ''),
            'lastName' => (string) ($data['lastName'] ?? $data['last_name'] ?? ''),
            'middleName' => $data['middleName'] ?? $data['middle_name'] ?? null,
            'preferredName' => $data['preferredName'] ?? $data['preferred_name'] ?? null,
            'preferredLanguage' => $data['preferredLanguage'] ?? $data['preferred_language'] ?? 'English',
            'dob' => $data['dob'] ?? $data['dateOfBirth'] ?? null,
            'email' => $data['email'] ?? null,
            'gender' => $data['gender'] ?? null,
            'homePhone' => $this->formatPhone($data['homePhone'] ?? $data['home_phone'] ?? null),
            'cellPhone' => $this->formatPhone($data['cellPhone'] ?? $data['cell_phone'] ?? null),
            'workPhone' => $this->formatPhone($data['workPhone'] ?? $data['work_phone'] ?? null),
            'preferredClinicId' => (int) ($data['preferredClinicId'] ?? $data['clinic_id'] ?? 0),
            'defaultDentistId' => (int) ($data['defaultDentistId'] ?? $data['dentist_id'] ?? 0),
            'householdHeadId' => isset($data['householdHeadId']) ? (int) $data['householdHeadId'] : null,
            'responsiblePartyId' => isset($data['responsiblePartyId']) ? (int) $data['responsiblePartyId'] : null,
            'preferredContactMethod' => $data['preferredContactMethod'] ?? $data['preferred_contact_method'] ?? 'Cell phone',
        ];

        if (!empty($data['address']) && is_array($data['address'])) {
            $country = (string) ($data['address']['country'] ?? 'US');
            $address = [
                'line1' => (string) ($data['address']['line1'] ?? ''),
                'line2' => (string) ($data['address']['line2'] ?? ''),
                'city' => (string) ($data['address']['city'] ?? ''),
                'country' => $country,
                'postal' => (string) ($data['address']['postal'] ?? $data['address']['zip'] ?? ''),
            ];

            $subdiv = $data['address']['countrySubdivision'] ?? $data['address']['state'] ?? $data['address']['province'] ?? null;
            if ($subdiv) {
                if (strtoupper($country) === 'US') {
                    $address['countrySubdivision'] = str_starts_with((string) $subdiv, 'US-') ? (string) $subdiv : 'US-' . ltrim((string) $subdiv, '-');
                } else {
                    $address['province'] = (string) $subdiv;
                }
            }

            $payload['address'] = $address;
        }

        return array_filter($payload, fn($val) => $val !== null);
    }

    /**
     * Format phone object { number, extension } with 7, 10, or 11 valid digits.
     */
    protected function formatPhone(mixed $phone): ?array
    {
        if (empty($phone)) {
            return null;
        }

        $extension = null;

        if (is_array($phone)) {
            $extension = isset($phone['extension']) && $phone['extension'] !== ''
                ? preg_replace('/\D+/', '', (string) $phone['extension'])
                : null;
            $phone = $phone['number'] ?? null;
        }

        if (!is_string($phone) && !is_numeric($phone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (!is_string($digits) || $digits === '') {
            return null;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        if (!in_array(strlen($digits), [7, 10, 11], true)) {
            Log::warning('Skipping invalid phone number for Curve payload.', [
                'raw_phone' => $phone,
                'digits' => $digits,
            ]);

            return null;
        }

        return [
            'number' => $digits,
            'extension' => $extension ?: null,
        ];
    }

    /**
     * Safely parse a date string.
     */
    protected function parseDate(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Extract error message safely from response.
     */
    protected function extractErrorMessage(mixed $data, string $defaultMessage): string
    {
        if (is_string($data)) {
            return $data;
        }

        if (!is_array($data)) {
            return $defaultMessage ?: 'Unknown API error';
        }

        if (isset($data['error'])) {
            if (is_string($data['error'])) {
                return $data['error'];
            }
            if (is_array($data['error'])) {
                $msg = $data['error']['message'] ?? $data['error']['error'] ?? null;
                if (is_string($msg)) {
                    return $msg;
                }

                return json_encode($data['error']) ?: $defaultMessage;
            }
        }

        if (!empty($data['errors'])) {
            if (is_string($data['errors'])) {
                return $data['errors'];
            }
            if (is_array($data['errors'])) {
                $messages = [];
                foreach ($data['errors'] as $key => $err) {
                    $prefix = is_string($key) ? "{$key}: " : '';
                    if (is_string($err)) {
                        $messages[] = $prefix . $err;
                    } elseif (is_array($err)) {
                        $inner = $err['error'] ?? $err;
                        if (is_array($inner)) {
                            $msg = $inner['message'] ?? $inner['error'] ?? null;
                            if (is_string($msg)) {
                                $messages[] = $prefix . $msg;
                            } else {
                                $messages[] = $prefix . json_encode($inner);
                            }
                        } elseif (is_string($inner)) {
                            $messages[] = $prefix . $inner;
                        } else {
                            $messages[] = $prefix . json_encode($err);
                        }
                    } else {
                        $messages[] = $prefix . json_encode($err);
                    }
                }
                if (!empty($messages)) {
                    return implode('; ', $messages);
                }
            }
        }

        if (isset($data['message']) && is_string($data['message'])) {
            return $data['message'];
        }

        return json_encode($data) ?: ($defaultMessage ?: 'Unknown API error');
    }
}