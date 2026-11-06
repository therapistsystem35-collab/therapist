<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Services\PatientService;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * "Resend access request" on the subjective overview, for a patient who declined sharing reports.
 * Another therapist's patient answers 404, not 403.
 */
final class PhysioReportsAccessController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PatientPortalService $portal,
    ) {}

    public function resend(string $patient): JsonResponse
    {
        $therapistId = (int) auth()->id();
        $record = $this->patients->findForTherapist(EncryptedId::decode($patient), $therapistId);
        abort_if($record === null, 404);
        Gate::authorize('update', $record);

        if (! $this->portal->resendReportsAccessRequest((int) $record->id, $therapistId)) {
            throw ValidationException::withMessages([
                'reports_access' => 'Reports access can only be resent after the patient has declined and logged into the portal.',
            ]);
        }

        return MutationResultResource::of(['sent' => true]);
    }
}
