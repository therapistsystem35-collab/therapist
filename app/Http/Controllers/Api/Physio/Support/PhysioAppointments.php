<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\AppointmentBookingComposer;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Therapists\Services\TherapistLocationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Resolves the `{appointment}` route id of the physio API within the acting therapist's own
 * appointments (404 otherwise), then runs the policy for `$ability`. Also the booking-modal facts
 * the calendar and the patient chain share: the therapist's clinic locations and whether a clinic
 * booking must name one.
 */
final class PhysioAppointments
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly TherapistLocationService $locations,
        private readonly AppointmentReminderEligibility $reminders,
    ) {}

    public function appointment(string $appointment, string $ability): AppointmentSchedule
    {
        $row = $this->appointments->findForTherapist(EncryptedId::decode($appointment), (int) auth()->id());
        abort_if($row === null, 404);
        Gate::authorize($ability, $row);

        return $row;
    }

    /**
     * Default location first.
     *
     * @return Collection<int, mixed>
     */
    public function clinicLocations(): Collection
    {
        $user = auth()->user();
        abort_if($user === null, 403);

        return $this->locations->locationsForTherapistUser($user)->sortByDesc('is_default')->values();
    }

    public function requiresClinicLocation(): bool
    {
        $therapistId = (int) auth()->id();

        return AppointmentBookingComposer::clinicLocationSelectionRequired($therapistId, $this->reminders->sendsReminders($therapistId));
    }

    /**
     * One of the therapist's clinic locations, or empty; 422 on `$field` for anyone else's.
     *
     * @param  Collection<int, mixed>  $locations
     */
    public function assertOwnLocation(Collection $locations, mixed $locationId, string $field): void
    {
        if (! filled($locationId)) {
            return;
        }

        if (! $locations->contains(fn (mixed $location): bool => (int) $location->id === (int) $locationId)) {
            throw ValidationException::withMessages([$field => 'Choose one of your clinic locations.']);
        }
    }
}
