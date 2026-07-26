<?php

declare(strict_types=1);

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\Exceptions\InvalidExerciseDataException;
use App\Domains\Injuries\Actions\CreateCaseAction;
use App\Domains\Injuries\Actions\UpdateCaseAction;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\DTO\UpdatePhysicalAssessmentData;
use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Exceptions\InvalidPhysicalAssessmentException;
use App\Domains\Injuries\Interface\Services\IPhysicalAssessmentService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Requests\StoreCaseRequest;
use App\Domains\Injuries\Requests\UpdateCaseRequest;
use App\Domains\Sessions\Actions\AddExerciseToSessionAction;
use App\Domains\Sessions\Actions\CreateSessionAction;
use App\Domains\Sessions\DTO\AddExerciseToSessionData;
use App\Domains\Sessions\DTO\CreateSessionData;
use App\Domains\Sessions\Exceptions\InvalidSessionExerciseException;
use App\Domains\Sessions\Exceptions\InvalidSessionStateException;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Exercises\Models\Exercise;
use App\Filament\Admin\Pages\Exercises as AdminExercises;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

describe('Batch 2 — Case validation', function (): void {
    it('rejects a future injury date in StoreCaseRequest', function (): void {
        $validator = Validator::make([
            'caseForm' => [
                'title' => 'Future case',
                'body_area' => 'Knee',
                'injury_date' => now()->addDay()->format('Y-m-d'),
            ],
        ], StoreCaseRequest::rules());

        expect($validator->fails())->toBeTrue()
            ->and($validator->errors()->has('caseForm.injury_date'))->toBeTrue();
    });

    it('rejects end_date before injury_date in UpdateCaseRequest', function (): void {
        $validator = Validator::make([
            'caseForm' => [
                'title' => 'Case',
                'body_area' => 'Knee',
                'injury_date' => '2026-06-01',
                'status' => 'closed',
                'end_date' => '2026-05-01',
            ],
        ], UpdateCaseRequest::rules());

        expect($validator->fails())->toBeTrue()
            ->and($validator->errors()->has('caseForm.end_date'))->toBeTrue();
    });

    it('requires end_date when status is closed and prohibits it otherwise', function (): void {
        $closedMissingEnd = Validator::make([
            'caseForm' => [
                'title' => 'Case',
                'body_area' => 'Knee',
                'injury_date' => '2026-06-01',
                'status' => 'closed',
                'end_date' => null,
            ],
        ], UpdateCaseRequest::rules());

        $activeWithEnd = Validator::make([
            'caseForm' => [
                'title' => 'Case',
                'body_area' => 'Knee',
                'injury_date' => '2026-06-01',
                'status' => 'active',
                'end_date' => '2026-06-10',
            ],
        ], UpdateCaseRequest::rules());

        expect($closedMissingEnd->fails())->toBeTrue()
            ->and($activeWithEnd->fails())->toBeTrue();
    });

    it('normalizes mixed-case severity to lowercase on create', function (): void {
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $this->actingAs($therapist->user);

        $case = app(CreateCaseAction::class)->execute(new CreateCaseData(
            patientUserId: (int) $patient->user_id,
            therapistUserId: (int) $therapist->user_id,
            title: 'Shoulder case',
            diagnose: null,
            injuryType: null,
            bodyArea: 'Shoulder',
            severity: 'Moderate',
            cause: null,
            injuryDate: now()->subDay()->format('Y-m-d'),
            notes: null,
        ));

        expect($case->severity)->toBe('moderate');
    });

    it('rejects invalid severity via InjuryService guard', function (): void {
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $this->actingAs($therapist->user);

        expect(fn () => app(CreateCaseAction::class)->execute(new CreateCaseData(
            patientUserId: (int) $patient->user_id,
            therapistUserId: (int) $therapist->user_id,
            title: 'Case',
            diagnose: null,
            injuryType: null,
            bodyArea: 'Knee',
            severity: 'critical',
            cause: null,
            injuryDate: now()->subDay()->format('Y-m-d'),
            notes: null,
        )))->toThrow(InvalidCaseStateException::class);
    });

    it('preserves report_generated_at when reopening a closed case', function (): void {
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $this->actingAs($therapist->user);

        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'injury_date' => now()->subMonth(),
            'report_generated_at' => now()->subDay(),
        ]);

        $generatedAt = $case->report_generated_at?->toISOString();

        app(UpdateCaseAction::class)->execute($case, new UpdateCaseData(
            title: $case->title,
            diagnose: $case->diagnose,
            injuryType: $case->injury_type,
            bodyArea: $case->body_area,
            severity: $case->severity,
            cause: $case->cause,
            injuryDate: $case->injury_date?->format('Y-m-d'),
            notes: $case->notes,
            status: 'active',
            endDate: null,
        ));

        expect($case->fresh()->report_generated_at?->toISOString())->toBe($generatedAt)
            ->and($case->fresh()->status)->toBe('active')
            ->and($case->fresh()->hasReport())->toBeTrue();
    });
});

describe('Batch 2 — Session validation', function (): void {
    it('rejects a session date before the case start date via CreateSessionAction', function (): void {
        $case = Injury::factory()->create([
            'injury_date' => '2026-06-01',
            'end_date' => null,
            'status' => 'active',
        ]);

        expect(fn () => app(CreateSessionAction::class)->execute(new CreateSessionData(
            injuryId: (int) $case->id,
            therapistId: (int) $case->therapist_id,
            sessionDate: '2026-05-01',
            durationMinutes: 45,
            painLevelBefore: null,
            painLevelAfter: null,
            progressionEvaluation: null,
            notes: null,
        )))->toThrow(InvalidSessionStateException::class);
    });

    it('rejects session creation on a closed case via CreateSessionAction', function (): void {
        $case = Injury::factory()->closed()->create([
            'injury_date' => now()->subMonth(),
        ]);

        expect(fn () => app(CreateSessionAction::class)->execute(new CreateSessionData(
            injuryId: (int) $case->id,
            therapistId: (int) $case->therapist_id,
            sessionDate: now()->format('Y-m-d'),
            durationMinutes: 30,
            painLevelBefore: null,
            painLevelAfter: null,
            progressionEvaluation: null,
            notes: null,
        )))->toThrow(InvalidSessionStateException::class);
    });

    it('rejects out-of-range pain levels via SessionService', function (): void {
        $case = Injury::factory()->create([
            'injury_date' => now()->subWeek(),
            'status' => 'active',
        ]);

        expect(fn () => app(CreateSessionAction::class)->execute(new CreateSessionData(
            injuryId: (int) $case->id,
            therapistId: (int) $case->therapist_id,
            sessionDate: now()->format('Y-m-d'),
            durationMinutes: 30,
            painLevelBefore: 99,
            painLevelAfter: null,
            progressionEvaluation: null,
            notes: null,
        )))->toThrow(InvalidSessionStateException::class);
    });
});

describe('Batch 2 — Session exercise validation', function (): void {
    it('allows session exercises with no sets, reps, or duration', function (): void {
        $session = WorkoutSession::factory()->create();
        $exercise = \App\Domains\Exercises\Models\Exercise::query()->create([
            'name' => 'Squat',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'quadriceps',
            'body_area' => 'Knee',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);

        $row = app(AddExerciseToSessionAction::class)->execute(new AddExerciseToSessionData(
            sessionId: (int) $session->id,
            exerciseId: (int) $exercise->id,
            sets: null,
            reps: null,
            weight: null,
            durationSeconds: null,
            equipment: null,
            notes: null,
        ));

        expect($row)->toBeInstanceOf(SessionExercise::class)
            ->and($row->sets)->toBeNull()
            ->and($row->reps)->toBeNull()
            ->and($row->duration_seconds)->toBeNull();
    });

    it('rejects duplicate exercises on the same session via service guard', function (): void {
        $session = WorkoutSession::factory()->create();
        $exercise = \App\Domains\Exercises\Models\Exercise::query()->create([
            'name' => 'Lunge',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'quadriceps',
            'body_area' => 'Knee',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => true,
        ]);

        SessionExercise::query()->create([
            'session_id' => $session->id,
            'exercise_id' => $exercise->id,
            'sets' => 3,
            'reps' => 10,
        ]);

        expect(fn () => app(AddExerciseToSessionAction::class)->execute(new AddExerciseToSessionData(
            sessionId: (int) $session->id,
            exerciseId: (int) $exercise->id,
            sets: 2,
            reps: 8,
            weight: null,
            durationSeconds: null,
            equipment: null,
            notes: null,
        )))->toThrow(InvalidSessionExerciseException::class);
    });
});

describe('Batch 2 — Physical assessment validation', function (): void {
    it('rejects ROM values above 360 degrees via PhysicalAssessmentService', function (): void {
        $therapist = makeTherapistProfile();
        $patient = makePatient((int) $therapist->user_id);
        $case = Injury::factory()->forPatient($patient)->create([
            'injury_date' => now()->subMonth(),
        ]);
        $assessment = \App\Domains\Injuries\Models\InjuryPhysicalAssessment::factory()->create([
            'injury_id' => $case->id,
        ]);

        $this->actingAs($therapist->user);

        expect(fn () => app(IPhysicalAssessmentService::class)->save(
            new UpdatePhysicalAssessmentData(
                injuryId: (int) $case->id,
                inspection: null,
                palpation: null,
                romData: ['knee' => ['left' => 400, 'right' => null]],
                strengthData: null,
                painLevel: null,
                medicationsForProblem: null,
                functionalLimitations: null,
                sensoryMotorReflexes: null,
                ergoGait: null,
            ),
            therapistUserId: (int) $therapist->user_id,
            patientUserId: (int) $patient->user_id,
        ))->toThrow(InvalidPhysicalAssessmentException::class);
    });
});

describe('Batch 2 — Exercise validation', function (): void {
    it('rejects admin exercise create with an invalid difficulety_klevel value', function (): void {
        $admin = \App\Domains\Users\Models\User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(AdminExercises::class)
            ->set('createData', adminExerciseFormPayload([
                'name' => 'Invalid Difficulty Row',
                'difficulety_klevel' => 'Ultra Hard',
            ]))
            ->call('createExercise');

        expect(Exercise::query()->where('name', 'Invalid Difficulty Row')->exists())->toBeFalse();
    });

    it('rejects direct exercise create with blank name via domain guard', function (): void {
        expect(fn () => app(CreateExerciseAction::class)->execute(new CreateExerciseData(
            name: '   ',
            desc: null,
            instructions: null,
            targetMuscle: 'quadriceps',
            bodyArea: 'Knee',
            difficultyLevel: 'beginner',
            equipmentNeeded: null,
            userId: null,
            isActive: true,
            isDefault: true,
        )))->toThrow(InvalidExerciseDataException::class);
    });
});
