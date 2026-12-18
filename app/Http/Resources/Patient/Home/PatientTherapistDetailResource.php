<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Home;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One therapist relationship of the patient: the therapist's contact, the file number and the cases.
 *
 * @mixin Patient
 */
final class PatientTherapistDetailResource extends JsonResource
{
    public function __construct(Patient $relationship, private readonly PhoneDisplayFormatter $phones)
    {
        parent::__construct($relationship);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Patient $detail */
        $detail = $this->resource;
        $therapist = $detail->therapist;
        $rawName = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));

        return [
            'patientName' => $detail->user?->fullName(),
            'pageTitle' => $rawName !== '' ? $rawName : null,
            'therapist' => [
                'name' => $rawName !== '' ? Str::title($rawName) : null,
                'type' => $therapist?->therapistProfile?->type?->value,
                'phone' => $therapist?->phone,
                'phoneDisplay' => filled($therapist?->phone) ? $this->phones->format($therapist->phone) : null,
                'email' => $therapist?->email,
            ],
            'fileNo' => $detail->file_no,
            'isActive' => $detail->injuries->contains(static fn ($injury): bool => ! CaseMutationGuard::isClosed($injury)),
            'cases' => $detail->injuries->map(static function ($injury): array {
                $latest = $injury->workout_sessions_max_session_date;

                return [
                    'encryptedId' => EncryptedId::encode((int) $injury->id),
                    'title' => $injury->title ?: null,
                    'status' => (CaseStatus::tryFrom((string) $injury->status) ?? CaseStatus::Active)->value,
                    'injuryDate' => $injury->injury_date?->format(DisplayDate::FORMAT),
                    'endDate' => $injury->end_date?->format(DisplayDate::FORMAT),
                    'sessionCount' => (int) ($injury->workout_sessions_count ?? 0),
                    'latestSessionDate' => $latest !== null ? Carbon::parse($latest)->format(DisplayDate::FORMAT) : null,
                ];
            })->all(),
        ];
    }
}
