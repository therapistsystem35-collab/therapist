<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\CaseSessionPanel;
use App\Filament\Physio\Patients\Pages\PatientAppointmentsChain;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCaseDocuments;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Patients\Pages\PatientFolder;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Livewire\Livewire;

it('shows only the therapists next future scheduled visit on patient list cards', function (): void {
    $this->travelTo(now()->setDate(2026, 9, 10)->setTime(12, 0));
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patient = makePatient((int) $therapist->id);
    $other = User::factory()->therapist()->create();
    foreach ([['11:00', 'scheduled', $therapist->id], ['12:30', 'scheduled', $other->id], ['13:00', 'cancelled', $therapist->id], ['14:00', 'scheduled', $therapist->id], ['15:00', 'scheduled', $therapist->id]] as [$time, $status, $owner]) {
        AppointmentSchedule::factory()->create(['patient_id' => $patient->id, 'therapist_id' => $owner, 'date' => '2026-09-10', 'time' => $time, 'status' => $status]);
    }
    $this->actingAs($therapist);
    $row = app(IPatientRepository::class)->listForTherapist((int) $therapist->id)->first();
    expect(substr((string) $row->next_appointment_at, 0, 16))->toBe('2026-09-10 14:00');
});

it('exposes mobile patient list markers on the patients page', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    makePatient((int) $therapist->id);
    $this->actingAs($therapist);

    $this->get(PatientsList::getUrl(panel: 'physio'))
        ->assertOk()
        ->assertSee('data-physio-patient-flow', false)
        ->assertSee('patient-mobile-filter-toggle', false)
        ->assertSee('physio-patients-mobile-list', false)
        ->assertSee('patient-mobile-card', false)
        ->assertSee('patient-mobile-card__cta', false);
});

it('exposes patient-flow shell and record nav on patient folder', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patient = makePatient((int) $therapist->id);
    $this->actingAs($therapist);

    $url = PatientFolder::getUrl([
        'patient_id' => EncryptedId::encode((int) $patient->id),
    ], panel: 'physio');

    $this->get($url)
        ->assertOk()
        ->assertSee('data-physio-patient-flow', false)
        ->assertSee('Patient record sections', false)
        ->assertSee('patient-mobile-table', false)
        ->assertSee('patient-folder-page', false);
});

it('keeps patient context and navigation available throughout the record', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create();
    MedicalHistory::factory()->chronic()->create(['user_id' => $patient->user_id, 'chronic_disease' => 'Example long condition name']);
    $this->actingAs($therapist);
    $params = ['patient_id' => EncryptedId::encode((int) $patient->id), 'case_id' => EncryptedId::encode((int) $case->id)];
    foreach ([PatientProfile::class, PatientMedicalHistory::class, PatientSubjectiveInfo::class, PatientAppointmentsChain::class, PatientCaseDetail::class, PatientCaseDocuments::class] as $page) {
        $response = $this->get($page::getUrl($params, panel: 'physio'))->assertOk();
        $response->assertSee('data-physio-patient-flow', false)->assertSee('Patient record sections')->assertSee('History')->assertSee('Intake');
    }
});

it('renders editable exercise fields and removal confirmation in the responsive session record', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patient = makePatient((int) $therapist->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $therapist->id]);
    $exercise = SessionExercise::factory()->create(['session_id' => $session->id]);
    $this->actingAs($therapist);
    $component = Livewire::test(CaseSessionPanel::class, ['patientId' => $patient->id, 'caseId' => $case->id, 'sessionId' => $session->id]);
    $component->call('editExercise', $exercise->id)->assertSee('data-label="Sets"', false)->assertSee('exerciseEditForm_sets', false);
    $component->call('cancelEditExercise')->call('confirmRemoveExercise', $exercise->id)->assertSee('from this session?')->assertSee('cancelRemoveExercise', false);
    expect($component->html())->not->toContain('psd-exercises-table hidden md:table');
});
