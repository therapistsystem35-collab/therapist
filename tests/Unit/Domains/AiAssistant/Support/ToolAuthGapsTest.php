<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Support\InjectPageContextHints;
use App\Domains\AiAssistant\DTO\CopilotPageContextData;
use App\Domains\AiAssistant\Tools\Sessions\GetPatientSessionsTool;
use App\Domains\AiAssistant\Tools\Statistics\PatientCountTool;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('returns not_found_or_forbidden for inactive physio calling patientCount', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => false]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    $list = Mockery::mock(IPhysioPatientListService::class);
    $list->shouldNotReceive('countCaseloadForTherapist');

    $tool = new PatientCountTool($list);
    $result = $tool->execute(
        [],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});

it('returns not_found_or_forbidden when getPatientSessions lacks case_id', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();
    $this->actingAs($user);

    $tool = new GetPatientSessionsTool(
        new ResolveOwnedPatient(Mockery::mock(IPatientService::class)),
        Mockery::mock(IInjuryService::class),
        Mockery::mock(ISessionService::class),
    );

    $result = $tool->execute(
        ['patient_id' => 42],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});

it('injects missing patient_id from page context without overriding explicit args', function (): void {
    $ctx = new CopilotPageContextData(patientId: 42, caseId: 7);

    expect(InjectPageContextHints::merge([], $ctx))->toBe([
        'patient_id' => 42,
        'case_id' => 7,
    ])->and(InjectPageContextHints::merge(['patient_id' => 99], $ctx))->toBe([
        'patient_id' => 99,
        'case_id' => 7,
    ]);
});
