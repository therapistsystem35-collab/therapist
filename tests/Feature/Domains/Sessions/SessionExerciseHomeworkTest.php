<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Enums\ExerciseProgramScope;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Repositories\ExerciseProgramRepository;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
 * Homework vs in clinic on an exercise assigned to a session: the therapist marks it, the patient portal shows
 * homework only, and the exercise program PDF prints homework, in clinic or both.
 */

/**
 * @return array{therapist: User, patientUser: User, patient: Patient, case: Injury, session: WorkoutSession}
 */
function homeworkContext(): array
{
    $therapist = User::factory()->therapist()->create(['phone' => '+9617'.random_int(1000000, 9999999)]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['is_active' => true, 'phone' => '+96170'.random_int(100000, 999999)]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved,
    ]);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
        'session_date' => '2026-12-20',
    ]);

    return compact('therapist', 'patientUser', 'patient', 'case', 'session');
}

function homeworkExercise(User $therapist, string $name): Exercise
{
    return Exercise::query()->create([
        'user_id' => $therapist->id,
        'name' => $name,
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'glutes',
        'body_area' => 'lower_back',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);
}

function homeworkAssign(WorkoutSession $session, Exercise $exercise, bool $homework): SessionExercise
{
    return SessionExercise::factory()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
        'is_homework' => $homework,
    ]);
}

function homeworkSessionUrl(Patient $patient, Injury $case, WorkoutSession $session): string
{
    return '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id))
        .'/cases/'.rawurlencode(EncryptedId::encode((int) $case->id))
        .'/sessions/'.rawurlencode(EncryptedId::encode((int) $session->id));
}

function homeworkPatientCaseUrl(Injury $case): string
{
    return '/api/patient/cases/'.rawurlencode(EncryptedId::encode((int) $case->id));
}

/** @return list<array{kind: string, template: string, locale: string, props: array<string, mixed>}> */
function homeworkRendered(string $template): array
{
    return array_values(array_filter(
        app(IRenderer::class)->rendered(),
        static fn (array $render): bool => $render['template'] === $template,
    ));
}

describe('existing rows', function (): void {
    it('treats a row saved without the flag as homework, so nothing disappears from the portal', function (): void {
        ['therapist' => $therapist, 'session' => $session] = homeworkContext();
        $exercise = homeworkExercise($therapist, 'Old exercise');

        // As rows written before the column existed: no is_homework given.
        $id = DB::table('session_exercise')->insertGetId([
            'session_id' => $session->id,
            'exercise_id' => $exercise->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        expect(SessionExercise::query()->findOrFail($id)->is_homework)->toBeTrue();
    });
});

describe('therapist assigns an exercise', function (): void {
    it('adds it as homework unless told otherwise, and as in clinic when switched off', function (): void {
        ['therapist' => $therapist, 'patient' => $patient, 'case' => $case, 'session' => $session] = homeworkContext();
        $url = homeworkSessionUrl($patient, $case, $session).'/exercises';

        $this->actingAs($therapist)
            ->postJson($url, ['exercise_id' => EncryptedId::encode((int) homeworkExercise($therapist, 'Squat')->id), 'sets' => 3])
            ->assertCreated();
        $this->postJson($url, ['exercise_id' => EncryptedId::encode((int) homeworkExercise($therapist, 'Hot pack')->id), 'is_homework' => false])
            ->assertCreated();

        $rows = SessionExercise::query()->where('session_id', $session->id)->with('exercise')->get()->keyBy(fn (SessionExercise $row): string => $row->exercise->name);
        expect($rows['Squat']->is_homework)->toBeTrue()
            ->and($rows['Hot pack']->is_homework)->toBeFalse();
    });

    it('rejects a homework value that is not true or false', function (): void {
        ['therapist' => $therapist, 'patient' => $patient, 'case' => $case, 'session' => $session] = homeworkContext();

        $this->actingAs($therapist)
            ->postJson(homeworkSessionUrl($patient, $case, $session).'/exercises', [
                'exercise_id' => EncryptedId::encode((int) homeworkExercise($therapist, 'Squat')->id),
                'is_homework' => 'sometimes',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_homework');
    });

    it('changes the flag on update, and keeps it when the update does not send it', function (): void {
        ['therapist' => $therapist, 'patient' => $patient, 'case' => $case, 'session' => $session] = homeworkContext();
        $row = homeworkAssign($session, homeworkExercise($therapist, 'Squat'), true);
        $url = homeworkSessionUrl($patient, $case, $session).'/exercises/'.rawurlencode(EncryptedId::encode((int) $row->id));

        $this->actingAs($therapist)->putJson($url, ['sets' => 4, 'is_homework' => false])->assertOk();
        expect($row->fresh()->is_homework)->toBeFalse();

        $this->putJson($url, ['sets' => 5])->assertOk();
        expect($row->fresh()->is_homework)->toBeFalse()
            ->and($row->fresh()->sets)->toBe(5);

        $this->putJson($url, ['sets' => 5, 'is_homework' => true])->assertOk();
        expect($row->fresh()->is_homework)->toBeTrue();
    });

    it('shows the flag and whether a dose is set on the session panel', function (): void {
        ['therapist' => $therapist, 'patient' => $patient, 'case' => $case, 'session' => $session] = homeworkContext();
        homeworkAssign($session, homeworkExercise($therapist, 'Squat'), true);
        SessionExercise::factory()->create([
            'session_id' => $session->id,
            'exercise_id' => homeworkExercise($therapist, 'Hot pack')->id,
            'is_homework' => false,
            'sets' => null,
            'reps' => null,
            'weight' => null,
            'duration_seconds' => null,
        ]);

        $exercises = collect($this->actingAs($therapist)->getJson(homeworkSessionUrl($patient, $case, $session))->assertOk()->json('data.exercises'))
            ->keyBy('name');

        expect($exercises['Squat']['is_homework'])->toBeTrue()
            ->and($exercises['Squat']['has_dose'])->toBeTrue()
            ->and($exercises['Hot pack']['is_homework'])->toBeFalse()
            ->and($exercises['Hot pack']['has_dose'])->toBeFalse();
    });
});

describe('patient portal shows homework only', function (): void {
    it('lists homework on the case page and in the exercises popup, never the in-clinic exercises', function (): void {
        ['therapist' => $therapist, 'patientUser' => $patientUser, 'case' => $case, 'session' => $session] = homeworkContext();
        homeworkAssign($session, homeworkExercise($therapist, 'Wall squat'), true);
        homeworkAssign($session, homeworkExercise($therapist, 'Ultrasound'), false);

        $this->actingAs($patientUser)
            ->getJson(homeworkPatientCaseUrl($case))
            ->assertOk()
            ->assertJsonPath('data.sessions.0.exercises', ['Wall squat']);

        $popup = $this->getJson(homeworkPatientCaseUrl($case).'/sessions/'.rawurlencode(EncryptedId::encode((int) $session->id)).'/exercises')
            ->assertOk()
            ->json('data.exercises');
        expect(array_column($popup, 'name'))->toBe(['Wall squat']);
    });

    it('points the home page at the latest session with homework, skipping one with in-clinic exercises only', function (): void {
        ['therapist' => $therapist, 'patientUser' => $patientUser, 'case' => $case, 'session' => $session] = homeworkContext();
        homeworkAssign($session, homeworkExercise($therapist, 'Wall squat'), true);
        $later = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $therapist->id, 'session_date' => '2026-12-24']);
        homeworkAssign($later, homeworkExercise($therapist, 'Ultrasound'), false);

        $latest = $this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk()->json('data.relationships.0.latest');

        expect(EncryptedId::decode($latest['sessionId']))->toBe((int) $session->id);
    });

    it('has no latest exercises on the home page when every exercise is in clinic', function (): void {
        ['therapist' => $therapist, 'patientUser' => $patientUser, 'session' => $session] = homeworkContext();
        homeworkAssign($session, homeworkExercise($therapist, 'Ultrasound'), false);

        $this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk()->assertJsonPath('data.relationships.0.latest', null);
    });

    it('refuses the attachment of an in-clinic exercise and serves the homework one', function (): void {
        Storage::fake(PatientDocumentStorage::DISK);
        ['therapist' => $therapist, 'patientUser' => $patientUser, 'case' => $case, 'session' => $session] = homeworkContext();
        $document = function (Exercise $exercise) use ($therapist): ExerciseDocument {
            $path = 'exercises/'.$therapist->id.'/'.$exercise->id.'/note.pdf';
            Storage::disk(PatientDocumentStorage::DISK)->put($path, 'pdf-bytes');

            return ExerciseDocument::query()->create([
                'exercise_id' => $exercise->id,
                'file_path' => $path,
                'file_name' => 'note.pdf',
                'file_type' => 'pdf',
                'file_size' => 9,
                'formatted_file_size' => '9 B',
                'file_hash' => hash('sha256', 'pdf-bytes'),
                'category' => 'pdf',
                'uploaded_by' => $therapist->id,
            ]);
        };
        $homework = homeworkExercise($therapist, 'Wall squat');
        $clinic = homeworkExercise($therapist, 'Ultrasound');
        homeworkAssign($session, $homework, true);
        homeworkAssign($session, $clinic, false);
        $url = fn (ExerciseDocument $doc): string => homeworkPatientCaseUrl($case).'/documents/'.rawurlencode(EncryptedId::encode((int) $doc->id)).'/url';

        $this->actingAs($patientUser)->postJson($url($document($homework)), ['download' => true])->assertOk();
        $this->postJson($url($document($clinic)), ['download' => true])->assertNotFound();
    });

    it('prints homework only in the session and case reports', function (): void {
        ['therapist' => $therapist, 'case' => $case, 'session' => $session] = homeworkContext();
        homeworkAssign($session, homeworkExercise($therapist, 'Wall squat'), true);
        homeworkAssign($session, homeworkExercise($therapist, 'Ultrasound'), false);

        app(RenderPatientSessionReportAction::class)->execute($session->fresh());
        app(RenderPatientCaseReportAction::class)->execute($case->fresh());

        $sessionReport = homeworkRendered('patient-session-report');
        $caseReport = homeworkRendered('patient-case-report');
        expect($sessionReport)->toHaveCount(1)
            ->and(array_column($sessionReport[0]['props']['exercises'], 'name'))->toBe(['Wall squat'])
            ->and($caseReport)->toHaveCount(1)
            ->and(json_encode($caseReport[0]['props']))->toContain('Wall squat')->not->toContain('Ultrasound');
    });
});

describe('exercise program PDF scope', function (): void {
    it('picks homework, in clinic or every assignment', function (): void {
        ['therapist' => $therapist, 'session' => $session] = homeworkContext();
        homeworkAssign($session, homeworkExercise($therapist, 'Wall squat'), true);
        homeworkAssign($session, homeworkExercise($therapist, 'Ultrasound'), false);
        $names = fn (ExerciseProgramScope $scope): array => app(ExerciseProgramRepository::class)
            ->assignmentsForSession((int) $session->id, $scope)
            ->map(fn (SessionExercise $row): string => $row->exercise->name)
            ->all();

        expect($names(ExerciseProgramScope::Homework))->toBe(['Wall squat'])
            ->and($names(ExerciseProgramScope::Clinic))->toBe(['Ultrasound'])
            ->and($names(ExerciseProgramScope::All))->toBe(['Wall squat', 'Ultrasound']);
    });

    it('prints everything for an export queued before the scope existed or with an unknown one', function (): void {
        expect(ExerciseProgramScope::fromPayload(null))->toBe(ExerciseProgramScope::All)
            ->and(ExerciseProgramScope::fromPayload('nonsense'))->toBe(ExerciseProgramScope::All)
            ->and(ExerciseProgramScope::fromPayload('clinic'))->toBe(ExerciseProgramScope::Clinic);
    });

    it('queues the chosen scope, refuses an unknown one, and refuses a choice with nothing in it', function (): void {
        Queue::fake();
        ['therapist' => $therapist, 'patient' => $patient, 'case' => $case, 'session' => $session] = homeworkContext();
        homeworkAssign($session, homeworkExercise($therapist, 'Wall squat'), true);
        $body = [
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
            'session_id' => EncryptedId::encode((int) $session->id),
        ];

        $this->actingAs($therapist)
            ->postJson('/physio-dashboard/exports/exercise-program', [...$body, 'scope' => 'everything'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scope');
        $this->postJson('/physio-dashboard/exports/exercise-program', [...$body, 'scope' => 'clinic'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['scope' => 'This session has no in-clinic exercises.']);
        expect(PhysioExportRequest::query()->count())->toBe(0);

        $this->postJson('/physio-dashboard/exports/exercise-program', [...$body, 'scope' => 'homework'])
            ->assertOk()
            ->assertJsonPath('status', 'queued');

        expect(PhysioExportRequest::query()->where('therapist_id', $therapist->id)->sole()->payload['scope'])->toBe('homework');
    });
});
