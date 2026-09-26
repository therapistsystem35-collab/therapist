<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use App\Filament\Admin\Livewire\AdminTherapistProfileTab;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function minimalTherapistCreatePayload(int $planId, array $overrides = []): array
{
    return array_merge([
        'email' => '',
        'first_name' => 'Minimal',
        'middle_name' => '',
        'last_name' => 'Therapist',
        'phone' => '+96170111222',
        'date_of_birth' => '',
        'type' => '',
        'license_nb' => '',
        'clinic_address' => '',
        'plan_id' => $planId,
        'duration_months' => '1',
        'custom_discount_percent' => '',
        'include_discount' => '0',
        'discount_id' => '',
        'password' => '',
        'password_confirmation' => '',
    ], $overrides);
}

it('creates a therapist with only first name, last name, phone, plan, and duration', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => false,
        'max_patients' => 40,
        'max_storage_mb' => 1024,
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', minimalTherapistCreatePayload((int) $plan->id))
        ->assertHasNoErrors();

    $user = User::query()->where('phone', '+96170111222')->first();
    $profile = TherapistProfile::query()->where('user_id', $user?->id)->first();
    $subscription = Subscription::query()->where('therapist_id', $user?->id)->first();

    expect($user)->not->toBeNull()
        ->and($user->first_name)->toBe('Minimal')
        ->and($user->last_name)->toBe('Therapist')
        ->and($user->email)->toBeNull()
        ->and($user->date_of_birth)->toBeNull()
        ->and($profile)->not->toBeNull()
        ->and($profile->type)->toBe(TherapistType::PhysicalTherapist)
        ->and($profile->max_patients)->toBe(40)
        ->and($subscription)->not->toBeNull()
        ->and($subscription->plan_id)->toBe($plan->id)
        ->and($subscription->duration)->toBe(1);
});

it('rejects create without phone', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->actingAs($admin);

    $before = TherapistProfile::query()->count();

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', minimalTherapistCreatePayload((int) $plan->id, [
            'phone' => '',
        ]));

    expect(TherapistProfile::query()->count())->toBe($before);
});

it('keeps the create modal open and announces phone errors after validation failure', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistCreateModal::class)
        ->assertSee('x-trap.noscroll', false)
        ->call('submitNewTherapist', minimalTherapistCreatePayload((int) $plan->id, [
            'phone' => '',
        ]))
        ->assertHasErrors(['createData.phone'])
        ->assertNotDispatched('close-create-therapist-modal')
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('id="createData-phone-error"', false);
});

it('rejects create without plan or duration', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->actingAs($admin);

    $before = TherapistProfile::query()->count();

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', minimalTherapistCreatePayload((int) $plan->id, [
            'plan_id' => '',
            'duration_months' => '',
        ]));

    expect(TherapistProfile::query()->count())->toBe($before);
});

it('still validates email format and uniqueness when email is provided', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'is_active' => true,
        'has_1_month' => true,
    ]);
    User::factory()->therapist()->create([
        'email' => 'taken.therapist@example.test',
    ]);

    $this->actingAs($admin);

    $before = TherapistProfile::query()->count();

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', minimalTherapistCreatePayload((int) $plan->id, [
            'email' => 'not-an-email',
            'phone' => '+96170111333',
        ]));

    expect(TherapistProfile::query()->count())->toBe($before);

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', minimalTherapistCreatePayload((int) $plan->id, [
            'email' => 'taken.therapist@example.test',
            'phone' => '+96170111444',
        ]));

    expect(TherapistProfile::query()->count())->toBe($before);
});

it('still validates date of birth when provided', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->actingAs($admin);

    $before = TherapistProfile::query()->count();

    Livewire::test(AdminTherapistCreateModal::class)
        ->call('submitNewTherapist', minimalTherapistCreatePayload((int) $plan->id, [
            'date_of_birth' => now()->addDay()->format('Y-m-d'),
            'phone' => '+96170111555',
        ]));

    expect(TherapistProfile::query()->count())->toBe($before);
});

it('allows editing a therapist that has null email and date of birth', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create([
        'email' => null,
        'date_of_birth' => null,
        'phone' => '+96170111666',
        'first_name' => 'Edit',
        'last_name' => 'Minimal',
    ]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
    ]);

    $this->actingAs($admin);

    Livewire::test(AdminTherapistProfileTab::class, ['therapistId' => (int) $profile->id])
        ->call('updateTherapistData', [
            'first_name' => 'Edited',
            'middle_name' => '',
            'last_name' => 'Minimal',
            'email' => '',
            'phone' => '+96170111666',
            'date_of_birth' => '',
            'type' => TherapistType::PhysicalTherapist->value,
            'license_nb' => '',
            'clinic_address' => '',
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect();

    $user->refresh();

    expect($user->first_name)->toBe('Edited')
        ->and($user->email)->toBeNull()
        ->and($user->date_of_birth)->toBeNull();
});

it('treats email and date of birth as optional in create validation rules', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $validator = Validator::make(
        [
            'createData' => [
                'first_name' => 'Valid',
                'middle_name' => '',
                'last_name' => 'Rules',
                'email' => '',
                'phone' => '+96170111888',
                'date_of_birth' => '',
                'type' => '',
                'license_nb' => '',
                'clinic_address' => '',
                'password' => '',
                'password_confirmation' => '',
                'plan_id' => $plan->id,
                'duration_months' => '1',
            ],
        ],
        TherapistValidationRules::createRules(),
        TherapistValidationRules::createMessages(),
    );

    expect($validator->fails())->toBeFalse();
});
