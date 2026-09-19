<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Support\PortalCaseDetailLimits;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('caps portal case sessions and omits encrypted bulk text plus exercise documents', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);
    $case = Injury::factory()->forPatient($patient)->create();

    $limit = PortalCaseDetailLimits::MAX_SESSIONS;
    $total = $limit + 5;

    WorkoutSession::factory()
        ->count($total)
        ->sequence(fn ($sequence): array => [
            'injury_id' => $case->id,
            'therapist_id' => $therapist->id,
            'session_date' => now()->subDays($total - $sequence->index)->toDateString(),
            'notes' => 'Secret notes',
            'feedback' => 'Secret feedback',
            'treatment' => 'Secret treatment',
            'progression_evaluation' => 'Improving',
        ])
        ->create();

    $newest = WorkoutSession::query()
        ->where('injury_id', $case->id)
        ->orderByDesc('session_date')
        ->orderByDesc('id')
        ->firstOrFail();

    $exercise = Exercise::query()->create([
        'user_id' => $therapist->id,
        'name' => 'Portal Cap Exercise',
        'desc' => null,
        'instructions' => null,
        'video_url' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);

    SessionExercise::query()->create([
        'session_id' => $newest->id,
        'exercise_id' => $exercise->id,
        'sets' => 1,
        'reps' => 8,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => null,
    ]);

    ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'file_path' => 'exercises/'.$therapist->id.'/'.$exercise->id.'/cap.pdf',
        'file_name' => 'cap.pdf',
        'file_type' => 'pdf',
        'file_size' => 10,
        'formatted_file_size' => '10 B',
        'file_hash' => hash('sha256', 'cap'),
        'category' => 'pdf',
        'uploaded_by' => $therapist->id,
    ]);

    $injury = app(PatientPortalRepository::class)->findInjuryForPortalCaseDetail((int) $case->id);
    $listed = $injury->workoutSessions;
    $listedNewest = $listed->firstWhere('id', $newest->id);

    expect((int) $injury->workout_sessions_count)->toBe($total)
        ->and($listed)->toHaveCount($limit)
        ->and((int) $listed->first()->case_ordinal)->toBe($total)
        ->and($listedNewest)->not->toBeNull()
        ->and($listedNewest->getAttributes())->not->toHaveKey('notes')
        ->and($listedNewest->getAttributes())->not->toHaveKey('feedback')
        ->and($listedNewest->getAttributes())->not->toHaveKey('treatment')
        ->and($listedNewest->sessionExercises->first()?->exercise?->relationLoaded('documents'))->toBeFalse();

    $modalSession = app(PatientPortalRepository::class)
        ->findSessionForPortalExercisesModal((int) $newest->id, (int) $case->id);

    expect($modalSession)->not->toBeNull()
        ->and($modalSession->notes)->toBe('Secret notes')
        ->and($modalSession->sessionExercises->first()?->exercise?->relationLoaded('documents'))->toBeTrue()
        ->and($modalSession->sessionExercises->first()?->exercise?->documents)->toHaveCount(1);
});

it('loads therapist detail cases with session aggregates only', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);
    $case = Injury::factory()->forPatient($patient)->create();

    WorkoutSession::factory()->count(3)->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
        'session_date' => '2026-08-01',
        'notes' => 'Should not hydrate on therapist detail',
    ]);

    $loaded = app(PatientPortalRepository::class)->findPatientForTherapistDetail((int) $patient->id);
    $injury = $loaded->injuries->firstWhere('id', $case->id);

    expect($injury)->not->toBeNull()
        ->and((int) $injury->workout_sessions_count)->toBe(3)
        ->and($injury->workout_sessions_max_session_date)->not->toBeNull()
        ->and($injury->relationLoaded('workoutSessions'))->toBeFalse();
});
