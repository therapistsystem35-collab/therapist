<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use App\Http\Data\Patient\Portal\PatientHomeViewData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Patient home. Authorize, then the existing portal service. Approve answers the refreshed home.
 */
final class PatientHomeController
{
    public function __construct(
        private readonly PatientPortalService $portal,
        private readonly BookingPortalService $booking,
        private readonly PhoneDisplayFormatter $phones,
    ) {}

    public function show(): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $this->promoteOncePerSession($viewer);

        return $this->home($viewer);
    }

    public function approve(string $patient): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $record = $this->relationship($patient);
        Gate::authorize('updateReportsAccess', $record);

        $this->portal->approveReportsAccess((int) $record->id, (int) $viewer->id);

        return $this->home($viewer);
    }

    public function decline(string $patient): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $record = $this->relationship($patient);
        Gate::authorize('updateReportsAccess', $record);

        $this->portal->declineReportsAccess((int) $record->id, (int) $viewer->id);

        return MutationResultResource::updated();
    }

    /** A notice of a relationship the viewer can't see is a no-op. */
    public function dismissNotice(string $patient): JsonResponse
    {
        $viewer = PatientRecords::viewer();
        $id = EncryptedId::decode($patient);

        if (! $this->portal->listVisiblePatientsForViewer((int) $viewer->id)->contains('id', $id)) {
            return MutationResultResource::updated();
        }

        $record = $this->portal->findPatientWithUser($id);
        Gate::authorize('updateReportsAccess', $record);
        $this->portal->dismissCareTeamNotice($id, (int) $viewer->id);

        return MutationResultResource::updated();
    }

    private function home(User $viewer): JsonResponse
    {
        return new JsonResponse(['data' => PatientHomeViewData::forHome(
            $this->portal->home((int) $viewer->id),
            $viewer,
            canBook: (bool) config('booking.enabled') && $this->booking->hasBookableTherapist($viewer),
            phones: $this->phones,
            request: request(),
        )]);
    }

    private function promoteOncePerSession(User $viewer): void
    {
        $sessionKey = 'patient_portal_promoted_'.$viewer->id;

        if (session()->has($sessionKey)) {
            return;
        }

        session()->put($sessionKey, true);
        $this->portal->promoteNotApplicableReportsAccessForPortalViewer((int) $viewer->id);
    }

    private function relationship(string $encrypted): Patient
    {
        return $this->portal->findPatientWithUser(EncryptedId::decode($encrypted));
    }
}
