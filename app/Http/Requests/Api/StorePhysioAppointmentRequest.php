<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePhysioAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPhysioTherapist() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $clinicRequired = $this->clinicLocationRequired();

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration' => [
                'required',
                'integer',
                'min:'.AppointmentFieldGuard::DURATION_MIN,
                'max:'.AppointmentFieldGuard::DURATION_MAX,
            ],
            'type' => ['required', 'string', Rule::in(AppointmentType::values())],
            'location_type' => ['required', 'string', Rule::in(AppointmentLocationType::values())],
            'therapist_location_id' => array_values(array_filter([
                $clinicRequired ? 'required_if:location_type,clinic' : null,
                'nullable',
                'string',
            ])),
            'notes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
            'patient_id' => ['nullable', 'string'],
            'guest_patient_name' => ['nullable', 'string', 'min:2', 'max:'.AppointmentFieldGuard::GUEST_NAME_MAX],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $patientId = trim((string) $this->input('patient_id', ''));
            $guest = trim((string) $this->input('guest_patient_name', ''));

            if ($patientId === '' && $guest === '') {
                $validator->errors()->add('guest_patient_name', 'Select a patient or enter a walk-in name.');
            }
        });
    }

    public function selectedPatientId(): int
    {
        $raw = trim((string) $this->input('patient_id', ''));

        return $raw === '' ? 0 : EncryptedId::decode($raw);
    }

    public function therapistLocationId(): ?int
    {
        if ((string) $this->input('location_type') === AppointmentLocationType::Private->value) {
            return null;
        }

        $raw = trim((string) $this->input('therapist_location_id', ''));

        return $raw === '' ? null : EncryptedId::decode($raw);
    }

    private function clinicLocationRequired(): bool
    {
        $userId = (int) ($this->user()?->id ?? 0);

        return AppointmentBookingComposer::clinicLocationSelectionRequired(
            $userId > 0 ? $userId : null,
            $userId > 0
                ? app(AppointmentReminderEligibility::class)->sendsReminders($userId)
                : false,
        );
    }
}
