<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\CaseDetail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function caseDetailAttachmentsTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function caseDetailAttachmentsPatient(TherapistProfile $profile, array $overrides = []): array
{
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ], $overrides));

    return ['user' => $patientUser, 'patient' => $patient];
}

it('renders a view-exercises control for each session and shows that session exercise data', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = caseDetailAttachmentsTherapist();
    ['user' => $patientUser, 'patient' => $patient] = caseDetailAttachmentsPatient($profile);

    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'Attachment Case',
    ]);

    $sessionA = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => '2026-06-10',
        'duration_minutes' => 40,
    ]);

    $sessionB = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => '2026-06-17',
        'duration_minutes' => 45,
    ]);

    $exerciseA = Exercise::query()->create([
        'user_id' => $therapistUser->id,
        'name' => 'Bird Dog Only In Session A',
        'desc' => null,
        'instructions' => null,
        'video_url' => 'https://example.com/bird-dog',
        'target_munscle' => null,
        'body_area' => 'lower_back',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);

    $exerciseB = Exercise::query()->create([
        'user_id' => $therapistUser->id,
        'name' => 'Clamshell Only In Session B',
        'desc' => null,
        'instructions' => null,
        'video_url' => null,
        'target_munscle' => null,
        'body_area' => 'hip',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => false,
    ]);

    SessionExercise::query()->create([
        'session_id' => $sessionA->id,
        'exercise_id' => $exerciseA->id,
        'sets' => 3,
        'reps' => 10,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => 'Hold each side',
    ]);

    SessionExercise::query()->create([
        'session_id' => $sessionB->id,
        'exercise_id' => $exerciseB->id,
        'sets' => 2,
        'reps' => 12,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => null,
    ]);

    ExerciseDocument::query()->create([
        'exercise_id' => $exerciseA->id,
        'file_path' => 'exercises/'.$therapistUser->id.'/'.$exerciseA->id.'/demo.pdf',
        'file_name' => 'bird-dog-guide.pdf',
        'file_type' => 'pdf',
        'file_size' => 1024,
        'formatted_file_size' => '1 KB',
        'file_hash' => hash('sha256', 'bird-dog-guide'),
        'category' => 'pdf',
        'uploaded_by' => $therapistUser->id,
    ]);

    $this->actingAs($patientUser);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode($case->id),
    ])
        ->assertSuccessful()
        ->assertSee('View exercises', false)
        ->assertSee('Bird Dog Only In Session A')
        ->assertSee('Clamshell Only In Session B')
        ->assertSeeHtml('openExercisesModal('.(int) $sessionA->id.')')
        ->assertSeeHtml('openExercisesModal('.(int) $sessionB->id.')')
        ->assertDontSee('Hold each side')
        ->assertDontSee('bird-dog-guide.pdf')
        ->call('openSessionExercises', (int) $sessionA->id)
        ->assertSet('viewingExercisesSessionId', (int) $sessionA->id)
        ->assertSee('Hold each side')
        ->assertSee('Watch video')
        ->assertSee('bird-dog-guide.pdf');
});

it('renders an encrypted session report eye-icon link that resolves for the owner and is forbidden for another patient', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = caseDetailAttachmentsTherapist();
    ['user' => $ownerUser, 'patient' => $ownerPatient] = caseDetailAttachmentsPatient($profile);
    ['user' => $otherUser] = caseDetailAttachmentsPatient($profile);

    $case = Injury::factory()->forPatient($ownerPatient)->create([
        'title' => 'Session Report Case',
    ]);

    $session = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => '2026-07-01',
    ]);

    $this->actingAs($ownerUser);

    $component = Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode($case->id),
    ])
        ->assertSuccessful()
        ->assertSeeHtml('View session report')
        ->assertSeeHtml('/patient-dashboard/view/session/');

    preg_match(
        '#href="([^"]+/patient-dashboard/view/session/[^"]+)"[^>]*title="View session report"#',
        $component->html(),
        $matches,
    );

    expect($matches[1] ?? null)->not->toBeNull();

    $viewHref = html_entity_decode($matches[1]);

    expect(EncryptedId::decode(basename(parse_url($viewHref, PHP_URL_PATH) ?: '')))
        ->toBe((int) $session->id);

    $this->get($viewHref)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($otherUser);

    $this->get($viewHref)
        ->assertForbidden();
});

it('rejects case detail access for another patients injury', function (): void {
    ['profile' => $profile] = caseDetailAttachmentsTherapist();
    ['patient' => $ownerPatient] = caseDetailAttachmentsPatient($profile);
    ['user' => $otherUser] = caseDetailAttachmentsPatient($profile);

    $case = Injury::factory()->forPatient($ownerPatient)->create([
        'title' => 'Private Case',
    ]);

    $this->actingAs($otherUser);

    $this->get(CaseDetail::getUrl([
        'encryptedInjuryId' => EncryptedId::encode($case->id),
    ], panel: 'patient'))
        ->assertForbidden();
});

it('rejects signed attachment urls for documents not on the mounted case', function (): void {
    Storage::fake('r2');

    ['user' => $therapistUser, 'profile' => $profile] = caseDetailAttachmentsTherapist();
    ['user' => $patientUser, 'patient' => $patient] = caseDetailAttachmentsPatient($profile);
    ['user' => $otherUser, 'patient' => $otherPatient] = caseDetailAttachmentsPatient($profile);

    $ownedCase = Injury::factory()->forPatient($patient)->create();
    $foreignCase = Injury::factory()->forPatient($otherPatient)->create();

    $ownedSession = WorkoutSession::query()->create([
        'injury_id' => $ownedCase->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
    ]);

    $foreignSession = WorkoutSession::query()->create([
        'injury_id' => $foreignCase->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
    ]);

    $ownedExercise = Exercise::query()->create([
        'user_id' => $therapistUser->id,
        'name' => 'Owned Session Exercise',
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

    $foreignExercise = Exercise::query()->create([
        'user_id' => $therapistUser->id,
        'name' => 'Foreign Session Exercise',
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
        'session_id' => $ownedSession->id,
        'exercise_id' => $ownedExercise->id,
        'sets' => 1,
        'reps' => 8,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => null,
    ]);

    SessionExercise::query()->create([
        'session_id' => $foreignSession->id,
        'exercise_id' => $foreignExercise->id,
        'sets' => 1,
        'reps' => 8,
        'weight' => null,
        'duration_seconds' => null,
        'eequipment' => null,
        'notes' => null,
    ]);

    $foreignPath = 'exercises/'.$therapistUser->id.'/'.$foreignExercise->id.'/secret.pdf';
    Storage::disk('r2')->put($foreignPath, 'secret-bytes');

    $foreignDocument = ExerciseDocument::query()->create([
        'exercise_id' => $foreignExercise->id,
        'file_path' => $foreignPath,
        'file_name' => 'secret.pdf',
        'file_type' => 'pdf',
        'file_size' => 12,
        'formatted_file_size' => '12 B',
        'file_hash' => hash('sha256', 'secret-bytes'),
        'category' => 'pdf',
        'uploaded_by' => $therapistUser->id,
    ]);

    $this->actingAs($patientUser);

    $component = Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode($ownedCase->id),
    ])->assertSuccessful();

    expect(fn () => $component->call('exerciseDocumentUrl', (int) $foreignDocument->id, true))
        ->toThrow(\InvalidArgumentException::class, 'Exercise attachment not found for this case.');
});
