<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Exceptions\MedicationEndDateBeforeStartDateException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\UpdatePhysioPatientProfileRules;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\MedicationService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Filament\Physio\Livewire\PhysioPatientModal;
use App\Filament\Physio\Patients\Livewire\PatientMedicationsSection;
use App\Filament\Physio\Patients\Livewire\SubjectiveClinicalIntakeSection;
use App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

describe('Batch 1 — Quick Add validation', function (): void {
    it('allows blank date of birth and gender on physio direct create', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_phone', '+96170999111')
            ->set('addForm_firstName', 'Direct')
            ->set('addForm_lastName', 'Create')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertRedirect();

        $patientUser = User::query()
            ->where('first_name', 'Direct')
            ->where('last_name', 'Create')
            ->where('phone', '+96170999111')
            ->first();

        expect($patientUser)->not->toBeNull()
            ->and($patientUser->date_of_birth)->toBeNull()
            ->and($patientUser->gender)->toBeNull();
    });

    it('rejects invalid date of birth format on physio direct create', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_phone', '+96170999112')
            ->set('addForm_firstName', 'Direct')
            ->set('addForm_lastName', 'Create')
            ->set('addForm_dob', 'not-a-date')
            ->set('addForm_gender', 'male')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasErrors(['addForm_dob']);
    });

    it('rejects duplicate email on physio quick add', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_phone', '+96170999113')
            ->set('addForm_firstName', 'Email')
            ->set('addForm_lastName', 'Dup')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_email', 'taken@example.com')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasErrors(['addForm_email']);
    });

    it('clears stale guardian fields when the guardian checkbox is unchecked', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_hasGuardian', true)
            ->set('addForm_guardianFirstName', 'Stale')
            ->set('addForm_hasGuardian', false)
            ->set('addForm_phone', '+96170999114')
            ->set('addForm_firstName', 'Guardian')
            ->set('addForm_lastName', 'Clear')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors()
            ->assertRedirect();
    });
});

describe('Batch 1 — phone normalization', function (): void {
    it('formats spaced and digit-only phone inputs to the same E.164 value', function (): void {
        $normalizer = app(PhoneE164Normalizer::class);

        expect($normalizer->format('+961 71 110 001'))->toBe('+96171110001')
            ->and($normalizer->format('96171110001'))->toBe('+96171110001')
            ->and($normalizer->format('+96103720545'))->toBe('+9613720545');
    });

    it('accepts normalized phone formats on quick add and profile validation rules', function (): void {
        $user = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($user);

        Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_phone', '+961 71 110 002')
            ->set('addForm_firstName', 'Phone')
            ->set('addForm_lastName', 'Norm')
            ->set('addForm_dob', '1990-01-01')
            ->set('addForm_gender', 'male')
            ->set('addForm_isClinicPatient', true)
            ->call('createPatientDirectly')
            ->assertHasNoErrors();

        $patient = Patient::query()
            ->whereHas('user', fn ($query) => $query->where('phone', '+96171110002'))
            ->first();

        expect($patient)->not->toBeNull();

        $therapistTwo = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistTwo->id]);
        $profilePatient = makePatient((int) $therapistTwo->id);
        $profilePatient->user?->forceFill(['phone' => null])->save();

        $this->actingAs($therapistTwo);

        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $profilePatient->id),
        ])
            ->set('profileForm_phone', '96171110004')
            ->call('savePortalIdentity')
            ->assertHasNoErrors();

        expect($profilePatient->fresh()->user?->phone)->toBe('+96171110004');
    });
});

describe('Batch 1 — portal identity email validation', function (): void {
    it('rejects duplicate email on portal identity save', function (): void {
        User::factory()->create(['email' => 'portal-dup@example.com']);

        $therapist = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
        $patient = makePatient((int) $therapist->id);
        $patient->user?->update(['email' => null]);

        $this->actingAs($therapist);

        Livewire::test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->set('profileForm_email', 'portal-dup@example.com')
            ->call('savePortalIdentity')
            ->assertHasErrors(['profileForm.email']);
    });
});

describe('Batch 1 — medication date ordering', function (): void {
    it('rejects end_date before start_date via Livewire medication save', function (): void {
        $therapist = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
        $patient = makePatient((int) $therapist->id);

        $this->actingAs($therapist);

        Livewire::test(PatientMedicationsSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
            'eagerLoad' => true,
        ])
            ->set('medForm_name', 'Ibuprofen')
            ->set('medForm_start_date', '2024-06-01')
            ->set('medForm_end_date', '2024-05-01')
            ->call('saveMedication')
            ->assertHasErrors(['medForm_end_date']);
    });

    it('rejects end_date before start_date via direct MedicationService call', function (): void {
        $user = User::factory()->create();

        expect(fn () => app(MedicationService::class)->create(new CreateMedicationData(
            patientUserId: (int) $user->id,
            medicationName: 'Aspirin',
            dosage: null,
            frequency: null,
            startDate: '2024-06-01',
            endDate: '2024-05-01',
        )))->toThrow(MedicationEndDateBeforeStartDateException::class);
    });
});

describe('Batch 1 — referral and profile field rules', function (): void {
    it('rejects future referral dates', function (): void {
        $therapist = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
        $patient = makePatient((int) $therapist->id);

        $this->actingAs($therapist);

        Livewire::test(SubjectiveClinicalIntakeSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
            ->call('editReferral')
            ->set('profileForm_referred_date', now()->addDay()->toDateString())
            ->call('saveReferral')
            ->assertHasErrors(['profileForm.referred_date']);
    });

    it('rejects invalid educational_level values', function (): void {
        $rules = UpdatePhysioPatientProfileRules::patientInfoRules($patientId = 1);

        $validator = Validator::make(
            ['profileForm' => ['educational_level' => 'Doctorate']],
            ['profileForm.educational_level' => $rules['profileForm.educational_level']],
        );

        expect($validator->fails())->toBeTrue();
    });

    it('rejects future first_visit_date values', function (): void {
        $rules = UpdatePhysioPatientProfileRules::patientInfoRules(1);

        $validator = Validator::make(
            ['profileForm' => ['first_visit_date' => now()->addDay()->toDateString()]],
            ['profileForm.first_visit_date' => $rules['profileForm.first_visit_date']],
        );

        expect($validator->fails())->toBeTrue();
    });
});

describe('Batch 1 — clinical history domain guards', function (): void {
    it('rejects MedicalHistoryService with blank chronic_disease and allergies', function (): void {
        $user = User::factory()->create();

        expect(fn () => app(MedicalHistoryService::class)->create(new CreateMedicalHistoryData(
            patientUserId: (int) $user->id,
            chronicDisease: '',
            allergies: null,
            since: null,
            notes: null,
        )))->toThrow(ClinicalHistoryRequiredFieldException::class);
    });
});
