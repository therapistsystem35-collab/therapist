<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\IsncsciExam;
use App\Domains\Injuries\Requests\IsncsciExamRules;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Injuries\Support\IsncsciScores;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Cases\CaseIsncsciData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The case's ISNCSCI (ASIA) exams. Same access as the other case data: the therapist's own case to read, an open
 * case to write. Every write answers with the refreshed list.
 *
 * The classification is calculated in the browser by the isncsci package; the server checks every value is allowed
 * and that a completed exam has all its scores and results, and stores them as sent. The stored results are the
 * record of what the examiner saw; the tab shows what the stored scores calculate to (withCalculatedResults).
 */
final class PhysioCaseIsncsciController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly PhysioCaseSessionGuard $guard,
    ) {}

    public function show(string $patient, string $case): JsonResponse
    {
        return $this->list($this->records->case($patient, $case));
    }

    public function store(Request $request, string $patient, string $case): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $user = PhysioRecords::therapist();

        // The exam is dated the day it is recorded, by the therapist recording it; an edit keeps both.
        $exam = new IsncsciExam([
            'injury_id' => $record->id,
            'exam_date' => now()->toDateString(),
            'examiner_id' => $user->id,
            'examiner_name' => $user->fullName(),
            'created_by' => $user->id,
        ]);
        $this->fill($exam, $request, (int) $user->id);
        $exam->save();

        return $this->list($record, $exam->id);
    }

    public function update(Request $request, string $patient, string $case, string $exam): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $user = PhysioRecords::therapist();
        $row = $this->exam($record, $exam);

        $this->fill($row, $request, (int) $user->id);
        $row->save();

        return $this->list($record, $row->id);
    }

    public function destroy(string $patient, string $case, string $exam): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $this->exam($record, $exam)->delete();

        return $this->list($record);
    }

    private function fill(IsncsciExam $exam, Request $request, int $userId): void
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate(IsncsciExamRules::rules());
        $completed = $data['status'] === IsncsciExam::STATUS_COMPLETED;
        $scores = IsncsciScores::normalize($data['scores'] ?? []);
        $analContraction = $this->nullableString($data['voluntary_anal_contraction'] ?? null);
        $analPressure = $this->nullableString($data['deep_anal_pressure'] ?? null);

        if ($completed) {
            $remaining = IsncsciScores::remaining($scores, $analContraction, $analPressure);
            if ($remaining > 0) {
                throw ValidationException::withMessages([
                    'status' => "Enter every score before completing the exam ({$remaining} remaining). Save it as a draft instead.",
                ]);
            }
        }

        $exam->fill([
            'status' => $data['status'],
            'scores' => $scores,
            'voluntary_anal_contraction' => $analContraction,
            'deep_anal_pressure' => $analPressure,
            'right_lowest_non_key_muscle' => $this->nullableString($data['right_lowest_non_key_muscle'] ?? null),
            'left_lowest_non_key_muscle' => $this->nullableString($data['left_lowest_non_key_muscle'] ?? null),
            'comments' => $this->nullableString($data['comments'] ?? null),
            // A draft keeps no results: they would not match scores that can still change.
            'results' => $completed ? $data['results'] : null,
            'calculator_version' => $completed ? $this->nullableString($data['calculator_version'] ?? null) : null,
            'updated_by' => $userId,
        ]);
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function list(Injury $case, ?int $savedId = null): JsonResponse
    {
        return new JsonResponse(['data' => CaseIsncsciData::forCase(
            $case,
            $this->guard->isCaseClosed($case),
            PhysioRecords::therapist()->fullName(),
            $savedId,
        )]);
    }

    private function exam(Injury $case, string $encrypted): IsncsciExam
    {
        $row = IsncsciExam::query()->find(EncryptedId::decode($encrypted));
        abort_if($row === null, 404);
        abort_unless($row->injury_id === (int) $case->id, 404);

        return $row;
    }
}
