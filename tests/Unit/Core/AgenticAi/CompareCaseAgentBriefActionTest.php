<?php

declare(strict_types=1);

use App\Core\AgenticAi\Actions\CompareCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Domains\Injuries\Models\Injury;

it('returns grouped chart changes against a stored snapshot', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'Left knee pain after stairs',
    ]);

    $result = app(CompareCaseAgentBriefAction::class)->execute(
        new LoadCaseAgentContextData(
            patientId: (int) $patient->id,
            caseId: (int) $case->id,
            actingTherapistId: (int) $therapist->user_id,
        ),
        [
            'case_id' => (int) $case->id,
            'patient_id' => (int) $patient->id,
            'case' => ['title' => 'Right knee pain'],
        ],
    );

    expect($result->hasSnapshot)->toBeTrue()
        ->and($result->groups)->toHaveKey('Case')
        ->and(collect($result->groups['Case'])->firstWhere('path', 'case.title')['after'] ?? null)
        ->toBe('Left knee pain after stairs');
});

it('returns an empty diff when the snapshot is missing', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create();

    $result = app(CompareCaseAgentBriefAction::class)->execute(
        new LoadCaseAgentContextData(
            patientId: (int) $patient->id,
            caseId: (int) $case->id,
            actingTherapistId: (int) $therapist->user_id,
        ),
        [],
    );

    expect($result->hasSnapshot)->toBeFalse()
        ->and($result->groups)->toBe([]);
});
