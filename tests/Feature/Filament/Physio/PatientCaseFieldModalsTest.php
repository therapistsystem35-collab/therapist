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

        $caseAttrs = [];
        if ($notes !== null) {
            $caseAttrs['notes'] = $notes;
        }

        $case = $caseFactory->create($caseAttrs);

        return [$user, $patient, $case];
    }

    it('mounts with patient and case ids for authenticated therapist', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture();
        actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'encryptedPatientId' => EncryptedId::encode($patient->id),
        ])
            ->assertOk()
            ->assertSet('patientId', $patient->id)
            ->assertSet('caseId', $case->id);
    });

    it('handles open-edit-case-notes and saves notes with case-updated', function (): void {
        [$user, $patient, $case] = caseFieldModalsFixture(notes: 'Old notes');
        actingAs($user);

        Livewire::test(PatientCaseFieldModals::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'encryptedPatientId' => EncryptedId::encode($patient->id),
        ])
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

        Livewire::test(PatientCaseFieldModals::class, [
            'patientId' => $patient->id,
            'caseId' => $case->id,
            'encryptedPatientId' => EncryptedId::encode($patient->id),
        ])
            ->set('caseFieldEdit_notes', 'Should not save')
            ->call('saveCaseNotes')
            ->assertDispatched('close-edit-case-notes-modal');

        expect($case->fresh()->notes)->toBe('Locked');
    });
});
