<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Who the handoff confirm names: the guardian whose number the patient's own number replaces. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubjectiveHandoffData extends Data
{
    public function __construct(
        public ?string $guardianName,
        public string $relationship,
        public ?string $patientName,
    ) {}

    public static function forLink(Patient $patient, ?GuardianPatient $link): self
    {
        $guardian = $link?->guardianUser;

        return new self(
            guardianName: trim(implode(' ', array_filter([$guardian?->first_name, $guardian?->last_name]))) ?: null,
            relationship: (string) ($link->relationship ?? 'guardian'),
            patientName: trim(implode(' ', array_filter([$patient->user?->first_name, $patient->user?->last_name]))) ?: null,
        );
    }
}
