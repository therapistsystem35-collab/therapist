<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\DTO\TemplateSubmissionCursorData;
use App\Domains\Templates\Models\FormEntry;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/templates/{template}/responses/{entry}: one patient's answers, with the previous and next. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TemplateSubmissionData extends Data
{
    /**
     * @param  list<TemplateSubmissionLineData>  $lines
     */
    public function __construct(
        public string $id,
        public string $patient,
        /** The session date or the case title the template was filled for. */
        public string $context,
        public ?string $filledAt,
        public ?int $index,
        public ?int $total,
        public ?string $previousId,
        public ?string $nextId,
        public array $lines,
    ) {}

    /**
     * @param  list<array{kind: string, label: string, value: string, deactivated: bool, fieldId: int|null}>  $lines
     */
    public static function forEntry(FormEntry $entry, ?TemplateSubmissionCursorData $cursor, array $lines): self
    {
        $name = trim((string) ($entry->patient?->fullName() ?? ''));

        return new self(
            id: EncryptedId::encode((int) $entry->id),
            patient: $name !== '' ? $name : 'Unknown patient',
            context: self::context($entry),
            filledAt: $entry->filled_at?->format('M j, Y g:i A'),
            index: $cursor?->index,
            total: $cursor?->total,
            previousId: $cursor?->previousId !== null ? EncryptedId::encode($cursor->previousId) : null,
            nextId: $cursor?->nextId !== null ? EncryptedId::encode($cursor->nextId) : null,
            lines: array_map(static fn (array $line): TemplateSubmissionLineData => new TemplateSubmissionLineData($line['kind'], $line['label'], $line['value'], $line['deactivated']), $lines),
        );
    }

    private static function context(FormEntry $entry): string
    {
        if ($entry->session_id !== null) {
            $date = $entry->session?->session_date?->format('M j, Y');

            return $date !== null ? 'Session '.$date : 'Session';
        }

        $title = trim((string) ($entry->injury->title ?? ''));

        return $title !== '' ? $title : 'Assignment';
    }
}
