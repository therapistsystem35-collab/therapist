<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\PatientRecord;

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The Overview save stopped before moving portal access from the guardian to the patient: the copy
 * of the confirm dialog. Repeat the save with `confirm_handoff: true` to go ahead.
 *
 * @mixin Patient
 */
final class SubjectiveHandoffResource extends JsonResource
{
    public function __construct(Patient $patient, private readonly ?GuardianPatient $link)
    {
        parent::__construct($patient);
    }

    /**
     * @return array{saved: false, requires_handoff_confirmation: true, handoff: array{guardian_name: string, relationship: string, patient_name: string}}
     */
    public function toArray(Request $request): array
    {
        /** @var Patient $patient */
        $patient = $this->resource;
        $guardian = $this->link?->guardianUser;

        return [
            'saved' => false,
            'requires_handoff_confirmation' => true,
            'handoff' => [
                'guardian_name' => trim(implode(' ', array_filter([
                    $guardian?->first_name,
                    $guardian?->last_name,
                ]))) ?: 'The guardian',
                'relationship' => (string) ($this->link?->relationship ?? 'guardian'),
                'patient_name' => trim(implode(' ', array_filter([
                    $patient->user?->first_name,
                    $patient->user?->last_name,
                ]))) ?: 'This patient',
            ],
        ];
    }
}
