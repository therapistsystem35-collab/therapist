<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Illuminate\Support\Carbon;
use Spatie\LaravelData\Data;

/** GET /api/patient/relationships/{patient}: one therapist and the cases with them. */
final class TherapistDetailData extends Data
{
    /**
     * @param  list<TherapistCaseData>  $cases
     */
    public function __construct(
        public ?string $patientName,
        public ?string $pageTitle,
        public PortalTherapistData $therapist,
        public ?string $fileNo,
        public bool $isActive,
        public array $cases,
    ) {}

    public static function forRelationship(Patient $detail, PhoneDisplayFormatter $phones): self
    {
        $therapist = $detail->therapist;
        $rawName = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));

        return new self(
            patientName: $detail->user?->fullName(),
            pageTitle: $rawName !== '' ? $rawName : null,
            therapist: PortalTherapistData::forTherapist($therapist, $phones, displayWhenEmpty: false),
            fileNo: $detail->file_no,
            isActive: $detail->injuries->contains(static fn (Injury $injury): bool => ! CaseMutationGuard::isClosed($injury)),
            cases: $detail->injuries->map(static function (Injury $injury): TherapistCaseData {
                $latest = $injury->getAttribute('workout_sessions_max_session_date');

                return new TherapistCaseData(
                    encryptedId: EncryptedId::encode((int) $injury->id),
                    title: $injury->title ?: null,
                    status: (CaseStatus::tryFrom((string) $injury->status) ?? CaseStatus::Active)->value,
                    injuryDate: $injury->injury_date?->format(DisplayDate::FORMAT),
                    endDate: $injury->end_date?->format(DisplayDate::FORMAT),
                    sessionCount: (int) ($injury->getAttribute('workout_sessions_count') ?? 0),
                    latestSessionDate: $latest !== null ? Carbon::parse($latest)->format(DisplayDate::FORMAT) : null,
                );
            })->values()->all(),
        );
    }
}
