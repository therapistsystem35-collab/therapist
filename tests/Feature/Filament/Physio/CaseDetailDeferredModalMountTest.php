<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Livewire\Livewire;

it('does not mount case field modals until ensureCaseFieldModalsMounted', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSet('caseFieldModalsMounted', false)
        ->call('ensureCaseFieldModalsMounted')
        ->assertSet('caseFieldModalsMounted', true);
});

it('defers pain-map artwork until the modal is opened', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSet('painMapBodyMounted', false)
        ->assertDontSee('id="pain-map-image"', false)
        ->assertDontSee('Images/pain_image.png', false)
        ->assertSee('pcd-pain-map-editor--deferred', false)
        ->call('openPainMapModal')
        ->assertSet('painMapBodyMounted', true)
        ->assertSet('showPainMapModal', true)
        ->assertSeeHtml('id="pain-map-image"')
        ->assertSeeHtml('Images/pain_image.png')
        ->assertSeeHtml('Images/pain_image.avif')
        ->assertSeeHtml('Images/pain_image.webp')
        ->assertSeeHtml('loading="lazy"');
});

it('defers case agent brief sheet until ensureCaseAgentBriefMounted', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    grantCaseAgentBriefAccess((int) $user->id);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSet('canUseCaseBrief', true)
        ->assertSet('caseAgentBriefMounted', false)
        ->assertDontSee('data-case-agent-brief', false)
        ->call('ensureCaseAgentBriefMounted')
        ->assertSet('caseAgentBriefMounted', true)
        ->assertSee('data-case-agent-brief', false);
});

it('defers session exercise and payment modal islands until first open', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
    ]);

    $this->actingAs($user);

    Livewire::test(CaseSessionPanel::class, [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'sessionId' => (int) $session->id,
    ])
        ->assertSet('sessionExerciseLogModalMounted', false)
        ->assertSet('sessionPaymentModalMounted', false)
        ->assertDontSee('data-session-exercise-log-modal="'.(int) $session->id.'"', false)
        ->assertDontSee('data-tl-session-payment="'.(int) $session->id.'"', false)
        ->call('ensureSessionExerciseLogModalMounted')
        ->assertSet('sessionExerciseLogModalMounted', true)
        ->assertSee('data-session-exercise-log-modal="'.(int) $session->id.'"', false)
        ->call('ensureSessionPaymentModalMounted')
        ->assertSet('sessionPaymentModalMounted', true)
        ->assertSee('data-tl-session-payment="'.(int) $session->id.'"', false);
});

it('renders page layout settings entry and Pattern A modal on case detail', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->assertSee('Page layout', false)
        ->assertSee('case-layout-settings', false)
        ->assertSee('layoutShowReferral', false)
        ->assertSee('layoutShowPainProgression', false)
        ->assertSee('layoutShowTreatment', false)
        ->assertSee('layoutShowExercises', false)
        ->assertSee('layoutShowTemplates', false);
});
