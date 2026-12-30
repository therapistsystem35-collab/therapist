<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\IsncsciExam;
use App\Domains\Injuries\Support\IsncsciScores;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

function isncsciUrl(int $patientId, int $caseId, ?int $examId = null): string
{
    $url = '/api/physio/patients/'.rawurlencode(EncryptedId::encode($patientId))
        .'/cases/'.rawurlencode(EncryptedId::encode($caseId)).'/isncsci';

    return $examId === null ? $url : $url.'/'.rawurlencode(EncryptedId::encode($examId));
}

/** @return array{0: User, 1: Patient} */
function isncsciOwner(): array
{
    $owner = User::factory()->therapist()->create(['first_name' => 'Sam', 'middle_name' => null, 'last_name' => 'Hadi']);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);

    return [$owner, makePatient((int) $owner->id)];
}

/** Every score entered: sensory 2 to T10 then 0, arms 5, legs 0 (spec case 1). */
function isncsciFullScores(): array
{
    $side = ['motor' => [], 'light_touch' => [], 'pin_prick' => []];
    $t10 = array_search('T10', IsncsciScores::SENSORY_LEVELS, true);
    foreach (IsncsciScores::SENSORY_LEVELS as $index => $level) {
        $side['light_touch'][$level] = $index <= $t10 ? '2' : '0';
        $side['pin_prick'][$level] = $index <= $t10 ? '2' : '0';
    }
    foreach (IsncsciScores::MOTOR_LEVELS as $level) {
        $side['motor'][$level] = in_array($level, ['C5', 'C6', 'C7', 'C8', 'T1'], true) ? '5' : '0';
    }

    return ['right' => $side, 'left' => $side];
}

function isncsciResults(string $grade = 'A'): array
{
    $sides = ['sensoryRight' => 'T10', 'sensoryLeft' => 'T10', 'motorRight' => 'T10', 'motorLeft' => 'T10'];
    $sideTotals = ['upperExtremity' => '25', 'lowerExtremity' => '0', 'lightTouch' => '34', 'pinPrick' => '34', 'motor' => '25'];

    return [
        'classification' => [
            'ASIAImpairmentScale' => $grade,
            'neurologicalLevelOfInjury' => 'T10',
            'injuryComplete' => 'C',
            'neurologicalLevels' => $sides,
            'zoneOfPartialPreservations' => $sides,
        ],
        'totals' => [
            'upperExtremity' => '50',
            'lowerExtremity' => '0',
            'lightTouch' => '68',
            'pinPrick' => '68',
            'right' => $sideTotals,
            'left' => $sideTotals,
        ],
    ];
}

function isncsciPayload(array $overrides = []): array
{
    return array_merge([
        'status' => 'draft',
        'comments' => '',
        'scores' => ['right' => ['light_touch' => ['C2' => '2', 'C3' => '']], 'left' => []],
        'voluntary_anal_contraction' => null,
        'deep_anal_pressure' => null,
        'right_lowest_non_key_muscle' => null,
        'left_lowest_non_key_muscle' => null,
        'results' => null,
        'calculator_version' => null,
    ], $overrides);
}

function isncsciCompleted(array $overrides = []): array
{
    return isncsciPayload(array_merge([
        'status' => 'completed',
        'scores' => isncsciFullScores(),
        'voluntary_anal_contraction' => 'No',
        'deep_anal_pressure' => 'No',
        'results' => isncsciResults(),
        'calculator_version' => '2.0.6',
    ], $overrides));
}

it('rejects a guest and another therapist', function (): void {
    [, $patient] = isncsciOwner();
    $case = Injury::factory()->forPatient($patient)->create();
    $url = isncsciUrl((int) $patient->id, (int) $case->id);

    $this->getJson($url)->assertUnauthorized();

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $this->actingAs($other)->getJson($url)->assertForbidden();
    $this->actingAs($other)->postJson($url, isncsciPayload())->assertForbidden();
});

it('says whether the case reads as a spinal cord injury', function (): void {
    [$owner, $patient] = isncsciOwner();
    $knee = Injury::factory()->forPatient($patient)->create(['title' => 'Knee sprain']);
    $sci = Injury::factory()->forPatient($patient)->create(['title' => 'Spinal Cord Injury Rehabilitation']);

    $this->actingAs($owner)->getJson(isncsciUrl((int) $patient->id, (int) $knee->id))
        ->assertOk()
        ->assertExactJson(['data' => ['fits' => false, 'closed' => false, 'examiner_name' => 'Sam Hadi', 'exams' => [], 'saved_id' => null]]);

    $this->getJson(isncsciUrl((int) $patient->id, (int) $sci->id))->assertOk()->assertJsonPath('data.fits', true);
});

it('saves a draft as entered: blanks stay empty and no results are kept', function (): void {
    [$owner, $patient] = isncsciOwner();
    $case = Injury::factory()->forPatient($patient)->create();

    $response = $this->actingAs($owner)
        ->postJson(isncsciUrl((int) $patient->id, (int) $case->id), isncsciPayload(['results' => isncsciResults(), 'comments' => 'Pain at T6']))
        ->assertOk()
        ->assertJsonPath('data.exams.0.status', 'draft')
        ->assertJsonPath('data.exams.0.results', null)
        ->assertJsonPath('data.exams.0.calculator_version', null)
        ->assertJsonPath('data.exams.0.comments', 'Pain at T6')
        ->assertJsonPath('data.exams.0.scores.right.light_touch', ['C2' => '2'])
        ->assertJsonPath('data.exams.0.scores.left.motor', []);

    expect($response->json('data.saved_id'))->toBe($response->json('data.exams.0.id'));

    $exam = IsncsciExam::query()->sole();
    expect($exam->injury_id)->toBe((int) $case->id)
        ->and($exam->examiner_id)->toBe((int) $owner->id)
        ->and($exam->created_by)->toBe((int) $owner->id)
        ->and($exam->results)->toBeNull()
        // Dated today and examined by the therapist recording it: the server's, not the request's.
        ->and($exam->exam_date->format('Y-m-d'))->toBe(now()->toDateString())
        ->and($exam->examiner_name)->toBe('Sam Hadi');
    // Free text is encrypted at rest, as the case's own notes are.
    expect(DB::table('case_isncsci_exams')->value('comments'))->not->toBe('Pain at T6');
});

it('completes an exam only when every score is entered', function (): void {
    [$owner, $patient] = isncsciOwner();
    $case = Injury::factory()->forPatient($patient)->create();
    $url = isncsciUrl((int) $patient->id, (int) $case->id);

    $missing = isncsciFullScores();
    unset($missing['left']['pin_prick']['S3']);
    $this->actingAs($owner)->postJson($url, isncsciCompleted(['scores' => $missing]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);

    $this->postJson($url, isncsciCompleted(['deep_anal_pressure' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);

    $this->postJson($url, isncsciCompleted(['results' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['results']);

    expect(IsncsciExam::query()->count())->toBe(0);

    $this->postJson($url, isncsciCompleted(['right_lowest_non_key_muscle' => 'L3']))
        ->assertOk()
        ->assertJsonPath('data.exams.0.status', 'completed')
        ->assertJsonPath('data.exams.0.results.classification.ASIAImpairmentScale', 'A')
        ->assertJsonPath('data.exams.0.results.totals.lightTouch', '68')
        ->assertJsonPath('data.exams.0.calculator_version', '2.0.6')
        ->assertJsonPath('data.exams.0.right_lowest_non_key_muscle', 'L3')
        ->assertJsonPath('data.exams.0.scores.right.motor.C5', '5')
        ->assertJsonPath('data.exams.0.scores.left.motor.L2', '0');
});

it('refuses values the exam does not allow', function (array $scores, array $extra): void {
    [$owner, $patient] = isncsciOwner();
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($owner)
        ->postJson(isncsciUrl((int) $patient->id, (int) $case->id), isncsciPayload(['scores' => $scores, ...$extra]))
        ->assertUnprocessable();

    expect(IsncsciExam::query()->count())->toBe(0);
})->with([
    'sensory 3' => [['right' => ['light_touch' => ['C5' => '3']]], []],
    'marker on a normal sensory score' => [['right' => ['pin_prick' => ['C5' => '2*']]], []],
    'marker on a normal motor score' => [['left' => ['motor' => ['C5' => '5**']]], []],
    'motor on a non-key level' => [['left' => ['motor' => ['T6' => '3']]], []],
    'an unknown level' => [['left' => ['light_touch' => ['C1' => '2']]], []],
    'an unknown side' => [['middle' => []], []],
    'a number, not a string' => [['right' => ['motor' => ['C5' => 5]]], []],
    'anal contraction maybe' => [[], ['voluntary_anal_contraction' => 'Maybe']],
    'lowest non-key muscle T6' => [[], ['left_lowest_non_key_muscle' => 'T6']],
]);

it('accepts the markers on abnormal and NT scores', function (): void {
    [$owner, $patient] = isncsciOwner();
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($owner)
        ->postJson(isncsciUrl((int) $patient->id, (int) $case->id), isncsciPayload([
            'scores' => ['right' => ['light_touch' => ['C5' => '1*', 'C6' => 'NT**'], 'motor' => ['C5' => '4**', 'C6' => '0*']]],
        ]))
        ->assertOk()
        ->assertJsonPath('data.exams.0.scores.right.light_touch', ['C5' => '1*', 'C6' => 'NT**'])
        ->assertJsonPath('data.exams.0.scores.right.motor', ['C5' => '4**', 'C6' => '0*']);
});

it('ignores a sent date and examiner, lists newest first, edits, and deletes an exam of this case only', function (): void {
    [$owner, $patient] = isncsciOwner();
    $case = Injury::factory()->forPatient($patient)->create();
    $otherCase = Injury::factory()->forPatient($patient)->create();
    $url = isncsciUrl((int) $patient->id, (int) $case->id);

    $this->actingAs($owner)->postJson($url, isncsciPayload(['exam_date' => '2020-01-01', 'examiner_name' => 'Someone else']))
        ->assertOk()
        ->assertJsonPath('data.exams.0.exam_date', now()->toDateString())
        ->assertJsonPath('data.exams.0.examiner_name', 'Sam Hadi');
    $draft = IsncsciExam::query()->sole();
    $draft->forceFill(['exam_date' => '2026-10-01'])->save();
    $this->postJson($url, isncsciCompleted())->assertOk();

    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.exams.0.exam_date', now()->toDateString())
        ->assertJsonPath('data.exams.1.exam_date', '2026-10-01');

    // An edit keeps the exam's date and examiner, whoever saves it.
    $this->putJson(isncsciUrl((int) $patient->id, (int) $case->id, $draft->id), isncsciCompleted(['exam_date' => '2026-12-31', 'examiner_name' => 'Dr Lee']))
        ->assertOk()
        ->assertJsonPath('data.exams.1.status', 'completed')
        ->assertJsonPath('data.exams.1.exam_date', '2026-10-01')
        ->assertJsonPath('data.exams.1.examiner_name', 'Sam Hadi')
        ->assertJsonPath('data.saved_id', fn (string $id): bool => EncryptedId::decode($id) === $draft->id);
    expect($draft->refresh()->updated_by)->toBe((int) $owner->id);

    // An exam reached through another case's URL is not found.
    $this->putJson(isncsciUrl((int) $patient->id, (int) $otherCase->id, $draft->id), isncsciPayload())->assertNotFound();
    $this->deleteJson(isncsciUrl((int) $patient->id, (int) $otherCase->id, $draft->id))->assertNotFound();

    $this->deleteJson(isncsciUrl((int) $patient->id, (int) $case->id, $draft->id))
        ->assertOk()
        ->assertJsonCount(1, 'data.exams');
    expect(IsncsciExam::query()->count())->toBe(1);
});

it('keeps the exams of a closed case read-only', function (): void {
    [$owner, $patient] = isncsciOwner();
    $closed = Injury::factory()->forPatient($patient)->closed()->create();
    $exam = IsncsciExam::query()->create([
        'injury_id' => $closed->id,
        'exam_date' => '2026-11-01',
        'examiner_name' => 'Sam Hadi',
        'status' => 'draft',
        'scores' => [],
    ]);
    $url = isncsciUrl((int) $patient->id, (int) $closed->id);

    $this->actingAs($owner)->getJson($url)->assertOk()
        ->assertJsonPath('data.closed', true)
        ->assertJsonCount(1, 'data.exams');
    $this->postJson($url, isncsciPayload())->assertUnprocessable()->assertJsonValidationErrors(['case']);
    $this->putJson(isncsciUrl((int) $patient->id, (int) $closed->id, $exam->id), isncsciPayload())->assertUnprocessable()->assertJsonValidationErrors(['case']);
    $this->deleteJson(isncsciUrl((int) $patient->id, (int) $closed->id, $exam->id))->assertUnprocessable()->assertJsonValidationErrors(['case']);

    expect(IsncsciExam::query()->whereKey($exam->id)->exists())->toBeTrue();
});

it('removes the exams with their case', function (): void {
    [, $patient] = isncsciOwner();
    $case = Injury::factory()->forPatient($patient)->create();
    IsncsciExam::query()->create([
        'injury_id' => $case->id,
        'exam_date' => '2026-11-01',
        'examiner_name' => 'Sam Hadi',
        'status' => 'draft',
        'scores' => [],
    ]);

    $case->delete();

    expect(IsncsciExam::query()->count())->toBe(0);
});
