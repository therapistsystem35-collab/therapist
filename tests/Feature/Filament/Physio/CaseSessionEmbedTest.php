<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal;
use App\Filament\Physio\Patients\Livewire\SessionTreatmentSection;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientSessionDetail;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function caseSessionEmbedTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function caseSessionEmbedFixture(User $user, bool $closed = false, int $sessionCount = 2): array
{
    $patient = makePatient((int) $user->id);
    $caseFactory = Injury::factory()->forPatient($patient);
    $case = ($closed ? $caseFactory->closed() : $caseFactory)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'Session Embed Case',
    ]);

    $sessions = collect();
    for ($i = 0; $i < $sessionCount; $i++) {
        $sessions->push(WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $user->id,
            'session_date' => now()->subDays($sessionCount - $i)->format('Y-m-d'),
        ]));
    }

    return compact('patient', 'case', 'sessions');
}

it('loads with no session selected and lists carousel newest-first', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user);
    $this->actingAs($user);

    $newest = $sessions->last();
    $oldest = $sessions->first();

    $component = Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class);

    $component->assertSet('selectedSessionId', null)
        ->assertSet('cachedSessionIds', [])
        ->assertSeeHtml('pcd-session-carousel')
        ->assertSeeHtml('wire:click="selectSession(')
        ->assertDontSeeHtml('pcd-session-card--active')
        ->assertDontSeeHtml('pcd-session-panel-body')
        ->assertDontSeeHtml('pcd-session-panel');

    $html = $component->html();
    $newestPos = strpos($html, 'data-session-id="'.$newest->id.'"');
    $oldestPos = strpos($html, 'data-session-id="'.$oldest->id.'"');

    expect($newestPos)->not->toBeFalse()
        ->and($oldestPos)->not->toBeFalse()
        ->and($newestPos)->toBeLessThan($oldestPos);
});

it('does not query session exercises until a session is selected', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user);
    SessionExercise::factory()->count(4)->create([
        'session_id' => (int) $sessions->last()->id,
    ]);
    $this->actingAs($user);

    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class)
        ->assertSet('selectedSessionId', null)
        ->assertSet('cachedSessionIds', []);

    $exerciseQueries = collect(DB::getQueryLog())->filter(
        fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'session_exercise')
    );

    expect($exerciseQueries)->toHaveCount(0);
});

it('evicts the previous session panel when selecting another (selected-only cache)', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user);
    $this->actingAs($user);

    $older = $sessions->first();
    $newest = $sessions->last();

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('selectSession', (int) $newest->id)
        ->assertSet('sessionPanelLoading', true)
        ->call('onSessionPanelMounted', (int) $newest->id)
        ->assertSet('sessionPanelLoading', false)
        ->call('selectSession', (int) $older->id)
        ->assertSet('cachedSessionIds', [(int) $older->id])
        ->call('onSessionPanelMounted', (int) $older->id)
        ->call('selectSession', (int) $newest->id)
        ->assertSet('sessionPanelLoading', true)
        ->assertSet('sessionPanelLoadingSessionId', (int) $newest->id);
});

it('keeps the session panel read-only on a closed case', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, closed: true, sessionCount: 1);
    $this->actingAs($user);

    $session = $sessions->first();

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->assertSet('selectedSessionId', null)
        ->assertSee('This case is closed. Data is read-only.')
        ->call('selectSession', (int) $session->id)
        ->assertSet('selectedSessionId', (int) $session->id);

    Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->assertSuccessful()
        ->assertDontSee('Add Payment')
        ->assertDontSee('Edit Session')
        ->assertDontSee('Delete Session');

    Livewire::test(SessionTreatmentSection::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->assertSuccessful()
        ->assertDontSee('Write treatment');
});

it('saves treatment notes inline from the treatment section', function (): void {
    $user = caseSessionEmbedTherapist();
    $this->actingAs($user);

    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'Inline Treatment Save Case',
    ]);

    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDay()->format('Y-m-d'),
        'treatment' => null,
    ]);

    Livewire::test(SessionTreatmentSection::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->assertSee('Write treatment')
        ->call('startTreatmentEdit')
        ->assertSet('treatmentEditing', true)
        ->assertSet('sessionTreatmentDraft', '')
        ->call('saveTreatment', 'Manual therapy and progressive loading.')
        ->assertSet('sessionTreatmentDraft', null)
        ->assertSet('treatmentEditing', false)
        ->assertDispatched('session-treatment-saved', key: 'case.session-treatment.'.$session->id);

    expect($session->fresh()->treatment)->toBe('Manual therapy and progressive loading.');
});

it('keeps treatment dirty when validation fails', function (): void {
    $user = caseSessionEmbedTherapist();
    $this->actingAs($user);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
    ]);

    Livewire::test(SessionTreatmentSection::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->call('startTreatmentEdit')
        ->call('saveTreatment', str_repeat('x', 5001))
        ->assertHasErrors(['sessionTreatmentDraft'])
        ->assertNotDispatched('session-treatment-saved')
        ->assertSet('treatmentEditing', true);
});

it('redirects the legacy session URL to case detail with session selected', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 1);
    $this->actingAs($user);

    $session = $sessions->first();
    $patientEnc = EncryptedId::encode((int) $patient->id);
    $caseEnc = EncryptedId::encode((int) $case->id);
    $sessionEnc = EncryptedId::encode((int) $session->id);

    $expected = PatientCaseDetail::getUrl([
        'patient_id' => $patientEnc,
        'case_id' => $caseEnc,
        'session_id' => $sessionEnc,
    ], panel: 'physio');

    Livewire::withQueryParams([
        'patient_id' => $patientEnc,
        'case_id' => $caseEnc,
        'session_id' => $sessionEnc,
    ])
        ->test(PatientSessionDetail::class)
        ->assertRedirect($expected);
});

it('creates a session with pain and progression fields from the case detail modal', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case] = caseSessionEmbedFixture($user, sessionCount: 0);
    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('openSessionModal')
        ->set('sessionForm_date', now()->format('Y-m-d'))
        ->set('sessionForm_duration', 45)
        ->set('sessionForm_pain_before', 7)
        ->set('sessionForm_pain_after', 4)
        ->set('sessionForm_progression', 'Improving')
        ->set('sessionForm_notes', 'Initial assessment')
        ->call('createSession')
        ->assertHasNoErrors()
        ->assertNotified();

    $session = WorkoutSession::query()->where('injury_id', $case->id)->first();

    expect($session)->not->toBeNull()
        ->and($session->pain_level_before)->toBe(7)
        ->and($session->pain_level_after)->toBe(4)
        ->and($session->progression_evaluation)->toBe('Improving')
        ->and($session->notes)->toBe('Initial assessment');
});

it('builds a pain chart payload when at least two sessions have pain readings', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 2);
    $this->actingAs($user);

    $sessions->each(function (WorkoutSession $session, int $index): void {
        $session->update([
            'pain_level_before' => 7 - $index,
            'pain_level_after' => 5 - $index,
            'progression_evaluation' => $index === 0 ? 'Improving' : 'Stable',
        ]);
    });

    $component = Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class);

    $payload = $component->instance()->painChartPayload();

    expect($payload['hasChart'])->toBeTrue()
        ->and($payload['points'])->toHaveCount(2)
        ->and($payload['points'][0]['before'])->toBe(7)
        ->and($payload['points'][1]['after'])->toBe(4);

    $component
        ->assertSee('Pain progression')
        ->assertSeeHtml('pcd-pain-chart-canvas');
});

it('maps duplicate session-exercise Action failures to a Livewire field error', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 1);
    $this->actingAs($user);

    $session = $sessions->first();
    $exercise = \App\Domains\Exercises\Models\Exercise::query()->create([
        'name' => 'Duplicate Guard Bridge',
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

    Livewire::test(SessionExerciseLogModal::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->set('exerciseForm_exercise_id', (int) $exercise->id)
        ->call('saveExercise')
        ->assertHasErrors(['exerciseForm_exercise_id']);

    expect(SessionExercise::query()->where('session_id', $session->id)->count())->toBe(1);
});

it('orders availableExercisesForSelect with pinned own exercises first', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 1);
    $this->actingAs($user);

    $session = $sessions->first();

    \App\Domains\Exercises\Models\Exercise::query()->create([
        'name' => 'Alpha Default',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'is_active' => true,
        'is_default' => true,
    ]);

    $pinned = \App\Domains\Exercises\Models\Exercise::query()->create([
        'name' => 'Zebra Pinned Own',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $user->id,
        'is_active' => true,
        'is_default' => false,
    ]);

    \App\Domains\Exercises\Models\Exercise::query()->create([
        'name' => 'Beta Own',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => null,
        'difficulety_klevel' => null,
        'equipment_needed' => null,
        'user_id' => $user->id,
        'is_active' => true,
        'is_default' => false,
    ]);

    app(\App\Domains\Exercises\Actions\PinExerciseAction::class)->execute(
        new \App\Domains\Exercises\DTO\PinExerciseData(
            exerciseId: (int) $pinned->getKey(),
            therapistUserId: (int) $user->id,
        ),
    );

    $component = Livewire::test(SessionExerciseLogModal::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ]);

    $names = $component->instance()
        ->availableExercisesForSelect()
        ->pluck('name')
        ->all();

    expect($names[0])->toBe('Zebra Pinned Own')
        ->and($names)->toContain('Alpha Default', 'Beta Own');
});
