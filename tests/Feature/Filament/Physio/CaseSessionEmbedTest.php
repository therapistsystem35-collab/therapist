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

it('remounts the session panel after deselect instead of leaving a hidden child running', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user);
    $this->actingAs($user);

    $session = $sessions->last();

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('selectSession', (int) $session->id)
        ->call('onSessionPanelMounted', (int) $session->id)
        ->call('selectSession', (int) $session->id)
        ->assertSet('selectedSessionId', null)
        ->assertDontSeeHtml('pcd-session-panel-body')
        ->call('selectSession', (int) $session->id)
        ->assertSet('selectedSessionId', (int) $session->id)
        ->assertSet('sessionPanelLoading', true)
        ->assertSet('sessionPanelLoadingSessionId', (int) $session->id)
        ->assertSeeHtml('pcd-session-panel-body');
});

it('selects a session from the query string when valid', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user);
    $this->actingAs($user);

    $older = $sessions->first();

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
        'session_id' => EncryptedId::encode((int) $older->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSet('selectedSessionId', (int) $older->id);
});

it('swaps the selected session via selectSession', function (): void {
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
        ->assertSet('selectedSessionId', null)
        ->call('selectSession', (int) $newest->id)
        ->assertSet('selectedSessionId', (int) $newest->id)
        ->call('selectSession', (int) $older->id)
        ->assertSet('selectedSessionId', (int) $older->id);
});

it('deselects the active session when its card is clicked again', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user);
    $this->actingAs($user);

    $session = $sessions->last();

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('selectSession', (int) $session->id)
        ->assertSet('selectedSessionId', (int) $session->id)
        ->assertSeeHtml('pcd-session-panel-body')
        ->call('selectSession', (int) $session->id)
        ->assertSet('selectedSessionId', null)
        ->assertSet('cachedSessionIds', fn (array $cached): bool => in_array((int) $session->id, $cached, true))
        ->assertDontSeeHtml('pcd-session-card--active')
        ->assertDontSeeHtml('pcd-session-panel-body')
        ->assertDontSeeHtml('pcd-session-panel');
});

it('keeps session panels cached so revisiting a tab does not reload', function (): void {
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
        ->assertSet('cachedSessionIds', fn (array $cached): bool => in_array((int) $newest->id, $cached, true)
            && in_array((int) $older->id, $cached, true))
        ->call('onSessionPanelMounted', (int) $older->id)
        ->call('selectSession', (int) $newest->id)
        ->assertSet('sessionPanelLoading', false)
        ->assertSet('sessionPanelLoadingSessionId', null);
});

it('prefetches at most five adjacent session panels around the selection', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 12);
    $this->actingAs($user);

    $center = $sessions->values()->get(5);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('selectSession', (int) $center->id)
        ->assertSet('selectedSessionId', (int) $center->id)
        ->assertSet('cachedSessionIds', [(int) $center->id])
        ->call('onSessionPanelMounted', (int) $center->id)
        ->assertSet('cachedSessionIds', fn (array $cached): bool => count($cached) === 5);
});

it('evicts least-recently-used cached panels once the cache cap is exceeded', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 20);
    $this->actingAs($user);

    $component = Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class);

    foreach ($sessions as $session) {
        $component
            ->call('selectSession', (int) $session->id)
            ->call('onSessionPanelMounted', (int) $session->id);
    }

    $component->assertSet('cachedSessionIds', fn (array $cached): bool => count($cached) <= 10);
});

it('reloads a session panel after it was evicted from the cache', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 20);
    $this->actingAs($user);

    $first = $sessions->first();

    $component = Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class);

    foreach ($sessions as $session) {
        $component
            ->call('selectSession', (int) $session->id)
            ->call('onSessionPanelMounted', (int) $session->id);
    }

    $component
        ->assertSet('cachedSessionIds', fn (array $cached): bool => ! in_array((int) $first->id, $cached, true))
        ->call('selectSession', (int) $first->id)
        ->assertSet('sessionPanelLoading', true)
        ->assertSet('sessionPanelLoadingSessionId', (int) $first->id);
});

it('evicts a deleted session from the panel cache', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 3);
    $this->actingAs($user);

    $session = $sessions->last();

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('selectSession', (int) $session->id)
        ->call('onSessionPanelMounted', (int) $session->id)
        ->call('onSessionDeleted', (int) $session->id)
        ->assertSet('selectedSessionId', null)
        ->assertSet('cachedSessionIds', fn (array $cached): bool => ! in_array((int) $session->id, $cached, true));
});

it('renders session info after cached remounts and does not leak a wire:id stub', function (): void {
    $user = caseSessionEmbedTherapist();
    $this->actingAs($user);

    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'Session Info Stub Leak Case',
    ]);

    $older = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDays(5)->format('Y-m-d'),
        'duration_minutes' => 47,
        'feedback' => 'Felt much better after mobilization.',
        'treatment' => 'Manual therapy and gentle stretching.',
        'notes' => 'Older session notes unique to the info panel.',
    ]);
    $newest = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDays(1)->format('Y-m-d'),
        'duration_minutes' => 33,
        'feedback' => 'Some soreness but improved range.',
        'treatment' => 'Progressive loading exercises.',
        'notes' => 'Newest session notes unique to the info panel.',
    ]);

    $assertSessionInfo = function ($component, WorkoutSession $session): void {
        $component
            ->assertSeeHtml('pcd-session-panel')
            ->assertSeeHtml('psd-session-info-heading')
            ->assertSeeHtml('psd-session-treatment-heading')
            ->assertSee($session->session_date->format('M d, Y'))
            ->assertSee($session->duration_minutes.' min')
            ->assertSee($session->feedback)
            ->assertSee($session->treatment)
            ->assertSee($session->notes)
            ->assertDontSeeHtml('< wire:id');
    };

    $component = Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])->test(PatientCaseDetail::class);

    $component->call('selectSession', (int) $newest->id);
    $assertSessionInfo($component, $newest);

    // Second parent request: nested child is skip-render stubbed. The stub
    // must be a real <div wire:id="…">, not the empty-tag leak < wire:id>.
    $component
        ->call('onSessionPanelMounted', (int) $newest->id)
        ->assertDontSeeHtml('< wire:id');

    $component
        ->call('selectSession', (int) $older->id)
        ->assertDontSeeHtml('< wire:id');

    $component
        ->call('onSessionPanelMounted', (int) $older->id)
        ->call('selectSession', (int) $newest->id)
        ->assertSet('sessionPanelLoading', false)
        ->assertDontSeeHtml('< wire:id');

    $assertSessionInfo(Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $newest->id,
    ]), $newest);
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
        ->set('sessionTreatmentDraft', 'Manual therapy and progressive loading.')
        ->call('saveTreatment')
        ->assertSet('sessionTreatmentDraft', null);

    expect($session->fresh()->treatment)->toBe('Manual therapy and progressive loading.');
});

it('toggles the treatment section open and closed via Livewire', function (): void {
    $user = caseSessionEmbedTherapist();
    $this->actingAs($user);

    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'injury_date' => now()->subMonths(2)->format('Y-m-d'),
        'title' => 'Treatment Toggle Case',
    ]);

    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => now()->subDay()->format('Y-m-d'),
    ]);

    Livewire::test(SessionTreatmentSection::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->assertSet('sessionTreatmentOpen', true)
        ->set('sessionTreatmentOpen', false)
        ->assertSet('sessionTreatmentOpen', false)
        ->set('sessionTreatmentOpen', true)
        ->assertSet('sessionTreatmentOpen', true);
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

it('preserves existing pain data when editing unrelated session fields', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 1);
    $this->actingAs($user);

    $session = $sessions->first();
    $session->update([
        'pain_level_before' => 8,
        'pain_level_after' => 5,
        'progression_evaluation' => 'Stable',
        'notes' => 'Original notes',
    ]);

    Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->set('sessionEdit_notes', 'Updated notes only')
        ->call('saveSession')
        ->assertHasNoErrors()
        ->assertNotified()
        ->assertDispatched('session-updated');

    $session->refresh();

    expect($session->pain_level_before)->toBe(8)
        ->and($session->pain_level_after)->toBe(5)
        ->and($session->progression_evaluation)->toBe('Stable')
        ->and($session->notes)->toBe('Updated notes only');
});

it('excludes sessions with no pain data from the chart payload axis', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 8);
    $this->actingAs($user);

    $chronological = $sessions->sortBy([
        ['session_date', 'asc'],
        ['id', 'asc'],
    ])->values();

    foreach ([0, 1, 2, 3, 4] as $index) {
        $chronological[$index]->update([
            'pain_level_before' => 8 - $index,
            'pain_level_after' => 6 - $index,
        ]);
    }

    $chronological[5]->update([
        'pain_level_before' => null,
        'pain_level_after' => null,
    ]);
    $chronological[6]->update([
        'pain_level_before' => null,
        'pain_level_after' => null,
    ]);

    $chronological[7]->update([
        'pain_level_before' => 3,
        'pain_level_after' => 2,
    ]);

    $payload = Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->instance()
        ->painChartPayload();

    expect($payload['hasChart'])->toBeTrue()
        ->and($payload['points'])->toHaveCount(6)
        ->and(collect($payload['points'])->pluck('ordinal')->all())->toBe([1, 2, 3, 4, 5, 8])
        ->and($payload['points'][4]['ordinal'])->toBe(5)
        ->and($payload['points'][5]['ordinal'])->toBe(8)
        ->and($payload['points'][5]['before'])->toBe(3)
        ->and($payload['points'][5]['after'])->toBe(2);
});

it('keeps sessions with partial pain data on the chart axis with null gaps per line', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 2);
    $this->actingAs($user);

    $chronological = $sessions->sortBy([
        ['session_date', 'asc'],
        ['id', 'asc'],
    ])->values();

    $chronological[0]->update([
        'pain_level_before' => 7,
        'pain_level_after' => 4,
    ]);
    $chronological[1]->update([
        'pain_level_before' => 6,
        'pain_level_after' => null,
    ]);

    $payload = Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->instance()
        ->painChartPayload();

    expect($payload['hasChart'])->toBeTrue()
        ->and($payload['points'])->toHaveCount(2)
        ->and($payload['points'][1]['before'])->toBe(6)
        ->and($payload['points'][1]['after'])->toBeNull();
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

it('shows a pain chart placeholder when fewer than two sessions have pain data', function (): void {
    $user = caseSessionEmbedTherapist();
    ['patient' => $patient, 'case' => $case, 'sessions' => $sessions] = caseSessionEmbedFixture($user, sessionCount: 2);
    $this->actingAs($user);

    $sessions->first()->update([
        'pain_level_before' => 6,
        'pain_level_after' => 4,
    ]);

    $sessions->last()->update([
        'pain_level_before' => null,
        'pain_level_after' => null,
    ]);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->tap(function ($component): void {
            expect($component->instance()->painChartPayload()['hasChart'])->toBeFalse();
        })
        ->assertSee('Not enough pain data yet')
        ->assertSeeHtml('tl-empty-state')
        ->assertDontSeeHtml('id="pcd-pain-chart-canvas"');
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
