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

it('saveCaseReferral persists referral reason fields to patients without writing injuries referral columns', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Legacy Referrer',
        'note' => 'Legacy note',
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
        'referred_by_dr' => 'Stale injury referrer',
        'chief_complaint' => 'Stale injury complaint',
        'activities_personal' => 'Keep case activities',
    ]);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseReferralEdit_reffered_by', 'Dr. Patient Level')
        ->set('caseReferralEdit_referred_date', '2026-08-01')
        ->set('caseReferralEdit_note', 'Shared chief complaint')
        ->set('caseReferralEdit_pmh', 'Shared PMH')
        ->set('caseReferralEdit_family_history', 'Shared family history')
        ->set('caseReferralEdit_general_health_status', 'Shared GHS')
        ->set('caseReferralEdit_referral_medication', 'Shared referral medication')
        ->set('caseReferralEdit_diagnosis', 'Shared referral diagnosis')
        ->call('saveCaseReferral')
        ->assertHasNoErrors();

    $patient->refresh();
    $case->refresh();
    $medication->refresh();

    expect($patient->reffered_by)->toBe('Dr. Patient Level')
        ->and($patient->referred_date?->format('Y-m-d'))->toBe('2026-08-01')
        ->and($patient->note)->toBe('Shared chief complaint')
        ->and($patient->pmh)->toBe('Shared PMH')
        ->and($patient->family_history)->toBe('Shared family history')
        ->and($patient->general_health_status)->toBe('Shared GHS')
        ->and($patient->referral_medication)->toBe('Shared referral medication')
        ->and($patient->diagnosis)->toBe('Shared referral diagnosis')
        ->and($case->referred_by_dr)->toBe('Stale injury referrer')
        ->and($case->chief_complaint)->toBe('Stale injury complaint')
        ->and($case->activities_personal)->toBe('Keep case activities')
        ->and($medication->medicationm_name)->toBe('Keep chronic medication row')
        ->and($medication->dosage)->toBe('5 mg')
        ->and($medication->frequency)->toBe('daily');

    $raw = DB::table('patients')->where('id', $patient->id)->value('referral_medication');
    expect($raw)->not->toBe('Shared referral medication')
        ->and(str_starts_with((string) $raw, 'eyJ'))->toBeTrue();
});

it('saveCaseActivities persists only case-scoped activities columns on injuries', function (): void {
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
        ->and($patient->reffered_by)->toBe('Patient referrer')
        ->and($patient->note)->toBe('Patient note')
        ->and($patient->activities_personal)->toBe('Legacy patient activities');
});

it('shows the same patient-level referral on two cases while activities remain case-specific', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Dr. Shared',
        'note' => 'Shared complaint',
    ])->save();

    $caseA = Injury::factory()->forPatient($patient)->create([
        'title' => 'Case Alpha',
        'activities_personal' => 'Alpha activities',
    ]);
    $caseB = Injury::factory()->forPatient($patient)->create([
        'title' => 'Case Beta',
        'activities_personal' => 'Beta activities',
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $caseA))
        ->test(PatientCaseDetail::class)
        ->assertSee('Dr. Shared')
        ->assertSee('Shared complaint')
        ->assertSee('Alpha activities');

    Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $caseB))
        ->test(PatientCaseDetail::class)
        ->assertSee('Dr. Shared')
        ->assertSee('Shared complaint')
        ->assertSee('Beta activities')
        ->assertDontSee('Alpha activities');
});

it('editing referral from one case updates what the other case displays', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);

    $caseA = Injury::factory()->forPatient($patient)->create(['title' => 'Case A']);
    $caseB = Injury::factory()->forPatient($patient)->create(['title' => 'Case B']);

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $caseA))
        ->set('caseReferralEdit_reffered_by', 'Dr. From Case A')
        ->set('caseReferralEdit_note', 'Updated from case A')
        ->set('caseReferralEdit_referral_medication', 'Updated medication from case A')
        ->call('saveCaseReferral')
        ->assertHasNoErrors();

    Livewire::withQueryParams(caseDetailReferralQueryParams($patient, $caseB))
        ->test(PatientCaseDetail::class)
        ->assertSee('Dr. From Case A')
        ->assertSee('Updated from case A')
        ->assertSee('Updated medication from case A');
});

it('saveCaseReferral rejects referred-by longer than 255 characters without persisting', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Keep Referrer',
        'note' => 'Keep complaint',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseReferralEdit_reffered_by', str_repeat('a', 256))
        ->set('caseReferralEdit_note', 'Keep complaint')
        ->call('saveCaseReferral')
        ->assertHasErrors(['caseReferralEdit_reffered_by']);

    $fresh = $patient->fresh();
    expect($fresh->reffered_by)->toBe('Keep Referrer')
        ->and($fresh->note)->toBe('Keep complaint');
});

it('saveCaseReferral rejects chief complaint longer than 5000 characters without persisting', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Keep Referrer',
        'note' => 'Keep complaint',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseReferralEdit_reffered_by', 'Keep Referrer')
        ->set('caseReferralEdit_note', str_repeat('b', 5001))
        ->call('saveCaseReferral')
        ->assertHasErrors(['caseReferralEdit_note']);

    $fresh = $patient->fresh();
    expect($fresh->reffered_by)->toBe('Keep Referrer')
        ->and($fresh->note)->toBe('Keep complaint');
});

it('saveCaseReferral rejects a future referral date without persisting', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Keep Referrer',
        'referred_date' => '2026-01-15',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($user);

    Livewire::test(PatientCaseFieldModals::class, caseDetailReferralFieldModalsParams($patient, $case))
        ->set('caseReferralEdit_reffered_by', 'Keep Referrer')
        ->set('caseReferralEdit_referred_date', now()->addDay()->format('Y-m-d'))
        ->call('saveCaseReferral')
        ->assertHasErrors(['caseReferralEdit_referred_date']);

    expect($patient->fresh()->referred_date?->format('Y-m-d'))->toBe('2026-01-15');
});

it('renders reason for referral and activities with shared referral edit actions', function (): void {
    $user = caseDetailReferralPhysio();
    $patient = makePatient((int) $user->id);
    $patient->forceFill([
        'reffered_by' => 'Dr. Combined Card',
        'note' => 'Combined chief complaint',
        'family_history' => 'Combined family history',
        'diagnosis' => 'Combined referral diagnosis',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create();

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
    $patient->forceFill([
        'reffered_by' => 'Dr. Modal',
        'note' => 'Modal complaint',
        'general_health_status' => 'Modal GHS',
        'referral_medication' => 'Modal medication',
        'diagnosis' => 'Modal diagnosis',
    ])->save();

    $case = Injury::factory()->forPatient($patient)->create();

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
