<?php

declare(strict_types=1);

use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Exceptions\QuotaBelowCurrentUsageException;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\Actions\CreateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Exceptions\InvalidSubscriptionPlanDataException;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SubscriptionPlans;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use App\Filament\Admin\Pages\Therapist\Therapists;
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
        'has_3_month' => true,
        'has_6_month' => false,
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
    it('rejects duplicate phone on therapist details edit', function (): void {
        $admin = User::factory()->admin()->create();

        $existingUser = User::factory()->therapist()->create(['phone' => '+96171110001']);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $existingUser->id]);

        $user = User::factory()->therapist()->create([
            'first_name' => 'Edit',
            'last_name' => 'Target',
            'email' => 'edit-target@example.test',
            'phone' => '+96171110002',
            'date_of_birth' => '1990-01-01',
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->set('editData.phone', '+96171110001')
            ->call('updateTherapistData')
            ->assertHasErrors(['editData.phone']);

        expect($user->fresh()->phone)->toBe('+96171110002');
    });
});

describe('Batch 3 - therapist phone normalization', function (): void {
    it('treats spaced and digit-only phones consistently on therapist create', function (): void {
        $admin = User::factory()->admin()->create();
        $plan = SubscriptionPlan::factory()->create([
            'is_active' => true,
            'has_1_month' => true,
        ]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('submitNewTherapist', validTherapistCreatePayload((int) $plan->id, [
                'email' => 'spaced-phone@example.test',
                'phone' => '+961 71 110 001',
            ]));

        $user = User::query()->where('email', 'spaced-phone@example.test')->first();

        expect($user)->not->toBeNull()
            ->and($user->phone)->toBe('+96171110001');
    });

    it('normalizes phone on therapist details edit before save', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'first_name' => 'Norm',
            'last_name' => 'Edit',
            'email' => 'norm-edit@example.test',
            'phone' => '+96171110099',
            'date_of_birth' => '1990-01-01',
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->set('editData.phone', '96171110055')
            ->call('updateTherapistData')
            ->assertHasNoErrors();

        expect($user->fresh()->phone)->toBe('+96171110055');
    });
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
        expect(app(IStorageService::class)->getStats((int) $profile->id)['used_bytes'])->toBe($usedBytes);

        expect(fn () => app(IStorageService::class)->updateQuota(new UpdateStorageQuotaData(
            therapistProfileId: (int) $profile->id,
            quotaMb: 1024,
        )))->toThrow(QuotaBelowCurrentUsageException::class, 'below current usage');
    });

    it('surfaces quota-below-usage error on therapist details save', function (): void {
        if (! TherapistDetails::ADJUST_STORAGE_QUOTA_ENABLED) {
            test()->markTestSkipped('Adjust quota is locked until a later phase.');
        }

        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create([
            'max_storage' => 10240,
            'storage_used_bytes' => 3 * 1024 * 1024 * 1024,
        ]);

        batch3SeedStorageUsage($profile, 3 * 1024 * 1024 * 1024);

        cache()->forget('therapist:'.$profile->id.':storage_used_bytes');

        $usedBytes = 3 * 1024 * 1024 * 1024;
        expect(app(IStorageService::class)->getStats((int) $profile->id)['used_bytes'])->toBe($usedBytes);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->call('openAdjustQuotaModal')
            ->set('adjustQuotaInput', '2048')
            ->call('saveStorageQuota')
            ->assertSet('showAdjustQuotaModal', true)
            ->assertSet('adjustQuotaError', 'Storage quota cannot be set below current usage (3072 MB).');
    });
});

describe('Batch 3 - therapist create plan guard', function (): void {
    it('rejects inactive plan on therapist create', function (): void {
        $admin = User::factory()->admin()->create();
        $plan = SubscriptionPlan::factory()->inactive()->create(['has_1_month' => true]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('submitNewTherapist', validTherapistCreatePayload((int) $plan->id, [
                'email' => 'inactive-plan@example.test',
            ]));

        expect(User::query()->where('email', 'inactive-plan@example.test')->exists())->toBeFalse();
    });
});

describe('Batch 3 - subscription plan billing periods', function (): void {
    it('rejects create when all billing period flags are false via Livewire', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(SubscriptionPlans::class)
            ->set('createData', array_merge(batch3ValidPlanCreatePayload(), [
                'name' => 'No Periods',
                'has_1_month' => false,
                'has_3_month' => false,
                'has_6_month' => false,
                'has_12_month' => false,
            ]))
            ->call('createPlan')
            ->assertHasErrors(['createData.has_12_month']);

        expect(SubscriptionPlan::query()->where('name', 'No Periods')->exists())->toBeFalse();
    });

    it('rejects create when all billing period flags are false via domain guard', function (): void {
        expect(fn () => app(CreateSubscriptionPlanAction::class)->execute(new CreateSubscriptionPlanDTO(
            name: 'Guard Plan',
            price: 10.0,
            maxPatients: 50,
            maxStorageMb: 1024,
            desc: null,
            isActive: true,
            has1Month: false,
            has3Month: false,
            has6Month: false,
            has12Month: false,
        )))->toThrow(InvalidSubscriptionPlanDataException::class, 'billing period');
    });

    it('allows create via domain guard when extra days are set without billing months', function (): void {
        $plan = app(CreateSubscriptionPlanAction::class)->execute(CreateSubscriptionPlanDTO::fromArray([
            'name' => 'Days Guard Plan',
            'price' => 10.0,
            'max_patients' => 50,
            'max_storage_mb' => 1024,
            'desc' => null,
            'is_active' => true,
            'has_1_month' => false,
            'has_3_month' => false,
            'has_6_month' => false,
            'has_12_month' => false,
            'extra_days' => 30,
        ]));

        expect($plan->name)->toBe('Days Guard Plan')
            ->and($plan->has_1_month)->toBeFalse();
    });
});

describe('Batch 3 - Therapists list updateTherapist validation', function (): void {
    it('rejects invalid phone the same way therapist details edit does', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'first_name' => 'List',
            'last_name' => 'Edit',
            'email' => 'list-edit@example.test',
            'phone' => '+96171110088',
            'date_of_birth' => '1990-01-01',
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('updateTherapist', (int) $profile->id, [
                'first_name' => 'List',
                'middle_name' => '',
                'last_name' => 'Edit',
                'email' => 'list-edit@example.test',
                'phone' => 'not-a-phone',
                'date_of_birth' => '1990-01-01',
                'type' => TherapistType::PhysicalTherapist->value,
                'license_nb' => '',
                'clinic_address' => '',
            ]);

        expect($user->fresh()->phone)->toBe('+96171110088');
    });
});

describe('Batch 3 - license and name server-side patterns', function (): void {
    it('rejects invalid license_nb characters on therapist create even if client JS is bypassed', function (): void {
        $admin = User::factory()->admin()->create();
        $plan = SubscriptionPlan::factory()->create(['is_active' => true, 'has_1_month' => true]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('submitNewTherapist', validTherapistCreatePayload((int) $plan->id, [
                'email' => 'bad-license@example.test',
                'license_nb' => 'LIC@123',
            ]));

        expect(User::query()->where('email', 'bad-license@example.test')->exists())->toBeFalse();
    });

    it('rejects invalid first_name characters on therapist details edit', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->therapist()->create([
            'first_name' => 'Valid',
            'last_name' => 'Name',
            'email' => 'name-check@example.test',
            'phone' => '+96171110077',
            'date_of_birth' => '1990-01-01',
        ]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $this->actingAs($admin);

        Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
            ->test(TherapistDetails::class)
            ->set('editData.first_name', 'Bad<script>')
            ->call('updateTherapistData')
            ->assertHasErrors(['editData.first_name']);

        expect($user->fresh()->first_name)->toBe('Valid');
    });
});

describe('Batch 3 - phone normalizer parity', function (): void {
    it('formats therapist phone inputs consistently via PhoneE164Normalizer', function (): void {
        $normalizer = app(PhoneE164Normalizer::class);

        expect($normalizer->format('+961 71 110 001'))->toBe('+96171110001')
            ->and($normalizer->format('96171110001'))->toBe('+96171110001');
    });
});
