<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SubscriptionPlansViewMode;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function actingAsAdminForViewMode(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin);

    return $admin;
}

function actingAsTherapistForViewMode(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    test()->actingAs($user);

    return $user;
}

it('lets an admin open the subscription plans view mode page', function () {
    actingAsAdminForViewMode();

    SubscriptionPlan::factory()->create([
        'name' => 'Starter',
        'price' => 29.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Livewire::test(SubscriptionPlansViewMode::class)
        ->assertSuccessful()
        ->assertSee('Starter')
        ->assertSee('Billing period');
});

it('forbids non-admin users from the view mode page', function () {
    actingAsTherapistForViewMode();

    Livewire::test(SubscriptionPlansViewMode::class)
        ->assertForbidden();
});

it('builds preview pricing with active period discounts', function () {
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Growth',
        'price' => 50.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
    ]);

    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 10,
        'is_active' => true,
        'expiry_date' => Carbon::tomorrow(),
        'has_1_month' => false,
        'has_12_month' => true,
    ]);

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(activeOnly: true);
    $growth = collect($payload['plans'])->firstWhere('name', 'Growth');

    expect($growth)->not->toBeNull()
        ->and($payload['periods'])->toBe([1, 12])
        ->and($growth['periods']['1']['base_total'])->toBe(50.0)
        ->and($growth['periods']['1']['has_discount'])->toBeFalse()
        ->and($growth['periods']['12']['base_total'])->toBe(600.0)
        ->and($growth['periods']['12']['discounted_total'])->toBe(540.0)
        ->and($growth['periods']['12']['has_discount'])->toBeTrue()
        ->and($growth['active_discount']['label'])->toBe('10% off')
        ->and($growth['active_discount']['periods'])->toBe([12]);
});

it('excludes inactive plans from the preview payload', function () {
    SubscriptionPlan::factory()->create([
        'name' => 'Hidden',
        'is_active' => false,
        'has_1_month' => true,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Visible',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(activeOnly: true);
    $names = collect($payload['plans'])->pluck('name')->all();

    expect($names)->toBe(['Visible']);
});
