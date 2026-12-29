<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Http\Data\Shared\NamedOptionData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET …/cases/{case}/sessions/{session}: the session panel. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseSessionData extends Data
{
    /**
     * @param  list<SessionExerciseRowData>  $exercises
     * @param  list<CaseTemplateEntryData>  $templates
     * @param  list<NamedOptionData>  $assignableTemplates  the active templates a session can take
     */
    public function __construct(
        public string $id,
        public ?int $caseOrdinal,
        /** Y-m-d */
        public string $date,
        public string $dateLabel,
        public ?int $duration,
        public ?int $painBefore,
        public ?int $painAfter,
        public ?string $progression,
        public ?string $notes,
        public ?string $feedback,
        public ?string $treatment,
        public bool $closed,
        public int $exercisesWithoutDose,
        public array $exercises,
        public array $templates,
        public array $assignableTemplates,
        public SessionPaymentData $payment,
    ) {}

    /**
     * @param  Collection<int, SessionExercise>  $exercises
     * @param  Collection<int, FormEntry>  $templates
     * @param  Collection<int, Template>  $assignableTemplates
     * @param  array{total: float, count: int}  $payments  stored (USD) amounts, shown in the therapist's currency
     */
    public static function forSession(
        WorkoutSession $session,
        bool $closed,
        Collection $exercises,
        Collection $templates,
        array $payments,
        string $currency,
        float $lbpRate,
        ?int $caseOrdinal = null,
        Collection $assignableTemplates = new Collection,
    ): self {
        return new self(
            id: EncryptedId::encode((int) $session->id),
            caseOrdinal: $caseOrdinal,
            date: $session->session_date->format('Y-m-d'),
            dateLabel: $session->session_date->format(DisplayDate::PADDED),
            duration: $session->duration_minutes,
            painBefore: $session->pain_level_before,
            painAfter: $session->pain_level_after,
            progression: $session->progression_evaluation,
            notes: $session->notes,
            feedback: $session->feedback,
            treatment: $session->treatment,
            closed: $closed,
            exercisesWithoutDose: $exercises->reject(static fn (SessionExercise $row): bool => ExportExerciseProgramAction::hasDose($row))->count(),
            exercises: $exercises->map(static fn (SessionExercise $row): SessionExerciseRowData => SessionExerciseRowData::forRow($row))->values()->all(),
            templates: CaseTemplateEntries::rows($templates),
            assignableTemplates: NamedOptionData::forTemplates($assignableTemplates),
            payment: new SessionPaymentData(
                total: CurrencyFormatter::format((float) $payments['total'], $currency, $lbpRate),
                count: (int) $payments['count'],
            ),
        );
    }
}
