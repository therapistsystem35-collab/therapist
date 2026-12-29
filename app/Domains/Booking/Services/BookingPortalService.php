<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Repositories\BookingPortalRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

/**
 * What the patient portal "Book appointment" page shows (spec 8). Read only.
 *
 * Bookable patients are the viewer's own files plus the files of dependents they are an active guardian
 * of (the same reachability the public flow uses, spec 2 rule 10), not soft deleted, and only with
 * therapists who are taking online bookings right now (edge 34: a therapist who disabled booking is not
 * listed). Booking itself goes through CreateBookingRequestAction::executeForPortal(), so no rule is
 * written twice.
 */
final class BookingPortalService
{
    public function __construct(
        private readonly BookingOpenState $openState,
        private readonly BookingPublicPageService $pages,
        private readonly BookingPhoneService $phones,
        private readonly BookingManageLinkService $links,
        private readonly BookingPortalRepository $portal,
    ) {}

    /**
     * @return list<array{therapist: User, cutoffHours: int, patients: list<array{id: int, userId: int, name: string, fileNo: string}>, locations: list<TherapistLocation>}>
     */
    public function bookableTherapists(User $viewer): array
    {
        $patients = $this->portal->visiblePatients((int) $viewer->id)->groupBy('therapist_id');

        $options = [];

        foreach ($patients as $therapistId => $files) {
            $therapistId = (int) $therapistId;

            $settings = $this->openState->openSettings($therapistId);
            if ($settings === null) {
                continue;
            }

            $locations = array_map(
                fn (array $row): TherapistLocation => $row['location'],
                $this->pages->offeredLocations($therapistId, BookingPatientType::Returning),
            );

            if ($locations === [] || $files->first()?->therapist === null) {
                continue;
            }

            $options[] = [
                'therapist' => $files->first()->therapist,
                'cutoffHours' => (int) $settings->cancel_cutoff_hours,
                'patients' => $files->map(fn (Patient $p): array => ['id' => (int) $p->id, 'userId' => (int) $p->user_id, 'name' => trim((string) $p->user?->fullName()), 'fileNo' => (string) $p->file_no])->values()->all(),
                'locations' => $locations,
            ];
        }

        usort($options, fn (array $a, array $b): int => strcmp($a['therapist']->fullName(), $b['therapist']->fullName()));

        return $options;
    }

    /** Whether `$locationId` is an offered location of `$therapistId`, one of the viewer's bookable therapists. */
    public function offers(User $viewer, int $therapistId, int $locationId): bool
    {
        foreach ($this->bookableTherapists($viewer) as $option) {
            if ((int) $option['therapist']->id !== $therapistId) {
                continue;
            }

            foreach ($option['locations'] as $location) {
                if ((int) $location->id === $locationId) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * "Your bookings" (spec 8.6), newest first: the online bookings whose appointment belongs to a patient the
     * viewer can see (their own file and their active dependents), and the requests sent from the viewer's
     * phone that have no appointment yet (BookingPortalRepository::bookingsForViewer()). Who asked does not
     * decide an appointment: one the clinic moved to another patient leaves the requester's list and shows on
     * that patient's, with its date, time and place. `patientName` is the patient the appointment is for, so
     * a guardian can tell a dependent's booking from their own; null for a request without an appointment.
     *
     * @return list<array{request: BookingRequest, view: ManageLinkView, userId: ?int, patientName: ?string, readOnly: bool}>
     */
    public function requestsFor(User $viewer, int $limit = 30): array
    {
        $patients = $this->portal->visiblePatients((int) $viewer->id)->keyBy('id');

        try {
            $hash = $this->phones->parse((string) $viewer->phone)->hash;
        } catch (InvalidBookingPhoneException) {
            $hash = null;
        }

        $rows = [];

        foreach ($this->portal->bookingsForViewer($hash, array_map('intval', $patients->keys()->all()), $limit) as $request) {
            $holds = $request->appointment_schedule_id !== null;
            $view = $this->links->viewForRequest($request, viewerHoldsAppointment: $holds);

            // A request past the manage link's days (booking.manage_link_days) is history the page no longer
            // shows. The view carries the appointment's date, time and place once there is one.
            if ($view->state === ManageLinkView::GONE) {
                continue;
            }

            $patient = $holds && $view->appointment?->patient_id !== null ? $patients->get((int) $view->appointment->patient_id) : null;

            $rows[] = [
                'request' => $request,
                'view' => $view,
                'userId' => $patient?->user_id,
                'patientName' => $patient !== null ? trim((string) $patient->user?->fullName()) : null,
                'readOnly' => $this->openState->readOnly((int) $request->therapist_id),
            ];
        }

        return $rows;
    }

    /**
     * Whether the appointment belongs to a patient the viewer can see (own file or active dependent). The
     * portal's "Cancel appointment" asks this, under the lock, on the locked appointment row.
     */
    public function holdsAppointment(User $viewer, AppointmentSchedule $appointment): bool
    {
        if ($appointment->patient_id === null) {
            return false;
        }

        return $this->portal->visiblePatients((int) $viewer->id)->contains('id', (int) $appointment->patient_id);
    }

    public function hasBookableTherapist(User $viewer): bool
    {
        return (bool) config('booking.enabled') && $this->bookableTherapists($viewer) !== [];
    }
}
