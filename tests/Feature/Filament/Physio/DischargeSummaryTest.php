<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use Livewire\Livewire;

function dischargeSummaryTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

describe('Discharge summary — display card', function (): void {
    it('does not show the card for an open case', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
            'discharge_summary' => null,
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->assertDontSee('id="discharge-summary-card"', false);
    });

    it('does not show the card for a closed case with a blank summary', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'discharge_summary' => null,
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->assertDontSee('id="discharge-summary-card"', false);
    });

    it('shows the card for a closed case with a summary', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'discharge_summary' => 'Patient regained full strength; cleared for normal activity.',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->assertSuccessful()
            ->assertSee('id="discharge-summary-card"', false)
            ->assertSee('Patient regained full strength; cleared for normal activity.');
    });
});

describe('Discharge summary — edited like Notes on the case detail page', function (): void {
    it('is settable through the standard Edit Case form while the case is open', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('editCaseInfo')
            ->set('caseEdit_discharge_summary', 'Progressing well, mid-course note.')
            ->call('saveCaseInfo')
            ->assertHasNoErrors();

        expect($case->fresh()->discharge_summary)->toBe('Progressing well, mid-course note.');
    });

    it('persists whatever was typed earlier when the case is closed without further edits', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
            'injury_date' => now()->subMonth(),
            'discharge_summary' => 'Set earlier during the case.',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->set('closeCaseForm_end_date', now()->format('Y-m-d'))
            ->call('closeCase')
            ->assertHasNoErrors();

        $fresh = $case->fresh();

        expect($fresh->status)->toBe('closed')
            ->and($fresh->discharge_summary)->toBe('Set earlier during the case.');
    });

    it('locks along with the rest of Case Info once the case is closed', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'discharge_summary' => 'Original discharge note.',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('editCaseInfo')
            ->assertDispatched('close-edit-case-modal')
            ->assertNotified()
            ->set('caseEdit_discharge_summary', 'Attempted edit on a closed case.')
            ->call('saveCaseInfo')
            ->assertDispatched('close-edit-case-modal')
            ->assertNotified();

        expect($case->fresh()->discharge_summary)->toBe('Original discharge note.');
    });

    it('survives a reopen without being cleared, since reopen passes the value through unchanged', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'discharge_summary' => 'Original discharge note.',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('reopenCase')
            ->assertNotified();

        $fresh = $case->fresh();

        expect($fresh->status)->toBe('active')
            ->and($fresh->discharge_summary)->toBe('Original discharge note.');
    });
});

describe('Case notes & discharge — dedicated field edit modals', function (): void {
    it('updates only notes through the notes field modal', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
            'notes' => 'Original notes.',
            'discharge_summary' => 'Keep this discharge text.',
            'diagnose' => 'ACL sprain',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openEditCaseNotes')
            ->set('caseFieldEdit_notes', 'Updated notes only.')
            ->call('saveCaseNotes')
            ->assertHasNoErrors()
            ->assertDispatched('close-edit-case-notes-modal');

        $fresh = $case->fresh();

        expect($fresh->notes)->toBe('Updated notes only.')
            ->and($fresh->discharge_summary)->toBe('Keep this discharge text.')
            ->and($fresh->diagnose)->toBe('ACL sprain');
    });

    it('updates only discharge summary through the discharge field modal', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
            'notes' => 'Keep these notes.',
            'discharge_summary' => 'Original discharge.',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openEditCaseDischargeSummary')
            ->set('caseFieldEdit_discharge_summary', 'Updated discharge only.')
            ->call('saveCaseDischargeSummary')
            ->assertHasNoErrors()
            ->assertDispatched('close-edit-case-discharge-modal');

        $fresh = $case->fresh();

        expect($fresh->discharge_summary)->toBe('Updated discharge only.')
            ->and($fresh->notes)->toBe('Keep these notes.');
    });

    it('rejects notes and discharge field edits when the case is closed', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'notes' => 'Locked notes.',
            'discharge_summary' => 'Locked discharge.',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams([
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
        ])
            ->test(PatientCaseDetail::class)
            ->call('openEditCaseNotes')
            ->assertDispatched('close-edit-case-notes-modal')
            ->set('caseFieldEdit_notes', 'Should not save.')
            ->call('saveCaseNotes')
            ->assertDispatched('close-edit-case-notes-modal')
            ->call('openEditCaseDischargeSummary')
            ->assertDispatched('close-edit-case-discharge-modal')
            ->set('caseFieldEdit_discharge_summary', 'Should not save.')
            ->call('saveCaseDischargeSummary')
            ->assertDispatched('close-edit-case-discharge-modal');

        $fresh = $case->fresh();

        expect($fresh->notes)->toBe('Locked notes.')
            ->and($fresh->discharge_summary)->toBe('Locked discharge.');
    });
});

describe('Discharge summary — edited like Notes on the patient profile quick-edit', function (): void {
    it('is settable through the cases-list quick-edit modal while the case is open', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
            'severity' => 'mild',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('openEditCase', (int) $case->id)
            ->set('caseForm.discharge_summary', 'Set from the quick-edit modal.')
            ->call('updateCase');

        expect($case->fresh()->discharge_summary)->toBe('Set from the quick-edit modal.');
    });

    it('can be set in the same submission that closes a case through the quick-edit modal', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
            'injury_date' => now()->subMonth(),
            'severity' => 'mild',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('openEditCase', (int) $case->id)
            ->set('caseForm.status', 'closed')
            ->set('caseForm.end_date', now()->format('Y-m-d'))
            ->set('caseForm.discharge_summary', 'Closed via the quick-edit modal.')
            ->call('updateCase');

        $fresh = $case->fresh();

        expect($fresh->status)->toBe('closed')
            ->and($fresh->discharge_summary)->toBe('Closed via the quick-edit modal.');
    });

    it('cannot be reached through the quick-edit modal once the case is closed', function (): void {
        $user = dischargeSummaryTherapist();
        $patient = makePatient((int) $user->id);
        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'discharge_summary' => 'Original discharge note.',
        ]);

        $this->actingAs($user);

        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientProfile::class)
            ->call('openEditCase', (int) $case->id)
            ->assertSet('editingCaseId', null)
            ->assertNotified();

        expect($case->fresh()->discharge_summary)->toBe('Original discharge note.');
    });
});
