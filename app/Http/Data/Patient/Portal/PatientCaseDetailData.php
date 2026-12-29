<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Support\PortalCaseDetailLimits;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Http\Data\Physio\Cases\PainProgressionData;
use Spatie\LaravelData\Data;

/** GET /api/patient/cases/{case}: one case, its sessions (the latest ones, capped) and the pain chart. */
final class PatientCaseDetailData extends Data
{
    /**
     * @param  list<PortalCaseSessionData>  $sessions  newest first
     */
    public function __construct(
        public ?string $patientName,
        public PortalCaseSummaryData $case,
        public PortalCaseTherapistData $therapist,
        public int $totalSessions,
        public int $shownSessions,
        public bool $capped,
        public ?string $latestSession,
        public ?string $latestSessionIso,
        public array $sessions,
        public PainProgressionData $pain,
    ) {}

    /**
     * @param  array<string, bool>  $paid  keyed by session date `Y-m-d`
     * @param  array<string, mixed>  $pain  PainProgressionService::buildChartPayload()
     */
    public static function forCase(Injury $case, Patient $relationship, array $paid, array $pain): self
    {
        $sessions = $case->workoutSessions->sortBy([['session_date', 'desc'], ['id', 'desc']])->values();
        $total = (int) ($case->getAttribute('workout_sessions_count') ?? $sessions->count());
        $therapist = $relationship->therapist;
        $therapistName = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));
        $status = CaseStatus::tryFrom((string) $case->status) ?? CaseStatus::Active;
        $latest = $sessions->first();

        return new self(
            patientName: $relationship->user?->fullName(),
            case: new PortalCaseSummaryData(
                title: $case->title ?: null,
                status: $status->value,
                injuryDate: $case->injury_date?->format(DisplayDate::FORMAT),
                injuryDateIso: $case->injury_date?->format('Y-m-d'),
                endDate: $case->end_date?->format(DisplayDate::FORMAT),
                endDateIso: $case->end_date?->format('Y-m-d'),
            ),
            therapist: new PortalCaseTherapistData(
                name: $therapistName !== '' ? $therapistName : null,
                encryptedPatientId: EncryptedId::encode((int) $relationship->id),
            ),
            totalSessions: $total,
            shownSessions: $sessions->count(),
            capped: $total > PortalCaseDetailLimits::MAX_SESSIONS,
            latestSession: $latest?->session_date->format(DisplayDate::FORMAT),
            latestSessionIso: $latest?->session_date->format('Y-m-d'),
            sessions: $sessions->map(static function (WorkoutSession $session, int $index) use ($paid, $total): PortalCaseSessionData {
                $dateKey = $session->session_date->format('Y-m-d');
                $after = $session->pain_level_after;

                return new PortalCaseSessionData(
                    encryptedId: EncryptedId::encode((int) $session->id),
                    ordinal: (int) ($session->getAttribute('case_ordinal') ?? ($total - $index)),
                    date: $session->session_date->format(DisplayDate::FORMAT),
                    dateIso: $dateKey,
                    durationMinutes: $session->duration_minutes,
                    exercises: $session->sessionExercises
                        ->map(static fn (SessionExercise $row): ?string => $row->exercise?->name)
                        ->filter()
                        ->values()
                        ->all(),
                    paid: (bool) ($paid[$dateKey] ?? false),
                    painDot: match (true) {
                        $after === null => 'neutral',
                        $after >= 7 => 'red',
                        $after >= 4 => 'amber',
                        default => 'green',
                    },
                    viewPath: '/patient-dashboard/view/session/'.rawurlencode(EncryptedId::encode((int) $session->id)),
                );
            })->all(),
            pain: PainProgressionData::from($pain),
        );
    }
}
