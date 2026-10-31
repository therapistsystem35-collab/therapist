<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function physioCaseWorkspaceFixture(): array
{
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->id,
        'title' => 'ACL rehab',
        'status' => 'active',
        'body_area' => 'Knee',
        'injury_date' => now()->subDays(7)->toDateString(),
    ]);

    return compact('therapist', 'patient', 'case');
}

function casePath(Patient $patient, Injury $case, string $suffix = ''): string
{
    $patientEnc = EncryptedId::encode((int) $patient->id);
    $caseEnc = EncryptedId::encode((int) $case->id);

    return "/api/physio/patients/{$patientEnc}/cases/{$caseEnc}".$suffix;
}

it('runs case mutations sessions notes payments templates exercises and documents', function (): void {
    Storage::fake('r2');

    ['therapist' => $therapist, 'patient' => $patient, 'case' => $case] = physioCaseWorkspaceFixture();
    $base = casePath($patient, $case);

    $this->actingAs($therapist)
        ->patchJson($base, [
            'title' => 'ACL rehab updated',
            'notes' => 'Keep loading progressive',
        ])
        ->assertOk()
        ->assertJsonPath('data.title', 'ACL rehab updated');

    $sessionPayload = [
        'session_date' => now()->toDateString(),
        'duration_minutes' => 50,
        'pain_level_before' => 6,
        'pain_level_after' => 3,
        'progression_evaluation' => 'Improving',
        'notes' => 'Good ROM',
        'feedback' => 'Felt better',
    ];

    $created = $this->actingAs($therapist)
        ->postJson("{$base}/sessions", $sessionPayload)
        ->assertCreated()
        ->json('data');

    $sessionEnc = $created['id'];
    expect(EncryptedId::decode($sessionEnc))->toBeGreaterThan(0);

    $this->actingAs($therapist)
        ->getJson("{$base}/sessions")
        ->assertOk()
        ->assertJsonFragment(['session_date' => $sessionPayload['session_date']]);

    $this->actingAs($therapist)
        ->patchJson("{$base}/sessions/{$sessionEnc}", [
            ...$sessionPayload,
            'treatment' => 'Manual therapy + load progression',
            'notes' => 'Updated notes',
        ])
        ->assertOk()
        ->assertJsonPath('data.treatment', 'Manual therapy + load progression')
        ->assertJsonPath('data.notes', 'Updated notes');

    $this->actingAs($therapist)
        ->postJson("{$base}/sessions/{$sessionEnc}/payments", [
            'amount' => 75.5,
            'transaction_date' => now()->toDateString(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.amount', 75.5);

    $this->actingAs($therapist)
        ->getJson("{$base}/sessions/{$sessionEnc}")
        ->assertOk()
        ->assertJsonPath('data.payment.count', 1);

    $template = Template::query()->create([
        'user_id' => $therapist->id,
        'name' => 'Session check-in',
        'desc' => null,
        'type' => TemplateType::Custom->value,
        'status' => TemplatePublicationStatus::Published->value,
        'applies_to_case' => true,
        'applies_to_session' => true,
        'is_default' => false,
        'is_active' => true,
        'allows_repeat' => true,
    ]);
    $templateEnc = EncryptedId::encode((int) $template->id);

    $this->actingAs($therapist)
        ->getJson('/api/physio/templates/assignable?context=session')
        ->assertOk()
        ->assertJsonFragment(['name' => 'Session check-in']);

    $caseAssignment = $this->actingAs($therapist)
        ->postJson("{$base}/templates", ['template_id' => $templateEnc])
        ->assertCreated()
        ->json('data');

    expect($caseAssignment['name'])->toBe('Session check-in');

    $sessionAssignment = $this->actingAs($therapist)
        ->postJson("{$base}/sessions/{$sessionEnc}/templates", ['template_id' => $templateEnc])
        ->assertCreated()
        ->json('data');

    $this->actingAs($therapist)
        ->deleteJson("{$base}/templates/{$caseAssignment['id']}")
        ->assertOk();

    expect(FormEntry::query()->whereKey(EncryptedId::decode($caseAssignment['id']))->exists())->toBeFalse();

    $exercise = Exercise::query()->create([
        'name' => 'Terminal knee extension',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => 'Quadriceps',
        'body_area' => 'Knee',
        'difficulety_klevel' => 'Beginner',
        'equipment_needed' => 'Band',
        'is_active' => true,
        'is_default' => true,
    ]);
    $exerciseEnc = EncryptedId::encode((int) $exercise->id);

    $this->actingAs($therapist)
        ->getJson('/api/physio/exercises/session-picker?search=Terminal')
        ->assertOk()
        ->assertJsonFragment(['name' => 'Terminal knee extension']);

    $assignment = $this->actingAs($therapist)
        ->postJson("{$base}/sessions/{$sessionEnc}/exercises", [
            'exercise_id' => $exerciseEnc,
            'sets' => 3,
            'reps' => 12,
        ])
        ->assertCreated()
        ->json('data');

    expect($assignment['sets'])->toBe(3);

    $this->actingAs($therapist)
        ->getJson("{$base}/sessions/{$sessionEnc}/exercises")
        ->assertOk()
        ->assertJsonFragment(['name' => 'Terminal knee extension']);

    $this->actingAs($therapist)
        ->deleteJson("{$base}/sessions/{$sessionEnc}/exercises/{$assignment['id']}")
        ->assertOk();

    $upload = $this->actingAs($therapist)
        ->post($base.'/documents', [
            'file' => UploadedFile::fake()->create('scan.pdf', 120, 'application/pdf'),
            'category' => 'Imaging',
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->json('data');

    expect($upload['category'])->toBe('Imaging');

    $this->actingAs($therapist)
        ->getJson("{$base}/documents")
        ->assertOk()
        ->assertJsonFragment(['category' => 'Imaging']);

    $this->actingAs($therapist)
        ->deleteJson("{$base}/documents/{$upload['id']}")
        ->assertOk();

    $this->actingAs($therapist)
        ->deleteJson("{$base}/sessions/{$sessionEnc}/templates/{$sessionAssignment['id']}")
        ->assertOk();

    $this->actingAs($therapist)
        ->deleteJson("{$base}/sessions/{$sessionEnc}", ['confirm' => 'DELETE'])
        ->assertOk();

    expect(WorkoutSession::query()->whereKey(EncryptedId::decode($sessionEnc))->exists())->toBeFalse();

    $this->actingAs($therapist)
        ->postJson("{$base}/close", ['end_date' => now()->toDateString()])
        ->assertOk()
        ->assertJsonPath('data.status', 'closed');

    $this->actingAs($therapist)
        ->postJson("{$base}/reopen")
        ->assertOk()
        ->assertJsonPath('data.status', 'active');
});

it('hides foreign case workspace routes', function (): void {
    ['therapist' => $owner, 'patient' => $patient, 'case' => $case] = physioCaseWorkspaceFixture();
    ['therapist' => $intruder] = physioCaseWorkspaceFixture();

    $this->actingAs($intruder)
        ->getJson(casePath($patient, $case).'/sessions')
        ->assertNotFound();
});
