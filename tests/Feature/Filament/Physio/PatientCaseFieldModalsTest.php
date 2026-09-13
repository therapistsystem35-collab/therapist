<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\PatientCaseFieldModals;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

describe('PatientCaseFieldModals standalone component', function () {

    /**
     * @return array{0: User, 1: Patient, 2: Injury}
     */
    function caseFieldModalsFixture(string $status = 'active', ?string $notes = null): array
    {
        $user = User::factory()->therapist()->create([
            'email' => 'case-field-modal-'.uniqid().'@theralink.test',
        ]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $patientUser = User::factory()->patient()->create();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $user->id,
        ]);

        $caseFactory = Injury::factory()->forPatient($patient);
        if ($status === 'closed') {
            $caseFactory = $caseFactory->closed();
        }

        $caseAttrs = [
            'injury_date' => now()->subMonth()->format('Y-m-d'),
        ];
        if ($notes !== null) {
            $caseAttrs['notes'] = $notes;
        }

        $case = $caseFactory->create($caseAttrs);

        return [$user, $patient, $case];
    }

    /**
     * @return array{patientId: int, caseId: int, encryptedPatientId: string}
     */
    function caseFieldModalsMountParams(Patient $patient, Injury $case): array
    {
        return [
            'patientId' => (int) $patient->id,
            'caseId' => (int) $case->id,
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ];
    }

    it('mounts with patient and case ids for authenticated therapist', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture();
        actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, caseFieldModalsMountParams($patient, $case))
            ->assertOk()
            ->assertSet('patientId', $patient->id)
            ->assertSet('caseId', $case->id);
    });

    it('handles open-edit-case-notes and saves notes with case-updated', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture(notes: 'Old notes');
        actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, caseFieldModalsMountParams($patient, $case))
            ->dispatch('open-edit-case-notes')
            ->assertSet('caseFieldEdit_notes', 'Old notes')
            ->set('caseFieldEdit_notes', 'Updated from child modal')
            ->call('saveCaseNotes')
            ->assertHasNoErrors()
            ->assertDispatched('close-edit-case-notes-modal')
            ->assertDispatched('case-updated');

        expect($case->fresh()->notes)->toBe('Updated from child modal');
    });

    it('rejects notes save on a closed case', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture(status: 'closed', notes: 'Locked');
        actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, caseFieldModalsMountParams($patient, $case))
            ->set('caseFieldEdit_notes', 'Should not save')
            ->call('saveCaseNotes')
            ->assertDispatched('close-edit-case-notes-modal');

        expect($case->fresh()->notes)->toBe('Locked');
    });

    it('saves case info and dispatches case-updated', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture();
        actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, caseFieldModalsMountParams($patient, $case))
            ->call('editCaseInfo')
            ->set('caseEdit_diagnose', 'Updated diagnose')
            ->set('caseEdit_severity', 'moderate')
            ->call('saveCaseInfo')
            ->assertHasNoErrors()
            ->assertDispatched('close-edit-case-modal')
            ->assertDispatched('case-updated');

        expect($case->fresh()->diagnose)->toBe('Updated diagnose');
    });

    it('saves referral and activities through field-modal methods', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture();
        actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, caseFieldModalsMountParams($patient, $case))
            ->set('caseReferralEdit_reffered_by', 'Dr. Island')
            ->set('caseReferralEdit_note', 'Island chief complaint')
            ->call('saveCaseReferral')
            ->assertHasNoErrors()
            ->assertDispatched('case-updated')
            ->set('caseActivitiesEdit_activities_personal', 'Island personal')
            ->call('saveCaseActivities')
            ->assertHasNoErrors()
            ->assertDispatched('case-updated');

        expect($patient->fresh()->reffered_by)->toBe('Dr. Island')
            ->and($patient->fresh()->note)->toBe('Island chief complaint')
            ->and($case->fresh()->activities_personal)->toBe('Island personal');
    });

    it('closes and reopens a case from the island', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture();
        actingAs($user);

        $closeDate = now()->format('Y-m-d');

        Livewire::test(PatientCaseFieldModals::class, caseFieldModalsMountParams($patient, $case))
            ->set('closeCaseForm_end_date', $closeDate)
            ->call('closeCase')
            ->assertDispatched('close-close-case-modal')
            ->assertDispatched('case-updated');

        expect($case->fresh()->status)->toBe('closed')
            ->and($case->fresh()->end_date?->format('Y-m-d'))->toBe($closeDate);

        Livewire::test(PatientCaseFieldModals::class, caseFieldModalsMountParams($patient, $case->fresh()))
            ->call('reopenCase')
            ->assertDispatched('case-updated');

        expect($case->fresh()->status)->toBe('active')
            ->and($case->fresh()->end_date)->toBeNull();
    });

    it('handles open-close-case and open-edit-case events', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture();
        actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, caseFieldModalsMountParams($patient, $case))
            ->dispatch('open-close-case')
            ->assertSet('closeCaseForm_end_date', now()->format('Y-m-d'))
            ->dispatch('open-edit-case')
            ->assertSet('caseEdit_status', 'active');
    });
});
