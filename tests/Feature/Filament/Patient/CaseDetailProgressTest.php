<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\CaseDetail;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// ---------------------------------------------------------------------------
// Shared helpers
// ---------------------------------------------------------------------------

function progressTestTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function progressTestPatient(TherapistProfile $profile): array
{
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    return ['user' => $patientUser, 'patient' => $patient];
}

function progressTestCase(Patient $patient, array $attributes = []): Injury
{
    return Injury::factory()->forPatient($patient)->create($attributes);
}

function progressTestSession(int $injuryId, int $therapistId, array $attributes = []): WorkoutSession
{
    return WorkoutSession::query()->create(array_merge([
        'injury_id' => $injuryId,
        'therapist_id' => $therapistId,
        'session_date' => now()->toDateString(),
    ], $attributes));
}

// ---------------------------------------------------------------------------
// 2A — Progress summary block
// ---------------------------------------------------------------------------

it('hides the pain-progression section when no sessions have pain data', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, [
        'pain_level_before' => null,
        'pain_level_after' => null,
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertDontSeeHtml('cd-progress-section');
});

it('shows the sessions-with-pain-data stat when at least one session has pain data', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, [
        'pain_level_before' => 6,
        'pain_level_after' => 3,
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertSeeHtml('cd-progress-section')
        ->assertSeeHtml('cd-progress-stat')
        ->assertSee('with pain data', false);
});

it('hides the pain chart canvas when fewer than two sessions have pain data', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, [
        'pain_level_before' => 5,
        'pain_level_after' => 3,
    ]);
    progressTestSession((int) $case->id, (int) $t->id, [
        'session_date' => now()->subDay()->toDateString(),
        'pain_level_before' => null,
        'pain_level_after' => null,
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertDontSeeHtml('id="cd-pain-chart-canvas"');
});

it('renders the pain chart canvas when two or more sessions have pain data', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, [
        'session_date' => '2026-05-01',
        'pain_level_before' => 8,
        'pain_level_after' => 6,
    ]);
    progressTestSession((int) $case->id, (int) $t->id, [
        'session_date' => '2026-05-08',
        'pain_level_before' => 6,
        'pain_level_after' => 4,
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertSeeHtml('id="cd-pain-chart-canvas"')
        ->assertSeeHtml('id="cd-pain-chart-payload"')
        ->assertSee('Pain progression', false);
});

it('embeds correct JSON payload for the chart', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, [
        'session_date' => '2026-06-01',
        'pain_level_before' => 7,
        'pain_level_after' => 5,
    ]);
    progressTestSession((int) $case->id, (int) $t->id, [
        'session_date' => '2026-06-08',
        'pain_level_before' => 5,
        'pain_level_after' => 3,
    ]);

    $this->actingAs($u);

    $component = Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])->assertSuccessful();

    $payload = $component->instance()->painProgressionPayload;

    expect($payload['hasChart'])->toBeTrue()
        ->and($payload['totalSessions'])->toBe(2)
        ->and($payload['sessionsWithPainData'])->toBe(2)
        ->and($payload['points'])->toHaveCount(2)
        ->and($payload['points'][0]['before'])->toBe(7)
        ->and($payload['points'][0]['after'])->toBe(5)
        ->and($payload['points'][1]['before'])->toBe(5)
        ->and($payload['points'][1]['after'])->toBe(3);
});

// ---------------------------------------------------------------------------
// 2B — Ordinal dot color coding (pain_level_after thresholds)
// ---------------------------------------------------------------------------

it('renders a red dot when pain_level_after is 7 or above', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, ['pain_level_after' => 7]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertSeeHtml('cd-session-dot--red');
});

it('renders an amber dot when pain_level_after is 4 to 6', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, ['pain_level_after' => 5]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertSeeHtml('cd-session-dot--amber');
});

it('renders a green dot when pain_level_after is below 4', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, ['pain_level_after' => 2]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertSeeHtml('cd-session-dot--green');
});

it('renders a neutral dot when pain_level_after is null', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, [
        'pain_level_before' => null,
        'pain_level_after' => null,
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertSeeHtml('cd-session-dot--neutral');
});

it('applies threshold boundary correctly: level 4 is amber not green', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, ['pain_level_after' => 4]);

    $this->actingAs($u);

    $component = Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])->assertSuccessful();

    expect($component->html())
        ->toContain('cd-session-dot--amber')
        ->not->toContain('cd-session-dot--green');
});

it('applies threshold boundary correctly: level 7 is red not amber', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    progressTestSession((int) $case->id, (int) $t->id, ['pain_level_after' => 7]);

    $this->actingAs($u);

    $component = Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])->assertSuccessful();

    expect($component->html())
        ->toContain('cd-session-dot--red')
        ->not->toContain('cd-session-dot--amber');
});

// ---------------------------------------------------------------------------
// 2C — Session notes / feedback / treatment in exercises modal
// ---------------------------------------------------------------------------

it('shows session notes in the exercises modal when notes are set', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    $session = progressTestSession((int) $case->id, (int) $t->id, [
        'notes' => 'Patient showed good mobility today.',
        'feedback' => null,
        'treatment' => null,
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->assertDontSeeHtml('cd-session-info-block')
        ->call('openSessionExercises', (int) $session->id)
        ->assertSeeHtml('cd-session-info-block')
        ->assertSee('Session notes', false)
        ->assertSee('Patient showed good mobility today.', false);
});

it('shows feedback in the exercises modal when feedback is set', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    $session = progressTestSession((int) $case->id, (int) $t->id, [
        'notes' => null,
        'feedback' => 'Keep up the stretches at home.',
        'treatment' => null,
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->call('openSessionExercises', (int) $session->id)
        ->assertSee('Feedback', false)
        ->assertSee('Keep up the stretches at home.', false);
});

it('shows treatment in the exercises modal when treatment is set', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    $session = progressTestSession((int) $case->id, (int) $t->id, [
        'notes' => null,
        'feedback' => null,
        'treatment' => 'Manual therapy + ultrasound.',
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->call('openSessionExercises', (int) $session->id)
        ->assertSee('Treatment', false)
        ->assertSee('Manual therapy + ultrasound.', false);
});

it('hides the session info block entirely when all three fields are empty', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    $session = progressTestSession((int) $case->id, (int) $t->id, [
        'notes' => null,
        'feedback' => null,
        'treatment' => null,
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->call('openSessionExercises', (int) $session->id)
        ->assertDontSeeHtml('cd-session-info-block');
});

it('renders all three fields when notes, feedback, and treatment are all filled', function (): void {
    ['user' => $t, 'profile' => $p] = progressTestTherapist();
    ['user' => $u, 'patient' => $patient] = progressTestPatient($p);
    $case = progressTestCase($patient);

    $session = progressTestSession((int) $case->id, (int) $t->id, [
        'notes' => 'Session notes content.',
        'feedback' => 'Feedback content.',
        'treatment' => 'Treatment content.',
    ]);

    $this->actingAs($u);

    Livewire::test(CaseDetail::class, [
        'encryptedInjuryId' => EncryptedId::encode((int) $case->id),
    ])
        ->assertSuccessful()
        ->call('openSessionExercises', (int) $session->id)
        ->assertSee('Session notes', false)
        ->assertSee('Session notes content.', false)
        ->assertSee('Feedback', false)
        ->assertSee('Feedback content.', false)
        ->assertSee('Treatment', false)
        ->assertSee('Treatment content.', false);
});
