<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\AppointmentBookingModal;
use App\Filament\Physio\Livewire\PhysioPatientModal;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Pages\ExerciseDetails;
use App\Filament\Physio\Pages\Exercises;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Pages\Settings;
use App\Filament\Physio\Pages\Subscription;
use App\Filament\Physio\Patients\Pages\PatientAppointmentsChain;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function draftPhase2Therapist(string $email = 'draft-phase2@example.com'): User
{
    $user = User::factory()->therapist()->create(['email' => $email]);
    TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create(['user_id' => $user->id]);

    return $user;
}

function draftPhase2Patient(int $therapistUserId): Patient
{
    return makePatient($therapistUserId);
}

function draftPhase2Case(Patient $patient): Injury
{
    return Injury::factory()->forPatient($patient)->create([
        'injury_date' => '2026-06-01',
        'title' => 'Draft Persistence Case',
    ]);
}

function draftPhase2CreateExercisePng(string $name = 'draft-phase2.png'): \Illuminate\Http\Testing\File
{
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        true,
    );

    return TemporaryUploadedFile::fake()->createWithContent($name, (string) $png, 'image/png');
}

function draftPhase2PatientProfileUrl(Patient $patient): string
{
    return PatientProfile::getUrl([
        'patient_id' => EncryptedId::encode((int) $patient->id),
    ], panel: 'physio');
}

function draftPhase2CaseDetailUrl(Patient $patient, Injury $case): string
{
    return PatientCaseDetail::getUrl([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ], panel: 'physio');
}

it('renders accidental-close restore wiring for all five create forms', function (): void {
    $user = draftPhase2Therapist('draft-accidental@example.com');
    $patient = draftPhase2Patient((int) $user->id);
    $case = draftPhase2Case($patient);

    $this->actingAs($user);

    $exerciseHtml = $this->get(Exercises::getUrl(panel: 'physio'))->getContent();
    expect($exerciseHtml)->toContain('createExerciseDraftAccidentalClose($wire)')
        ->toContain('x-if="typeof createExerciseDraftRestored !== \'undefined\' && createExerciseDraftRestored"')
        ->toContain('js/filament/filament/exercises.js');

    $caseHtml = $this->get(draftPhase2PatientProfileUrl($patient))->getContent();
    expect($caseHtml)->toContain('newCaseDraftAccidentalClose($wire)')
        ->toContain('newCaseDraftPrepareOpen($wire')
        ->toContain('x-if="typeof newCaseDraftRestored !== \'undefined\' && newCaseDraftRestored"');

    $appointmentHtml = $this->get(Appointments::getUrl(panel: 'physio'))->getContent();
    expect($appointmentHtml)->toContain('appointmentDraftAccidentalClose($wire)')
        ->toContain('appointmentDraftPrepareOpen($wire')
        ->toContain('x-if="typeof appointmentDraftRestored !== \'undefined\' && appointmentDraftRestored"');

    $patientHtml = $this->get(PatientsList::getUrl(panel: 'physio'))->getContent();
    expect($patientHtml)->toContain('addPatientDraftAccidentalClose(addPatientWire())')
        ->toContain('addPatientDraftPrepareOpen(modalWire')
        ->toContain('x-if="typeof addPatientDraftRestored !== \'undefined\' && addPatientDraftRestored"');

    $sessionHtml = $this->get(draftPhase2CaseDetailUrl($patient, $case))->getContent();
    expect($sessionHtml)->toContain('this.newSessionDraftRestore($wire)')
        ->not->toContain('sessionForm_paymentEnabled')
        ->not->toContain('sessionForm_paymentAmount')
        ->not->toContain('sessionForm_paymentDate');

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('openSessionModal')
        ->assertSet('showSessionModal', true)
        ->assertSeeHtml('newSessionDraftAccidentalClose($wire)')
        ->assertSeeHtml('x-if="typeof newSessionDraftRestored !== \'undefined\' && newSessionDraftRestored"');
});

it('renders the shared spa-navigation draft cleanup hook on all five target pages', function (): void {
    $user = draftPhase2Therapist('draft-nav@example.com');
    $patient = draftPhase2Patient((int) $user->id);
    $case = draftPhase2Case($patient);

    $this->actingAs($user);

    foreach ([
        Exercises::getUrl(panel: 'physio'),
        Appointments::getUrl(panel: 'physio'),
        PatientsList::getUrl(panel: 'physio'),
        draftPhase2PatientProfileUrl($patient),
        draftPhase2CaseDetailUrl($patient, $case),
    ] as $url) {
        $html = $this->get($url)->getContent();

        expect($html)->toContain('clearAll() {')
            ->toContain("document.addEventListener('livewire:navigating', () => {")
            ->toContain("Alpine.store('formDrafts')?.clearAll();");
    }
});

it('renders explicit cancel wiring for all five create forms', function (): void {
    $user = draftPhase2Therapist('draft-cancel@example.com');
    $patient = draftPhase2Patient((int) $user->id);
    $case = draftPhase2Case($patient);

    $this->actingAs($user);

    $exerciseHtml = $this->get(Exercises::getUrl(panel: 'physio'))->getContent();
    expect($exerciseHtml)->toContain('createExerciseDraftCancel($wire)')
        ->toContain('Previous attachment selections could not be restored. Please re-attach them before saving.');

    $caseHtml = $this->get(draftPhase2PatientProfileUrl($patient))->getContent();
    expect($caseHtml)->toContain('newCaseDraftCancel($wire)');

    $appointmentHtml = $this->get(Appointments::getUrl(panel: 'physio'))->getContent();
    expect($appointmentHtml)->toContain('appointmentDraftCancel($wire)');

    $patientHtml = $this->get(PatientsList::getUrl(panel: 'physio'))->getContent();
    expect($patientHtml)->toContain('addPatientDraftCancel(addPatientWire())');

    $sessionHtml = $this->get(draftPhase2CaseDetailUrl($patient, $case))->getContent();
    expect($sessionHtml)->toContain('window.theralinkModalDraftApplySessionDefaults(wire);')
        ->toContain('wire.closeSessionModal();');
});

it('cleans up correctly after successful submit across all five create forms', function (): void {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Storage::fake('r2');
    config(['livewire.temporary_file_upload.disk' => 'local']);

    $user = draftPhase2Therapist('draft-submit@example.com');
    $patient = draftPhase2Patient((int) $user->id);
    $case = draftPhase2Case($patient);

    $this->actingAs($user);

    Livewire::test(Exercises::class)
        ->set('createData', [
            'name' => 'Draft Restore Exercise',
            'desc' => 'Exercise desc',
            'instructions' => 'Exercise instructions',
            'video_url' => '',
            'target_munscle' => 'Not specified',
            'body_area' => 'shoulder',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => '',
            'is_active' => true,
        ])
        ->set('createDocuments', [draftPhase2CreateExercisePng()])
        ->call('submitCreateExercise')
        ->assertDispatched('close-create-exercise-modal')
        ->assertSet('createData.name', '')
        ->assertSet('createDocuments', []);

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
    ])
        ->test(PatientProfile::class)
        ->set('caseForm.title', 'Draft Restore Case')
        ->set('caseForm.body_area', 'Knee')
        ->set('caseForm.injury_type', 'Acute')
        ->set('caseForm.severity', 'moderate')
        ->set('caseForm.cause', 'Sport')
        ->set('caseForm.injury_date', '2026-06-02')
        ->set('caseForm.diagnose', 'ACL sprain')
        ->set('caseForm.notes', 'Case notes')
        ->call('createCase')
        ->assertDispatched('close-create-case-modal')
        ->assertSet('caseForm.title', '')
        ->assertSet('caseForm.body_area', '')
        ->assertSet('caseForm.injury_date', now()->toDateString());

    Livewire::test(AppointmentBookingModal::class)
        ->call('openSlideover')
        ->set('selectedPatientId', $patient->id)
        ->set('newDate', '2026-08-20')
        ->set('newTimeHour', '2')
        ->set('newTimeMinute', '15')
        ->set('newTimePeriod', 'PM')
        ->set('newDuration', '45')
        ->set('newType', AppointmentType::Initial->value)
        ->set('newLocationType', AppointmentLocationType::Clinic->value)
        ->set('newNotes', 'Draft appointment')
        ->call('saveAppointment')
        ->assertDispatched('close-appointment-modal')
        ->assertSet('showSlideover', false)
        ->assertSet('selectedPatientId', 0)
        ->assertSet('newPatient', '');

    Livewire::test(PhysioPatientModal::class)
        ->call('openAddModal')
        ->call('createPatientDirectly', [
            'phone' => '+96170123456',
            'firstName' => 'Draft',
            'lastName' => 'Patient',
            'middleName' => '',
            'dob' => '1995-01-01',
            'gender' => 'male',
            'email' => 'draft-patient@example.com',
            'hasGuardian' => false,
            'isClinicPatient' => true,
            'isPrivatePatient' => false,
            'guardianFirstName' => '',
            'guardianLastName' => '',
            'guardianPhone' => '',
            'guardianRelationship' => '',
        ])
        ->assertDispatched('close-add-patient-modal')
        ->assertSet('addForm_firstName', '')
        ->assertSet('addForm_phone', '')
        ->assertSet('searchState', 'idle');

    Livewire::withQueryParams([
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ])
        ->test(PatientCaseDetail::class)
        ->call('openSessionModal')
        ->set('sessionForm_date', '2026-08-20')
        ->set('sessionForm_duration', 55)
        ->set('sessionForm_notes', 'Draft session notes')
        ->call('createSession')
        ->assertSet('showSessionModal', false)
        ->assertNotified();
});

function draftPhase2ScriptPath(string $file): string
{
    return 'js/filament/filament/'.$file;
}

function draftPhase2AssertHasNavigateOnceScript(string $html, string $file): void
{
    $path = draftPhase2ScriptPath($file);

    expect($html)->toContain($path)
        ->toMatch('/<script(?=[^>]*data-navigate-once)[^>]*src="[^"]*'.preg_quote($path, '/').'/');
}

it('does not load exercises.js or modal-draft.js on non-consumer physio pages', function (): void {
    $user = draftPhase2Therapist('draft-scoped-absent@example.com');

    $this->actingAs($user);

    foreach ([
        Dashboard::getUrl(panel: 'physio'),
    ] as $url) {
        $html = $this->get($url)->assertOk()->getContent();

        expect($html)->not->toContain(draftPhase2ScriptPath('exercises.js'))
            ->not->toContain(draftPhase2ScriptPath('modal-draft.js'))
            ->toContain('clearAll() {')
            ->toContain("Alpine.store('formDrafts')?.clearAll();");
    }
});

it('loads modal-draft.js on consumer pages and both scripts in order on exercise pages', function (): void {
    $user = draftPhase2Therapist('draft-scoped-present@example.com');
    $patient = draftPhase2Patient((int) $user->id);
    $case = draftPhase2Case($patient);

    $exercise = Exercise::query()->create([
        'name' => 'Scoped Script Detail',
        'desc' => 'd',
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    $modalDraftConsumers = [
        Exercises::getUrl(panel: 'physio'),
        ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio'),
        Appointments::getUrl(panel: 'physio'),
        PatientsList::getUrl(panel: 'physio'),
        draftPhase2PatientProfileUrl($patient),
        draftPhase2CaseDetailUrl($patient, $case),
        PatientSubjectiveInfo::getUrl([
            'patient_id' => EncryptedId::encode((int) $patient->id),
        ], panel: 'physio'),
        PatientAppointmentsChain::getUrl([
            'patient_id' => EncryptedId::encode((int) $patient->id),
        ], panel: 'physio'),
        Settings::getUrl(panel: 'physio'),
        IncomeStatement::getUrl(panel: 'physio'),
        Subscription::getUrl(panel: 'physio'),
    ];

    foreach ($modalDraftConsumers as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        draftPhase2AssertHasNavigateOnceScript($html, 'modal-draft.js');
    }

    foreach ([
        Exercises::getUrl(panel: 'physio'),
        ExerciseDetails::getUrl(['exercise' => (int) $exercise->getKey()], panel: 'physio'),
    ] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        draftPhase2AssertHasNavigateOnceScript($html, 'exercises.js');

        $modalDraftPos = strpos($html, draftPhase2ScriptPath('modal-draft.js'));
        $exercisesPos = strpos($html, draftPhase2ScriptPath('exercises.js'));

        expect($modalDraftPos)->toBeInt()
            ->and($exercisesPos)->toBeInt()
            ->and($modalDraftPos)->toBeLessThan($exercisesPos);
    }

    $patientsHtml = $this->get(PatientsList::getUrl(panel: 'physio'))->assertOk()->getContent();
    expect($patientsHtml)->not->toContain(draftPhase2ScriptPath('exercises.js'));
});
