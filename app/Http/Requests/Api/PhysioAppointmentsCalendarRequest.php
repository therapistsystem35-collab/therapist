<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PhysioAppointmentsCalendarRequest extends FormRequest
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
        return [
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
            'status' => ['sometimes', 'string', Rule::in(array_merge(['all'], array_column(AppointmentStatus::cases(), 'value')))],
            'location' => ['sometimes', 'string', Rule::in(array_merge(['all'], array_column(AppointmentLocationType::cases(), 'value')))],
            'patient_id' => ['nullable', 'string'],
            'guest_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function rangeStartDate(): string
    {
        return $this->date('start')->format('Y-m-d');
    }

    /**
     * Inclusive end date. FullCalendar exclusive `end` should be sent as-is;
     * callers that pass exclusive end should subtract before calling, or use endInclusive().
     */
    public function rangeEndDateInclusive(): string
    {
        return $this->date('end')->format('Y-m-d');
    }

    public function statusFilter(): ?string
    {
        $status = (string) $this->input('status', 'all');

        return $status !== '' && $status !== 'all' ? $status : null;
    }

    public function locationFilter(): ?string
    {
        $location = (string) $this->input('location', 'all');

        return $location !== '' && $location !== 'all' ? $location : null;
    }

    public function patientIdFilter(): ?int
    {
        $raw = trim((string) $this->input('patient_id', ''));

        if ($raw === '') {
            return null;
        }

        return EncryptedId::decode($raw);
    }

    public function guestNameFilter(): ?string
    {
        $name = trim((string) $this->input('guest_name', ''));

        return $name !== '' ? $name : null;
    }
}
