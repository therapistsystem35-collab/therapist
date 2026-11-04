<?php

declare(strict_types=1);

namespace App\Domains\Templates\Presenters;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\DTO\TemplateQuestionSummaryData;
use App\Domains\Templates\DTO\TemplateResponseOverviewData;
use App\Domains\Templates\DTO\TemplateSubmissionCursorData;
use App\Domains\Templates\Models\FormEntry;

/**
 * JSON shape of the template Responses tab. Entry ids leave encrypted, field ids do not leave at all.
 */
final class TemplateResponsePresenter
{
    /**
     * @return array<string, mixed>
     */
    public function overview(TemplateResponseOverviewData $overview, ?int $firstEntryId): array
    {
        return [
            'collecting' => true,
            'total' => $overview->total,
            'filled' => $overview->filled,
            'first_entry_id' => $firstEntryId !== null ? EncryptedId::encode($firstEntryId) : null,
            'questions' => array_map($this->question(...), $overview->questions),
        ];
    }

    /**
     * @param  list<array{kind: string, label: string, value: string, deactivated: bool, fieldId: int|null}>  $lines
     * @return array<string, mixed>
     */
    public function submission(FormEntry $entry, ?TemplateSubmissionCursorData $cursor, array $lines): array
    {
        return [
            'id' => EncryptedId::encode((int) $entry->id),
            'patient' => $this->patient($entry),
            'context' => $this->context($entry),
            'filled_at' => $entry->filled_at?->format('M j, Y g:i A'),
            'index' => $cursor?->index,
            'total' => $cursor?->total,
            'previous_id' => $cursor?->previousId !== null ? EncryptedId::encode($cursor->previousId) : null,
            'next_id' => $cursor?->nextId !== null ? EncryptedId::encode($cursor->nextId) : null,
            'lines' => array_map(static fn (array $line): array => [
                'kind' => $line['kind'],
                'label' => $line['label'],
                'value' => $line['value'],
                'deactivated' => $line['deactivated'],
            ], $lines),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function question(TemplateQuestionSummaryData $question): array
    {
        return [
            'number' => $question->number,
            'label' => $question->label,
            'type_label' => $question->typeLabel,
            'response_count' => $question->responseCount,
            'deactivated' => $question->deactivated,
            'kind' => $question->kind,
            'buckets' => $question->buckets,
            'average' => $question->average,
            'minimum' => $question->minimum,
            'maximum' => $question->maximum,
            'samples' => $question->samples,
            'sample_total' => $question->sampleTotal,
        ];
    }

    private function patient(FormEntry $entry): string
    {
        $name = trim((string) ($entry->patient?->fullName() ?? ''));

        return $name !== '' ? $name : 'Unknown patient';
    }

    private function context(FormEntry $entry): string
    {
        if ($entry->session_id !== null) {
            $date = $entry->session?->session_date?->format('M j, Y');

            return $date !== null && $date !== '' ? 'Session '.$date : 'Session';
        }

        $title = trim((string) ($entry->injury?->title ?? ''));

        return $title !== '' ? $title : 'Assignment';
    }
}
