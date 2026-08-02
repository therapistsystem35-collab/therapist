<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Actions\GetPatientSummaryAction;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Tools\Patients\GetPatientSummaryTool;
use App\Domains\AiAssistant\Tools\Patients\GetPatientTool;
use App\Domains\AiAssistant\Tools\Patients\SearchPatientsTool;
use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

function patientToolsPhysio(): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $user->refresh();

    return $user;
}

function patientToolsOwnedPatient(User $therapist, string $fileNo = 'PT-1042'): Patient
{
    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->id,
        'file_no' => $fileNo,
    ]);

    $patient->user->update([
        'first_name' => 'Ahmed',
        'middle_name' => null,
        'last_name' => 'Hassan',
        'phone' => '+96171111111',
        'email' => 'ahmed@example.com',
        'date_of_birth' => '1990-01-15',
    ]);

    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->id,
        'title' => 'Left knee ACL',
        'status' => 'active',
    ]);

    return $patient->fresh(['user']);
}

it('searches patients for the authenticated therapist', function (): void {
    $user = patientToolsPhysio();
    $this->actingAs($user);

    $patient = patientToolsOwnedPatient($user);

    $repo = Mockery::mock(IPatientRepository::class);
    $repo->shouldReceive('searchForTherapist')
        ->once()
        ->with((int) $user->id, 'Ahmed', 10)
        ->andReturn(new Collection([$patient]));

    $tool = new SearchPatientsTool($repo, new ResolveOwnedPatient(Mockery::mock(IPatientService::class)));
    $result = $tool->execute(
        ['query' => 'Ahmed', 'limit' => 10],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'patients' => [
            [
                'id' => (int) $patient->id,
                'name' => 'Ahmed Hassan',
                'file_no' => 'PT-1042',
                'status' => 'active',
            ],
        ],
    ]);
});

it('browses the caseload when search query is empty or all', function (): void {
    $user = patientToolsPhysio();
    $this->actingAs($user);

    $patient = patientToolsOwnedPatient($user);

    $repo = Mockery::mock(IPatientRepository::class);
    $repo->shouldReceive('listOwnedForPicker')
        ->once()
        ->with((int) $user->id, 10)
        ->andReturn(new Collection([$patient]));
    $repo->shouldNotReceive('searchForTherapist');

    $tool = new SearchPatientsTool($repo, new ResolveOwnedPatient(Mockery::mock(IPatientService::class)));
    $result = $tool->execute(
        ['query' => 'all', 'limit' => 10],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result['patients'])->toHaveCount(1)
        ->and($result['patients'][0]['name'])->toBe('Ahmed Hassan');
});

it('resolves file numbers via searchPatients', function (): void {
    $user = patientToolsPhysio();
    $this->actingAs($user);

    $patient = patientToolsOwnedPatient($user, 'P-0001');

    $repo = Mockery::mock(IPatientRepository::class);
    $repo->shouldReceive('searchForTherapist')
        ->once()
        ->with((int) $user->id, 'P-0001', 10)
        ->andReturn(new Collection);

    $tool = new SearchPatientsTool($repo, new ResolveOwnedPatient(Mockery::mock(IPatientService::class)));
    $result = $tool->execute(
        ['query' => 'P-0001'],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result['patients'])->toHaveCount(1)
        ->and($result['patients'][0]['file_no'])->toBe('P-0001')
        ->and($result['patients'][0]['name'])->toBe('Ahmed Hassan');
});

it('returns not_found_or_forbidden for searchPatients when caller is not the therapist', function (): void {
    $user = patientToolsPhysio();
    $this->actingAs($user);

    $repo = Mockery::mock(IPatientRepository::class);
    $repo->shouldNotReceive('searchForTherapist');

    $tool = new SearchPatientsTool($repo, new ResolveOwnedPatient(Mockery::mock(IPatientService::class)));
    $result = $tool->execute(
        ['query' => 'Ahmed'],
        new ToolExecutionContext(therapistId: (int) $user->id + 99),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});

it('gets an owned patient by id', function (): void {
    $user = patientToolsPhysio();
    $this->actingAs($user);

    $patient = patientToolsOwnedPatient($user);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')
        ->once()
        ->with((int) $patient->id, (int) $user->id)
        ->andReturn($patient);

    $tool = new GetPatientTool(new ResolveOwnedPatient($patientService));
    $result = $tool->execute(
        ['patient_id' => (int) $patient->id],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toMatchArray([
        'id' => (int) $patient->id,
        'file_no' => 'PT-1042',
        'name' => 'Ahmed Hassan',
        'phone' => '+96171111111',
        'email' => 'ahmed@example.com',
        'date_of_birth' => '15 Jan 1990',
        'status' => 'Active',
    ]);
});

it('returns not_found_or_forbidden for getPatient when patient is not owned', function (): void {
    $user = patientToolsPhysio();
    $this->actingAs($user);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')
        ->once()
        ->with(99, (int) $user->id)
        ->andReturn(null);

    $tool = new GetPatientTool(new ResolveOwnedPatient($patientService));
    $result = $tool->execute(
        ['patient_id' => 99],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});

it('returns a patient summary for an owned patient', function (): void {
    $user = patientToolsPhysio();
    $this->actingAs($user);

    $patient = patientToolsOwnedPatient($user);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')
        ->once()
        ->with((int) $patient->id, (int) $user->id)
        ->andReturn($patient);

    $case = new Injury(['title' => 'Left knee ACL', 'status' => 'active']);
    $case->id = 7;

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldReceive('listForPatient')
        ->once()
        ->with((int) $patient->user_id, (int) $user->id)
        ->andReturn(new EloquentCollection([$case]));

    $appointmentRepo = Mockery::mock(IAppointmentRepository::class);
    $appointmentRepo->shouldReceive('getForRange')
        ->once()
        ->andReturn(new EloquentCollection);

    $sessionService = Mockery::mock(ISessionService::class);
    $sessionService->shouldReceive('listForCase')
        ->once()
        ->with(7)
        ->andReturn(new EloquentCollection);

    $tool = new GetPatientSummaryTool(
        new ResolveOwnedPatient($patientService),
        new GetPatientSummaryAction($injuryService, $appointmentRepo, $sessionService),
    );

    $result = $tool->execute(
        ['patient_id' => (int) $patient->id],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe([
        'patient_id' => (int) $patient->id,
        'name' => 'Ahmed Hassan',
        'case_count' => 1,
        'active_case_titles' => ['Left knee ACL'],
        'next_appointment' => null,
        'last_session_date' => null,
    ]);
});

it('returns not_found_or_forbidden for getPatientSummary when patient is not owned', function (): void {
    $user = patientToolsPhysio();
    $this->actingAs($user);

    $patientService = Mockery::mock(IPatientService::class);
    $patientService->shouldReceive('findForTherapist')
        ->once()
        ->andReturn(null);

    $injuryService = Mockery::mock(IInjuryService::class);
    $injuryService->shouldNotReceive('listForPatient');

    $tool = new GetPatientSummaryTool(
        new ResolveOwnedPatient($patientService),
        new GetPatientSummaryAction(
            $injuryService,
            Mockery::mock(IAppointmentRepository::class),
            Mockery::mock(ISessionService::class),
        ),
    );

    $result = $tool->execute(
        ['patient_id' => 99],
        new ToolExecutionContext(therapistId: (int) $user->id),
    );

    expect($result)->toBe(['error' => 'not_found_or_forbidden']);
});
