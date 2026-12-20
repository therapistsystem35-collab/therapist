<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * "Resend access request" on the subjective overview, for a patient who declined sharing reports.
 * Another therapist's patient is 403.
 */
final class PhysioReportsAccessController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly PatientPortalService $portal,
    ) {}

    public function resend(string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');

        if (! $this->portal->resendReportsAccessRequest((int) $record->id, (int) auth()->id())) {
            throw ValidationException::withMessages([
                'reports_access' => 'Reports access can only be resent after the patient has declined and logged into the portal.',
            ]);
        }

        return MutationResultResource::of(['sent' => true]);
    }
}
