<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\IsncsciCaseFit;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * GET …/cases/{case}/isncsci: the case's ISNCSCI exams, newest first, and the answer of a save or delete.
 * `fits` is false when the case does not read as a spinal cord injury (the tab warns, and can be skipped).
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseIsncsciData extends Data
{
    /**
     * @param  list<IsncsciExamData>  $exams
     */
    public function __construct(
        public bool $fits,
        public bool $closed,
        /** The signed-in therapist's name: a new exam's examiner. */
        public string $examinerName,
        public array $exams,
        /** After a save: the saved exam's id as this answer's list carries it (ids are encrypted afresh in every answer). */
        public ?string $savedId = null,
    ) {}

    public static function forCase(Injury $case, bool $closed, string $examinerName, ?int $savedId = null): self
    {
        $saved = null;
        $exams = [];
        foreach ($case->isncsciExams()->orderByDesc('exam_date')->orderByDesc('id')->get() as $exam) {
            $row = IsncsciExamData::forExam($exam);
            if ($exam->id === $savedId) {
                $saved = $row->id;
            }
            $exams[] = $row;
        }

        return new self(
            fits: IsncsciCaseFit::fits($case),
            closed: $closed,
            examinerName: $examinerName,
            exams: $exams,
            savedId: $saved,
        );
    }
}
