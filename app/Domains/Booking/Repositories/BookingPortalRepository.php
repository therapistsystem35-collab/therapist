<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The reads of the patient portal "Book appointment" page (spec 8). Read only. Concrete: there is one
 * store and no second driver.
 */
final class BookingPortalRepository
{
    /**
     * The files a portal viewer can see: their own and those of dependents they are an active guardian of,
     * not soft deleted. The same reach as PatientPortalRepository::listVisiblePatientsForViewer(), which
     * Booking may not import (cross-domain guard).
     *
     * @return Collection<int, Patient>
     */
    public function visiblePatients(int $viewerUserId): Collection
    {
        $guardianPatientIds = GuardianPatient::query()->active()->where('guardian_user_id', $viewerUserId)->pluck('patient_id');

        return Patient::query()
            ->with(['user', 'therapist'])
            ->where(fn (Builder $q) => $q->where('user_id', $viewerUserId)->orWhereIn('id', $guardianPatientIds))
            ->get();
    }

    /**
     * "Your bookings", newest first, in one query of two parts:
     *
     *   1. every online booking whose appointment belongs to one of $patientIds, whoever asked for it, so a
     *      patient the clinic moved an appointment to sees it, and the requester no longer does;
     *   2. every request sent from $phoneHash that has no appointment (pending, rejected, expired, cancelled,
     *      voided, or one whose appointment was deleted), since such a request names no patient yet.
     *
     * A request in both parts is listed once.
     *
     * @param  list<int>  $patientIds
     * @return Collection<int, BookingRequest>
     */
    public function bookingsForViewer(?string $phoneHash, array $patientIds, int $limit): Collection
    {
        if ($patientIds === [] && $phoneHash === null) {
            return new Collection;
        }

        $recent = BookingRequest::query()
            ->where(function (Builder $q) use ($phoneHash, $patientIds): void {
                if ($patientIds !== []) {
                    $q->orWhereIn('appointment_schedule_id', AppointmentSchedule::query()->select('id')->whereIn('patient_id', $patientIds));
                }

                if ($phoneHash !== null) {
                    $q->orWhere(fn (Builder $own) => $own->where('phone_hash', $phoneHash)->whereNull('appointment_schedule_id'));
                }
            })
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        if ($patientIds === []) {
            return $recent;
        }

        $upcoming = BookingRequest::query()
            ->whereIn('appointment_schedule_id', AppointmentSchedule::query()
                ->select('id')
                ->whereIn('patient_id', $patientIds)
                ->where('date', '>=', now()->subDay()->toDateString()))
            ->whereNotIn('id', $recent->modelKeys())
            ->get();

        return $recent->merge($upcoming);
    }
}
