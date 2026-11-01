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
    

    

    

    
});

describe('Batch 1 — phone normalization', function (): void {
    it('formats spaced and digit-only phone inputs to the same E.164 value', function (): void {
        $normalizer = app(PhoneE164Normalizer::class);

        expect($normalizer->format('+961 71 110 001'))->toBe('+96171110001')
            ->and($normalizer->format('96171110001'))->toBe('+96171110001')
            ->and($normalizer->format('+96103720545'))->toBe('+9613720545');
    });

    
});

describe('Batch 1 — portal identity email validation', function (): void {
    
});

describe('Batch 1 — medication date ordering', function (): void {
    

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
