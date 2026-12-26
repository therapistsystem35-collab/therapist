<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Enums\CaseStatus;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Support\PortalCaseDetailLimits;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The patient case page: the case, its therapist, the newest sessions (up to the portal cap) with their
 * payment flag, and the pain chart.
 *
 * @mixin Injury
 */
final class PatientCaseDetailResource extends JsonResource
{
    /**
     * @param  array<string, bool>  $paid  keyed by session date `Y-m-d`
     * @param  array<string, mixed>  $pain  PainProgressionService::buildChartPayload()
     */
    public function __construct(
        Injury $case,
        private readonly Patient $relationship,
        private readonly array $paid,
        private readonly array $pain,
    ) {
        parent::__construct($case);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Injury $case */
        $case = $this->resource;
        $sessions = $case->workoutSessions->sortBy([['session_date', 'desc'], ['id', 'desc']])->values();
        $total = (int) ($case->workout_sessions_count ?? $sessions->count());
        $therapist = $this->relationship->therapist;
        $therapistName = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));
        $status = CaseStatus::tryFrom((string) $case->status) ?? CaseStatus::Active;
        $paid = $this->paid;

        return [
            'patientName' => $this->relationship->user?->fullName(),
            'case' => [
                'title' => $case->title ?: null,
                'status' => $status->value,
                'injuryDate' => $case->injury_date?->format(DisplayDate::FORMAT),
                'injuryDateIso' => $case->injury_date?->format('Y-m-d'),
                'endDate' => $case->end_date?->format(DisplayDate::FORMAT),
                'endDateIso' => $case->end_date?->format('Y-m-d'),
            ],
            'therapist' => [
                'name' => $therapistName !== '' ? $therapistName : null,
                'encryptedPatientId' => EncryptedId::encode((int) $this->relationship->id),
            ],
            'totalSessions' => $total,
            'shownSessions' => $sessions->count(),
            'capped' => $total > PortalCaseDetailLimits::MAX_SESSIONS,
            'latestSession' => $sessions->first()?->session_date?->format(DisplayDate::FORMAT),
            'latestSessionIso' => $sessions->first()?->session_date?->format('Y-m-d'),
            'sessions' => $sessions->map(static function (WorkoutSession $session, int $index) use ($paid, $total): array {
                $dateKey = $session->session_date?->format('Y-m-d');
                $after = $session->pain_level_after;

                return [
                    'encryptedId' => EncryptedId::encode((int) $session->id),
                    'ordinal' => (int) ($session->getAttribute('case_ordinal') ?? ($total - $index)),
                    'date' => $session->session_date?->format(DisplayDate::FORMAT) ?? '—',
                    'dateIso' => $session->session_date?->format('Y-m-d'),
                    'durationMinutes' => $session->duration_minutes,
                    'exercises' => $session->sessionExercises
                        ->map(static fn ($row): ?string => $row->exercise?->name)
                        ->filter()
                        ->values()
                        ->all(),
                    'paid' => $dateKey !== null && (bool) ($paid[$dateKey] ?? false),
                    'painDot' => match (true) {
                        $after === null => 'neutral',
                        $after >= 7 => 'red',
                        $after >= 4 => 'amber',
                        default => 'green',
                    },
                    'viewPath' => '/patient-dashboard/view/session/'.rawurlencode(EncryptedId::encode((int) $session->id)),
                ];
            })->all(),
            'pain' => $this->pain,
        ];
    }
}
