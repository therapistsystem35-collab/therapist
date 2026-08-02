<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Actions\GetLastSessionForCaseAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Tools\Patients\GetDiagnosisTool;
use App\Domains\AiAssistant\Tools\Patients\GetTreatmentPlanTool;
use App\Domains\AiAssistant\Tools\Sessions\GetLastSessionTool;
use App\Domains\AiAssistant\Tools\Sessions\GetPatientSessionsTool;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

function clinicalToolsPhysio(): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();

    return $user;
}

function clinicalPatientStub(int $id, int $therapistId): \App\Domains\Patients\Models\Patient
{
    $user = User::factory()->patient()->create([
        'first_name' => 'Ahmed',
        'last_name' => 'Hassan',
    ]);

    $patient = new \App\Domains\Patients\Models\Patient([
        'therapist_id' => $therapistId,
        'file_no' => 'PT-1042',
        'is_active' => true,
        'user_id' => $user->id,
    ]);
    $patient->id = $id;
    $patient->setRelation('user', $user);

    return $patient;
}

function clinicalInjuryStub(int $id, array $attrs = []): Injury
{
    $injury = new Injury(array_merge([
        'title' => 'Left knee ACL',
        'diagnose' => 'ACL tear grade II',
        'notes' => 'Focus on quad control.',
        'cause' => 'Sports injury',
        'body_area' => 'knee',
        'severity' => 'moderate',
        'status' => 'active',
        'injury_date' => Carbon::parse('2026-06-01'),
    ], $attrs));
    $injury->id = $id;

    return $injury;
}

it('returns diagnoses for owned patient cases', function (): void {
    $user = clinicalToolsPhysio();
    $this->actingAs($user);

    $patient = clinicalPatientStub(42, (int) $user->id);
    $case = clinicalInjuryStub(7);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')->once()->andReturn($patient);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->with((int) $patient->user_id, (int) $user->id)
        ->andReturn(new Collection([$case]));

    $tool = new GetDiagnosisTool(
        new ResolveOwnedPatient($patientService),
        $injuryService,
    );

    $result = $tool->execute(
        ['patient_id' => 42],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'patient_id' => 42,
        'diagnoses' => [
            [
                'case_id' => 7,
                'title' => 'Left knee ACL',
                'diagnose' => 'ACL tear grade II',
                'status' => 'active',
            ],
        ],
    ]);
});

it('returns not_found_or_forbidden for getDiagnosis when case is not owned', function (): void {
    $user = clinicalToolsPhysio();
    $this->actingAs($user);

    $patient = clinicalPatientStub(42, (int) $user->id);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')->once()->andReturn($patient);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->andReturn(new Collection([clinicalInjuryStub(7)]));

    $tool = new GetDiagnosisTool(
        new ResolveOwnedPatient($patientService),
        $injuryService,
    );

    $result = $tool->execute(
        ['patient_id' => 42, 'case_id' => 999],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});

it('lists sessions for an owned patient case', function (): void {
    $user = clinicalToolsPhysio();
    $this->actingAs($user);

    $patient = clinicalPatientStub(42, (int) $user->id);
    $case = clinicalInjuryStub(7);

    $session = new WorkoutSession([
        'pain_level_before' => 6,
        'pain_level_after' => 4,
        'session_date' => Carbon::parse('2026-07-28'),
    ]);
    $session->id = 55;

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')->once()->andReturn($patient);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->andReturn(new Collection([$case]));

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldReceive('listForCase')
        ->once()
        ->with(7)
        ->andReturn(new Collection([$session]));

    $tool = new GetPatientSessionsTool(
        new ResolveOwnedPatient($patientService),
        $injuryService,
        $sessionService,
    );

    $result = $tool->execute(
        ['patient_id' => 42, 'case_id' => 7, 'limit' => 10],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'case_id' => 7,
        'sessions' => [
            [
                'id' => 55,
                'date' => '2026-07-28',
                'pain_level_before' => 6,
                'pain_level_after' => 4,
            ],
        ],
    ]);
});

it('returns not_found_or_forbidden for getPatientSessions when case is foreign', function (): void {
    $user = clinicalToolsPhysio();
    $this->actingAs($user);

    $patient = clinicalPatientStub(42, (int) $user->id);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')->once()->andReturn($patient);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->andReturn(new Collection([clinicalInjuryStub(7)]));

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldNotReceive('listForCase');

    $tool = new GetPatientSessionsTool(
        new ResolveOwnedPatient($patientService),
        $injuryService,
        $sessionService,
    );

    $result = $tool->execute(
        ['patient_id' => 42, 'case_id' => 999],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});

it('returns last session nested payload for owned patient', function (): void {
    $user = clinicalToolsPhysio();
    $this->actingAs($user);

    $patient = clinicalPatientStub(42, (int) $user->id);
    $case = clinicalInjuryStub(7);

    $session = new WorkoutSession([
        'pain_level_before' => 6,
        'pain_level_after' => 4,
        'progression_evaluation' => 'Improved ROM',
        'notes' => 'Tolerated well',
        'session_date' => Carbon::parse('2026-07-28'),
    ]);
    $session->id = 55;

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')->once()->andReturn($patient);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->andReturn(new Collection([$case]));

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldReceive('listForCase')
        ->once()
        ->with(7)
        ->andReturn(new Collection([$session]));

    $exerciseService = Mockery::mock(ISessionExerciseService::class);
    $exerciseService->shouldReceive('listForSession')
        ->once()
        ->with(55)
        ->andReturn(new Collection(array_fill(0, 4, new stdClass)));

    $tool = new GetLastSessionTool(
        new ResolveOwnedPatient($patientService),
        new GetLastSessionForCaseAction($injuryService, $sessionService, $exerciseService),
    );

    $result = $tool->execute(
        ['patient_id' => 42, 'case_id' => 7],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result['session'])->toMatchArray([
        'session_id' => 55,
        'case_id' => 7,
        'date' => '2026-07-28',
        'exercises_count' => 4,
    ]);
});

it('returns session null when authorized but no sessions exist', function (): void {
    $user = clinicalToolsPhysio();
    $this->actingAs($user);

    $patient = clinicalPatientStub(42, (int) $user->id);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')->once()->andReturn($patient);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->andReturn(new Collection([clinicalInjuryStub(7)]));

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldReceive('listForCase')
        ->once()
        ->andReturn(new Collection);

    $exerciseService = Mockery::mock(ISessionExerciseService::class);
    $exerciseService->shouldNotReceive('listForSession');

    $tool = new GetLastSessionTool(
        new ResolveOwnedPatient($patientService),
        new GetLastSessionForCaseAction($injuryService, $sessionService, $exerciseService),
    );

    $result = $tool->execute(
        ['patient_id' => 42],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['session' => null]);
});

it('returns treatment plan fields for an owned case', function (): void {
    $user = clinicalToolsPhysio();
    $this->actingAs($user);

    $patient = clinicalPatientStub(42, (int) $user->id);
    $case = clinicalInjuryStub(7);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')->once()->andReturn($patient);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->andReturn(new Collection([$case]));

    $tool = new GetTreatmentPlanTool(
        new ResolveOwnedPatient($patientService),
        $injuryService,
    );

    $result = $tool->execute(
        ['patient_id' => 42, 'case_id' => 7],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'case_id' => 7,
        'title' => 'Left knee ACL',
        'notes' => 'Focus on quad control.',
        'cause' => 'Sports injury',
        'body_area' => 'knee',
        'severity' => 'moderate',
        'status' => 'active',
    ]);
});

it('returns not_found_or_forbidden for getTreatmentPlan when case is foreign', function (): void {
    $user = clinicalToolsPhysio();
    $this->actingAs($user);

    $patient = clinicalPatientStub(42, (int) $user->id);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')->once()->andReturn($patient);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->andReturn(new Collection([clinicalInjuryStub(7)]));

    $tool = new GetTreatmentPlanTool(
        new ResolveOwnedPatient($patientService),
        $injuryService,
    );

    $result = $tool->execute(
        ['patient_id' => 42, 'case_id' => 999],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});
