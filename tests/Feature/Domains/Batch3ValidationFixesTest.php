<?php

declare(strict_types=1);

use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Exceptions\QuotaBelowCurrentUsageException;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Exceptions\InvalidSubscriptionPlanDataException;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use App\Filament\Admin\Livewire\AdminTherapistProfileTab;
use App\Filament\Admin\Livewire\AdminTherapistQuotaLimitsTab;
use App\Filament\Admin\Pages\SubscriptionPlans;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

function batch3ValidPlanCreatePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Pro',
        'price' => 49,
        'max_patients' => 100,
        'max_storage_mb' => 1024,
        'desc' => 'Pro tier',
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => false,
    ], $overrides);
}

function validTherapistCreatePayload(int $planId, array $overrides = []): array
{
    return array_merge([
        'email' => 'batch3.therapist@example.test',
        'first_name' => 'Sam',
        'middle_name' => '',
        'last_name' => 'Therapist',
        'phone' => '+96170001111',
        'date_of_birth' => '1990-01-01',
        'type' => TherapistType::PhysicalTherapist->value,
        'license_nb' => 'LIC-100',
        'clinic_address' => 'Beirut clinic',
        'plan_id' => $planId,
        'duration_months' => 1,
        'include_discount' => '0',
        'discount_id' => '',
        'password' => '',
        'password_confirmation' => '',
    ], $overrides);
}

describe('Batch 3 - therapist edit phone uniqueness', function (): void {
    
});

describe('Batch 3 - therapist phone normalization', function (): void {
    

    
});

describe('Batch 3 - therapist domain guards', function (): void {
    it('rejects invalid email via TherapistService create guard', function (): void {
        $plan = SubscriptionPlan::factory()->create(['has_1_month' => true]);

        $dto = new CreateTherapistDTO(
            firstName: 'Bad',
            middleName: null,
            lastName: 'Email',
            email: 'not-an-email',
            type: TherapistType::PhysicalTherapist,
            licenseNb: null,
            phone: '+96170003333',
            dateOfBirth: '1990-01-01',
            clinicAddress: null,
            planId: (int) $plan->id,
            durationMonths: 1,
        );

        expect(fn () => app(CreateTherapistAction::class)->execute($dto))
            ->toThrow(InvalidTherapistDataException::class, 'valid email');
    });

    it('rejects future date of birth via TherapistService update guard', function (): void {
        $profile = makeTherapistProfile();

        $dto = new UpdateTherapistDTO(
            dateOfBirth: now()->addDay()->format('Y-m-d'),
        );

        expect(fn () => app(UpdateTherapistAction::class)->execute((int) $profile->id, $dto))
            ->toThrow(InvalidTherapistDataException::class);
    });

    it('rejects invalid therapist type in Livewire edit rules', function (): void {
        $validator = Validator::make(
            [
                'editData' => [
                    'first_name' => 'Type',
                    'middle_name' => '',
                    'last_name' => 'Check',
                    'email' => 'type-check@example.test',
                    'phone' => '+96170004444',
                    'date_of_birth' => '1990-01-01',
                    'type' => 'Nutritionist',
                    'license_nb' => '',
                    'clinic_address' => '',
                ],
            ],
            TherapistValidationRules::editRules(),
            TherapistValidationRules::editMessages(),
        );

        expect($validator->fails())->toBeTrue()
            ->and($validator->errors()->has('editData.type'))->toBeTrue();
    });
});

function batch3SeedStorageUsage(TherapistProfile $profile, int $bytes): void
{
    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $profile->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'usage.bin',
        'file_size' => $bytes,
        'file_path' => 'patients/1/usage.bin',
    ]);
}

describe('Batch 3 - storage quota', function (): void {
    it('rejects quota below current usage in StorageService', function (): void {
        $profile = TherapistProfile::factory()->create([
            'max_storage' => 10240,
            'storage_used_bytes' => 3 * 1024 * 1024 * 1024,
        ]);

        batch3SeedStorageUsage($profile, 3 * 1024 * 1024 * 1024);

        cache()->forget('therapist:'.$profile->id.':storage_used_bytes');

        $usedBytes = 3 * 1024 * 1024 * 1024;
        expect(app(StorageService::class)->getStats((int) $profile->id)['used_bytes'])->toBe($usedBytes);

        expect(fn () => app(StorageService::class)->updateQuota(new UpdateStorageQuotaData(
            therapistProfileId: (int) $profile->id,
            quotaMb: 1024,
        )))->toThrow(QuotaBelowCurrentUsageException::class, 'below current usage');
    });

    
});

describe('Batch 3 - therapist create plan guard', function (): void {
    
});

describe('Batch 3 - subscription plan billing periods', function (): void {
    

    it('rejects create when all billing period flags are false via domain guard', function (): void {
        expect(fn () => app(SubscriptionPlanService::class)->createPlan(new CreateSubscriptionPlanDTO(
            name: 'Guard Plan',
            price: 10.0,
            maxPatients: 50,
            maxStorageMb: 1024,
            desc: null,
            isActive: true,
            has1Month: false,
            has12Month: false,
        )))->toThrow(InvalidSubscriptionPlanDataException::class, 'billing period');
    });

    it('allows create via domain guard when extra days are set without billing months', function (): void {
        $plan = app(SubscriptionPlanService::class)->createPlan(CreateSubscriptionPlanDTO::fromArray([
            'name' => 'Days Guard Plan',
            'price' => 10.0,
            'max_patients' => 50,
            'max_storage_mb' => 1024,
            'desc' => null,
            'is_active' => true,
            'has_1_month' => false,
            'has_12_month' => false,
            'extra_days' => 30,
        ]));

        expect($plan->name)->toBe('Days Guard Plan')
            ->and($plan->has_1_month)->toBeFalse();
    });
});

describe('Batch 3 - Admin therapist profile updateTherapistData validation', function (): void {
    
});

describe('Batch 3 - license and name server-side patterns', function (): void {
    

    
});

describe('Batch 3 - phone normalizer parity', function (): void {
    it('formats therapist phone inputs consistently via PhoneE164Normalizer', function (): void {
        $normalizer = app(PhoneE164Normalizer::class);

        expect($normalizer->format('+961 71 110 001'))->toBe('+96171110001')
            ->and($normalizer->format('96171110001'))->toBe('+96171110001');
    });
});
