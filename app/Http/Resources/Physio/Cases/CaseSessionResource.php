<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Actions\ExportExerciseProgramAction;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Finance\Support\CurrencyFormatter;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\SystemTemplateText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The session panel of the physio case page: notes, treatment, exercise log, templates and payments.
 *
 * @mixin WorkoutSession
 */
final class CaseSessionResource extends JsonResource
{
    /**
     * @param  Collection<int, SessionExercise>  $exercises
     * @param  Collection<int, FormEntry>  $templates
     * @param  Collection<int, Template>  $assignableTemplates  templates assignable to a session
     * @param  array{total: float, count: int}  $payments  stored (USD) amounts, shown in the therapist's currency
     */
    public function __construct(
        WorkoutSession $session,
        private readonly bool $closed,
        private readonly Collection $exercises,
        private readonly Collection $templates,
        private readonly array $payments,
        private readonly string $currency,
        private readonly float $lbpRate,
        private readonly ?int $caseOrdinal = null,
        private readonly Collection $assignableTemplates = new Collection,
    ) {
        parent::__construct($session);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var WorkoutSession $session */
        $session = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $session->id),
            'case_ordinal' => $this->caseOrdinal,
            'date' => $session->session_date->format('Y-m-d'),
            'date_label' => $session->session_date->format(DisplayDate::PADDED),
            'duration' => $session->duration_minutes,
            'pain_before' => $session->pain_level_before,
            'pain_after' => $session->pain_level_after,
            'progression' => $session->progression_evaluation,
            'notes' => $session->notes,
            'feedback' => $session->feedback,
            'treatment' => $session->treatment,
            'closed' => $this->closed,
            'exercises_without_dose' => $this->exercises->reject(static fn (SessionExercise $row): bool => ExportExerciseProgramAction::hasDose($row))->count(),
            'exercises' => $this->exercises->map(static fn (SessionExercise $row): array => [
                'id' => EncryptedId::encode((int) $row->id),
                'exercise_id' => $row->exercise !== null ? EncryptedId::encode((int) $row->exercise->id) : null,
                'name' => (string) ($row->exercise?->name ?? 'Exercise'),
                'body_area' => filled($row->exercise?->body_area) ? ExerciseBodyAreas::label((string) $row->exercise->body_area) : null,
                'sets' => $row->sets,
                'reps' => $row->reps,
                'weight' => $row->weight,
                'duration_seconds' => $row->duration_seconds,
                'times_per_day' => $row->times_per_day,
                'days_per_week' => $row->days_per_week,
                'side' => $row->side?->value,
                'equipment' => $row->eequipment,
                'notes' => $row->notes,
                'is_homework' => (bool) $row->is_homework,
                'has_dose' => ExportExerciseProgramAction::hasDose($row),
            ])->values()->all(),
            'templates' => CaseTemplateEntryRows::of($this->templates),
            'assignable_templates' => $this->assignableTemplates->map(static fn (Template $template): array => [
                'id' => EncryptedId::encode((int) $template->id),
                'name' => SystemTemplateText::name($template),
            ])->values()->all(),
            'payment' => [
                'total' => CurrencyFormatter::format((float) $this->payments['total'], $this->currency, $this->lbpRate),
                'count' => (int) $this->payments['count'],
            ],
        ];
    }
}
