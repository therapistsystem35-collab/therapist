<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\PatientCaseFieldModals;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function caseDetailReferralPhysio(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function caseDetailReferralQueryParams(object $patient, object $case): array
{
    return [
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
    ];
}

/**
 * @return array{patientId: int, caseId: int, encryptedPatientId: string}
 */
function caseDetailReferralFieldModalsParams(object $patient, object $case): array
{
    return [
        'patientId' => (int) $patient->id,
        'caseId' => (int) $case->id,
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
    ];
}

it('saveCaseReferral persists referral fields to the case without writing patient referral columns', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Legacy Referrer',
        'note' => 'Legacy note',
        'diagnosis' => 'Legacy diagnosis',
        'family_history' => 'Legacy family history',
        'referral_medication' => 'Legacy medication',
    ])->save();
    $medication = MedicationHistory::query()->create([
        'user_id' => (int) $patient->user_id,
        'medicationm_name' => 'Keep chronic medication row',
        'dosage' => '5 mg',
        'frequency' => 'daily',
        'start_date' => '2026-01-01',
        'end_date' => null,
    ]);

    $case = Injury::factory()->forPatient($patient)->create([
        'activities_personal' => 'Keep case activities',
        'activities_leisure' => 'Keep case leisure',
    ]);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseReferralEdit_reffered_by', 'Dr. Case Level')
        ->set('caseReferralEdit_referred_date', '2026-08-01')
        ->set('caseReferralEdit_note', 'Case chief complaint')
        ->set('caseReferralEdit_pmh', 'Case PMH')
        ->set('caseReferralEdit_family_history', 'Case family history')
        ->set('caseReferralEdit_general_health_status', 'Case GHS')
        ->set('caseReferralEdit_referral_medication', 'Case referral medication')
        ->set('caseReferralEdit_diagnosis', 'Case referral diagnosis')
        ->call('saveCaseReferral')
        ->assertHasNoErrors()
        ->assertDispatched('case-updated');

    $patient->refresh();
    $case->refresh();
    $medication->refresh();

    expect($case->referred_by_dr)->toBe('Dr. Case Level')
        ->and($case->date_of_referral?->format('Y-m-d'))->toBe('2026-08-01')
        ->and($case->chief_complaint)->toBe('Case chief complaint')
        ->and($case->past_medical_history)->toBe('Case PMH')
        ->and($case->family_history)->toBe('Case family history')
        ->and($case->general_health_status)->toBe('Case GHS')
        ->and($case->referral_medication)->toBe('Case referral medication')
        ->and($case->referral_diagnosis)->toBe('Case referral diagnosis')
        ->and($case->activities_personal)->toBe('Keep case activities')
        ->and($case->activities_leisure)->toBe('Keep case leisure')
        ->and($patient->reffered_by)->toBe('Legacy Referrer')
        ->and($patient->note)->toBe('Legacy note')
        ->and($patient->diagnosis)->toBe('Legacy diagnosis')
        ->and($patient->family_history)->toBe('Legacy family history')
        ->and($patient->referral_medication)->toBe('Legacy medication')
        ->and($medication->medicationm_name)->toBe('Keep chronic medication row')
        ->and($medication->dosage)->toBe('5 mg')
        ->and($medication->frequency)->toBe('daily');

    $raw = DB::table('injuries')->where('id', $case->id)->value('referral_medication');
    expect($raw)->not->toBe('Case referral medication')
        ->and(str_starts_with((string) $raw, 'eyJ'))->toBeTrue();
});

it('saveCaseReferral blanks become null on the case', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Dr. Old',
        'chief_complaint' => 'Old complaint',
        'referral_diagnosis' => 'Old diagnosis',
    ]);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->call('openEditCaseReferral')
        ->assertSet('caseReferralEdit_reffered_by', 'Dr. Old')
        ->assertSet('caseReferralEdit_note', 'Old complaint')
        ->assertSet('caseReferralEdit_diagnosis', 'Old diagnosis')
        ->set('caseReferralEdit_reffered_by', '   ')
        ->set('caseReferralEdit_note', '')
        ->call('saveCaseReferral')
        ->assertHasNoErrors();

    $case->refresh();

    expect($case->referred_by_dr)->toBeNull()
        ->and($case->chief_complaint)->toBeNull()
        ->and($case->referral_diagnosis)->toBe('Old diagnosis');
});

it('saveCaseActivities persists only activities and keeps the case referral fields', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Patient referrer',
        'note' => 'Patient note',
        'activities_personal' => 'Legacy patient activities',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Injury referrer',
        'chief_complaint' => 'Injury complaint',
        'referral_diagnosis' => 'Injury referral diagnosis',
        'family_history' => 'Injury family history',
        'referral_medication' => 'Injury referral medication',
        'activities_personal' => null,
        'activities_work' => null,
        'activities_devices' => null,
    ]);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseActivitiesEdit_activities_personal', 'Case A personal')
        ->set('caseActivitiesEdit_activities_work', 'Case A work')
        ->set('caseActivitiesEdit_activities_leisure', 'Case A leisure')
        ->set('caseActivitiesEdit_activities_devices', 'Case A devices')
        ->call('saveCaseActivities')
        ->assertHasNoErrors();

    $patient->refresh();
    $case->refresh();

    expect($case->activities_personal)->toBe('Case A personal')
        ->and($case->activities_work)->toBe('Case A work')
        ->and($case->activities_leisure)->toBe('Case A leisure')
        ->and($case->activities_devices)->toBe('Case A devices')
        ->and($case->referred_by_dr)->toBe('Injury referrer')
        ->and($case->chief_complaint)->toBe('Injury complaint')
        ->and($case->referral_diagnosis)->toBe('Injury referral diagnosis')
        ->and($case->family_history)->toBe('Injury family history')
        ->and($case->referral_medication)->toBe('Injury referral medication')
        ->and($patient->reffered_by)->toBe('Patient referrer')
        ->and($patient->note)->toBe('Patient note')
        ->and($patient->activities_personal)->toBe('Legacy patient activities');
});

it('shows each case its own referral and ignores legacy patient referral columns', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Dr. Legacy Patient',
        'note' => 'Legacy patient complaint',
    ])->save();

    $caseA = Injury::factory()->forPatient($patient)->create([
        'title' => 'Case Alpha',
        'referred_by_dr' => 'Dr. Alpha',
        'chief_complaint' => 'Alpha complaint',
        'activities_personal' => 'Alpha activities',
    ]);
    $caseB = Injury::factory()->forPatient($patient)->create([
        'title' => 'Case Beta',
        'referred_by_dr' => 'Dr. Beta',
        'chief_complaint' => 'Beta complaint',
        'activities_personal' => 'Beta activities',
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $caseA))
        ->test(PatientCaseDetail::class)
        ->assertSee('Dr. Alpha')
        ->assertSee('Alpha complaint')
        ->assertSee('Alpha activities')
        ->assertDontSee('Dr. Beta')
        ->assertDontSee('Dr. Legacy Patient')
        ->assertDontSee('Legacy patient complaint');

    Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $caseB))
        ->test(PatientCaseDetail::class)
        ->assertSee('Dr. Beta')
        ->assertSee('Beta complaint')
        ->assertSee('Beta activities')
        ->assertDontSee('Dr. Alpha')
        ->assertDontSee('Alpha activities');
});

it('editing referral on case A does not change case B or the patient', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Dr. Legacy',
        'note' => 'Legacy complaint',
        'referral_medication' => 'Legacy medication',
    ])->save();

    $caseA = Injury::factory()->forPatient($patient)->create(['title' => 'Case A']);
    $caseB = Injury::factory()->forPatient($patient)->create([
        'title' => 'Case B',
        'referred_by_dr' => 'Dr. Case B',
        'chief_complaint' => 'Case B complaint',
    ]);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $caseA))
        ->set('caseReferralEdit_reffered_by', 'Dr. From Case A')
        ->set('caseReferralEdit_note', 'Updated from case A')
        ->set('caseReferralEdit_referral_medication', 'Updated medication from case A')
        ->call('saveCaseReferral')
        ->assertHasNoErrors();

    expect($caseA->fresh()->referred_by_dr)->toBe('Dr. From Case A')
        ->and($caseA->fresh()->referral_medication)->toBe('Updated medication from case A')
        ->and($caseB->fresh()->referred_by_dr)->toBe('Dr. Case B')
        ->and($caseB->fresh()->chief_complaint)->toBe('Case B complaint')
        ->and($caseB->fresh()->referral_medication)->toBeNull()
        ->and($patient->fresh()->reffered_by)->toBe('Dr. Legacy')
        ->and($patient->fresh()->note)->toBe('Legacy complaint')
        ->and($patient->fresh()->referral_medication)->toBe('Legacy medication');

    Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $caseB))
        ->test(PatientCaseDetail::class)
        ->assertSee('Dr. Case B')
        ->assertDontSee('Dr. From Case A')
        ->assertDontSee('Updated from case A')
        ->assertDontSee('Updated medication from case A');
});

it('saveCaseReferral rejects referred-by longer than 255 characters without persisting', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Keep Referrer',
        'chief_complaint' => 'Keep complaint',
    ]);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseReferralEdit_reffered_by', str_repeat('a', 256))
        ->set('caseReferralEdit_note', 'Changed complaint')
        ->call('saveCaseReferral')
        ->assertHasErrors(['caseReferralEdit_reffered_by']);

    $fresh = $case->fresh();
    expect($fresh->referred_by_dr)->toBe('Keep Referrer')
        ->and($fresh->chief_complaint)->toBe('Keep complaint');
});

it('saveCaseReferral rejects chief complaint longer than 5000 characters without persisting', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Keep Referrer',
        'chief_complaint' => 'Keep complaint',
    ]);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseReferralEdit_reffered_by', 'Changed Referrer')
        ->set('caseReferralEdit_note', str_repeat('b', 5001))
        ->call('saveCaseReferral')
        ->assertHasErrors(['caseReferralEdit_note']);

    $fresh = $case->fresh();
    expect($fresh->referred_by_dr)->toBe('Keep Referrer')
        ->and($fresh->chief_complaint)->toBe('Keep complaint');
});

it('saveCaseReferral rejects a future referral date without persisting', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Keep Referrer',
        'date_of_referral' => '2026-01-15',
    ]);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseReferralEdit_reffered_by', 'Keep Referrer')
        ->set('caseReferralEdit_referred_date', now()->addDay()->format('Y-m-d'))
        ->call('saveCaseReferral')
        ->assertHasErrors(['caseReferralEdit_referred_date']);

    expect($case->fresh()->date_of_referral?->format('Y-m-d'))->toBe('2026-01-15');
});

it('renders reason for referral and activities with shared referral edit actions', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Dr. Combined Card',
        'chief_complaint' => 'Combined chief complaint',
        'family_history' => 'Combined family history',
        'referral_diagnosis' => 'Combined referral diagnosis',
    ]);

    $this->actingAs($user);

    $component = Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $case))
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->assertSee('Reason for Referral')
        ->assertSee('Dr. Combined Card')
        ->assertSee('Combined chief complaint')
        ->assertSee('Combined family history')
        ->assertSee('Combined referral diagnosis')
        ->assertDontSee('Edit reason for referral')
        ->assertDontSee('No referral reason details')
        ->assertDontSee('Reason For Referral');

    $html = $component->html();

    // Card label + preview title on the page; modal copy lives on PatientCaseFieldModals.
    expect(substr_count($html, 'aria-label="Edit referral"'))->toBe(1)
        ->and(substr_count($html, 'aria-label="View full referral"'))->toBe(1)
        ->and(substr_count($html, 'aria-label="Edit activities"'))->toBe(1)
        ->and(substr_count($html, 'Reason for Referral'))->toBe(2);
});

it('renders referral and assessment labels plus one merged referral modal group with all 8 fields', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Dr. Modal',
        'chief_complaint' => 'Modal complaint',
        'general_health_status' => 'Modal GHS',
        'referral_medication' => 'Modal medication',
        'referral_diagnosis' => 'Modal diagnosis',
    ]);

    $this->actingAs($user);

    $component = Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $case))
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->assertSee('Referral & Assessment')
        ->assertSeeHtml('aria-label="Toggle Referral and Assessment"')
        ->assertSee('Modal medication');

    $html = $component->html();

    expect(substr_count($html, 'Reason for Referral'))->toBe(2);

    $component
        ->assertSee('Reason for Referral')
        ->assertSeeHtmlInOrder([
            'Reason for Referral',
            'Activities',
            'Assessment templates',
        ]);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->assertSee('apply to this case only')
        ->assertDontSee('across all cases')
        ->assertSeeHtmlInOrder([
            'Referred by Dr.',
            'Date of referral',
            'Referral Diagnosis',
            'Chief Complaint',
            'Past Medical History',
            'Family History',
            'General Health Status',
            'Medication',
        ]);
});

it('renders assessment template rows with fill view edit and delete actions on case detail', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $case = Injury::factory()->forPatient($patient)->create();

    $filledTemplate = \App\Domains\Templates\Models\Template::query()->create([
        'user_id' => $user->id,
        'name' => 'Pain Assessment',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);
    $unfilledTemplate = \App\Domains\Templates\Models\Template::query()->create([
        'user_id' => $user->id,
        'name' => 'ROM & Strength Assessment',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
        'is_active' => true,
    ]);

    \App\Domains\Templates\Models\FormEntry::query()->create([
        'template_id' => $filledTemplate->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $user->id,
        'assigned_at' => now()->subDay(),
        'filled_at' => now()->subHour(),
        'is_active' => true,
    ]);
    \App\Domains\Templates\Models\FormEntry::query()->create([
        'template_id' => $unfilledTemplate->id,
        'patient_user_id' => $patient->user_id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $user->id,
        'assigned_at' => now(),
        'filled_at' => null,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $case))
        ->test(PatientCaseDetail::class)
        ->assertSuccessful()
        ->assertSee('Assessment templates')
        ->assertDontSee('View all')
        ->assertSee('Pain Assessment')
        ->assertSee('ROM & Strength Assessment')
        ->assertSee('Last filled')
        ->assertSee('Not yet filled')
        ->assertSeeHtml('at-badge--filled')
        ->assertSeeHtml('at-badge--pending')
        ->assertSeeHtml('wire:click="openViewTemplateModal')
        ->assertSeeHtml('wire:click="openFillTemplateModal')
        ->assertSeeHtml('wire:click="confirmRemoveAssignedTemplate');
});
