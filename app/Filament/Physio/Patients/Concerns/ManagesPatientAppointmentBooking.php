<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Appointments\Actions\CreateAppointmentAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use Exception;
use Illuminate\Validation\ValidationException;

/**
 * Inline appointment booking modal (Pattern A) for patient profile-style pages.
 *
 * Host page must expose `patientId` and use NotifiesWithFilament.
 *
 * @property int $patientId
 */
trait ManagesPatientAppointmentBooking
{
    public string $bookingDate = '';

    public string $bookingTime = '09:00';

    public string $bookingTimeHour = '9';

    public string $bookingTimeMinute = '00';

    public string $bookingTimePeriod = 'AM';

    public string $bookingDuration = '45';

    public string $bookingType = 'followup';

    public string $bookingLocationType = 'clinic';

    public string $bookingNotes = '';

    public bool $bookingConflictWarn = false;

    public function openBookingPanel(): void
    {
        $this->bookingConflictWarn = false;
        $this->resetValidation();
        $this->resetErrorBag();
        $this->bookingDate = now()->format('Y-m-d');
        $this->populateBookingTimeFields('09:00');
        $this->bookingDuration = '45';
        $this->bookingType = AppointmentType::FollowUp->value;
        $this->bookingLocationType = AppointmentLocationType::Clinic->value;
        $this->bookingNotes = '';
    }

    public function resetBookingForm(): void
    {
        $this->bookingConflictWarn = false;
        $this->resetValidation();
        $this->resetErrorBag();
        $this->reset(
            'bookingDate',
            'bookingTime',
            'bookingTimeHour',
            'bookingTimeMinute',
            'bookingTimePeriod',
            'bookingDuration',
            'bookingType',
            'bookingLocationType',
            'bookingNotes',
        );
        $this->populateBookingTimeFields('09:00');
        $this->bookingDuration = '45';
        $this->bookingType = AppointmentType::FollowUp->value;
        $this->bookingLocationType = AppointmentLocationType::Clinic->value;
    }

    public function setBookingTimePeriod(string $period): void
    {
        $this->bookingTimePeriod = strtoupper($period) === 'PM' ? 'PM' : 'AM';
        $this->syncBookingTimeFromFields();
    }

    public function updatedBookingTimeHour(): void
    {
        $this->syncBookingTimeFromFields();
    }

    public function updatedBookingTimeMinute(): void
    {
        $this->syncBookingTimeFromFields();
    }

    public function updatedBookingTimePeriod(): void
    {
        $this->syncBookingTimeFromFields();
    }

    public function updatedBookingTime(): void
    {
        $this->populateBookingTimeFields($this->bookingTime);
    }

    private function normalizeBookingTimeFields(): void
    {
        $hourRaw = preg_replace('/\D/', '', $this->bookingTimeHour) ?? '';
        $minuteRaw = preg_replace('/\D/', '', $this->bookingTimeMinute) ?? '';

        $hour = $hourRaw === '' ? 9 : (int) $hourRaw;
        $minute = $minuteRaw === '' ? 0 : (int) $minuteRaw;

        $this->bookingTimeHour = (string) max(1, min(12, $hour));
        $this->bookingTimeMinute = str_pad((string) max(0, min(59, $minute)), 2, '0', STR_PAD_LEFT);
    }

    private function syncBookingTimeFromFields(): void
    {
        $this->normalizeBookingTimeFields();
        $this->bookingTime = $this->composeBookingTime24();
    }

    private function populateBookingTimeFields(string $time24): void
    {
        $parts = explode(':', substr($time24, 0, 5));
        $hour = isset($parts[0]) ? (int) $parts[0] : 9;
        $minute = isset($parts[1]) ? (int) $parts[1] : 0;

        $period = $hour >= 12 ? 'PM' : 'AM';
        $hour12 = $hour % 12;

        if ($hour12 === 0) {
            $hour12 = 12;
        }

        $this->bookingTimeHour = (string) $hour12;
        $this->bookingTimeMinute = str_pad((string) $minute, 2, '0', STR_PAD_LEFT);
        $this->bookingTimePeriod = $period;
        $this->bookingTime = $this->composeBookingTime24();
    }

    private function composeBookingTime24(): string
    {
        $hour = max(1, min(12, (int) $this->bookingTimeHour));
        $minute = max(0, min(59, (int) $this->bookingTimeMinute));
        $period = strtoupper(trim($this->bookingTimePeriod));

        if ($period !== 'AM' && $period !== 'PM') {
            $period = 'AM';
        }

        $hour24 = $hour % 12;

        if ($period === 'PM') {
            $hour24 += 12;
        }

        return sprintf('%02d:%02d', $hour24, $minute);
    }

    public function saveBooking(): void
    {
        $this->syncBookingTimeFromFields();

        try {
            $this->validate([
                'bookingDate' => ['required', 'date', 'date_format:Y-m-d'],
                'bookingTimeHour' => ['required', 'numeric', 'min:1', 'max:12'],
                'bookingTimeMinute' => ['required', 'numeric', 'min:0', 'max:59'],
                'bookingTimePeriod' => ['required', 'in:AM,PM'],
                'bookingTime' => ['required', 'date_format:H:i'],
                'bookingDuration' => [
                    'required',
                    'integer',
                    'min:'.AppointmentFieldGuard::DURATION_MIN,
                    'max:'.AppointmentFieldGuard::DURATION_MAX,
                ],
                'bookingType' => ['required', 'in:'.implode(',', AppointmentType::values())],
                'bookingLocationType' => ['required', 'in:'.implode(',', AppointmentLocationType::values())],
                'bookingNotes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
            ]);
        } catch (ValidationException $e) {
            $this->notifyError($e->validator->errors()->first() ?? 'Please check the form and try again.');
            throw $e;
        }

        try {
            $data = new CreateAppointmentData(
                therapistId: (int) auth()->id(),
                patientId: $this->patientId,
                guestPatientName: null,
                date: $this->bookingDate,
                time: $this->bookingTime.':00',
                duration: (int) $this->bookingDuration,
                type: AppointmentType::from($this->bookingType),
                injuryId: null,
                notes: blank($this->bookingNotes) ? null : trim($this->bookingNotes),
                locationType: AppointmentLocationType::from($this->bookingLocationType),
            );

            app(CreateAppointmentAction::class)->execute($data);

            $this->resetBookingForm();
            $this->dispatch('close-booking-modal');
            $this->notifySuccess('Appointment booked successfully.');
        } catch (Exception $e) {
            $this->notifyError('Could not book appointment: '.$e->getMessage());
        }
    }

    /**
     * @return array<string, string>
     */
    public function getBookingDurations(): array
    {
        return ['30' => '30 min', '45' => '45 min', '60' => '60 min', '90' => '90 min'];
    }
}
