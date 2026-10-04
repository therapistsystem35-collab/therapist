<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Patients\Models\GuardianPatient;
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
        private readonly BookingOpenGate $gate,
        private readonly BookingPublicPageService $pages,
        private readonly BookingPhoneService $phones,
        private readonly BookingManageLinkService $links,
    ) {}

    /**
     * @return list<array{therapist: User, patients: list<array{id: int, name: string}>, locations: list<TherapistLocation>}>
     */
    public function bookableTherapists(User $viewer): array
    {
        $guardianPatientIds = GuardianPatient::query()->active()->where('guardian_user_id', $viewer->id)->pluck('patient_id');

        $patients = Patient::query()
            ->with(['user', 'therapist'])
            ->where(fn ($q) => $q->where('user_id', $viewer->id)->orWhereIn('id', $guardianPatientIds))
            ->get()
            ->groupBy('therapist_id');

        $options = [];

        foreach ($patients as $therapistId => $files) {
            $therapistId = (int) $therapistId;

            if ($this->gate->openSettingsFor($therapistId) === null) {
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
                'patients' => $files->map(fn (Patient $p): array => ['id' => (int) $p->id, 'name' => trim((string) $p->user?->fullName()), 'fileNo' => (string) $p->file_no])->values()->all(),
                'locations' => $locations,
            ];
        }

        usort($options, fn (array $a, array $b): int => strcmp($a['therapist']->fullName(), $b['therapist']->fullName()));

        return $options;
    }

    /**
     * The viewer's booking requests and appointments, newest first (spec 8.6): pending, accepted,
     * rejected, expired and cancelled, with what can still be cancelled.
     *
     * @return list<array{request: BookingRequest, view: ManageLinkView}>
     */
    public function requestsFor(User $viewer, int $limit = 30): array
    {
        try {
            $hash = $this->phones->parse((string) $viewer->phone)->hash;
        } catch (InvalidBookingPhoneException) {
            return [];
        }

        $rows = [];

        foreach (BookingRequest::query()->where('phone_hash', $hash)->orderByDesc('date')->orderByDesc('id')->limit($limit)->get() as $request) {
            $view = $this->links->viewForRequest($request);

            // A request past the 7 day window of the manage link is history the page no longer shows.
            if ($view->state !== ManageLinkView::GONE) {
                $rows[] = ['request' => $request, 'view' => $view];
            }
        }

        return $rows;
    }

    public function hasBookableTherapist(User $viewer): bool
    {
        return (bool) config('booking.enabled') && $this->bookableTherapists($viewer) !== [];
    }
}
