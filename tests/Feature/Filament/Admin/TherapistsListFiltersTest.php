<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use App\Filament\Admin\Pages\Therapist\Therapists;
use Livewire\Livewire;

it('applies search, status, and plan filters together on submit', function (): void {
    $admin = User::factory()->admin()->create();

    $starter = SubscriptionPlan::factory()->create(['name' => 'Starter Filter Plan']);
    $growth = SubscriptionPlan::factory()->create(['name' => 'Growth Filter Plan']);

    $match = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(3),
    ]);
    $match->user->update([
        'first_name' => 'ZaraUnique',
        'last_name' => 'Match',
        'email' => 'zara.unique.match@example.test',
        'is_active' => true,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $match->user_id,
        'plan_id' => $starter->id,
    ]);

    $wrongPlan = TherapistProfile::factory()->create();
    $wrongPlan->user->update([
        'first_name' => 'ZaraUnique',
        'last_name' => 'WrongPlan',
        'email' => 'zara.unique.wrongplan@example.test',
        'is_active' => true,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $wrongPlan->user_id,
        'plan_id' => $growth->id,
    ]);

    $suspended = TherapistProfile::factory()->suspended()->create();
    $suspended->user->update([
        'first_name' => 'ZaraUnique',
        'last_name' => 'Suspended',
        'email' => 'zara.unique.suspended@example.test',
    ]);
    Subscription::factory()->create([
        'therapist_id' => $suspended->user_id,
        'plan_id' => $starter->id,
    ]);

    $otherName = TherapistProfile::factory()->create();
    $otherName->user->update([
        'first_name' => 'Other',
        'last_name' => 'Therapist',
        'email' => 'other.therapist@example.test',
        'is_active' => true,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $otherName->user_id,
        'plan_id' => $starter->id,
    ]);

    $this->actingAs($admin);

    $component = Livewire::test(Therapists::class)
        ->set('draftSearch', 'ZaraUnique')
        ->set('draftStatus', 'active')
        ->set('draftPlanId', (string) $starter->id)
        ->call('applyFilters');

    $ids = collect($component->get('therapists')->items())->pluck('id')->all();

    expect($ids)->toBe([$match->id]);
});

it('renders a copy control beside each therapist email', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();
    $profile->user->update([
        'email' => 'copy.me@example.test',
    ]);

    $this->actingAs($admin);

    Livewire::test(Therapists::class)
        ->assertSee('copy.me@example.test')
        ->assertSeeHtml('therapists-page__copy-btn')
        ->assertSeeHtml('Copy copy.me@example.test');
});

it('creates a therapist with the admin free trial from the add-therapist plan payload', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Free Trial',
        'price' => 0.0,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);
    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(3);

    $this->actingAs($admin);

    $component = Livewire::test(AdminTherapistCreateModal::class);

    expect($component->get('selectableSubscriptionPlans')->pluck('id')->all())->toContain($plan->id);
    expect($component->get('plansPayload')[(string) $plan->id]['duration_days'] ?? null)->toBe(3);

    $component
        ->call('submitNewTherapist', [
            'email' => 'trial.therapist@example.test',
            'first_name' => 'Trial',
            'middle_name' => '',
            'last_name' => 'Therapist',
            'phone' => '+96170123456',
            'date_of_birth' => '1990-01-01',
            'type' => TherapistType::PhysicalTherapist->value,
            'license_nb' => 'TRIAL-123',
            'clinic_address' => 'Demo clinic',
            'plan_id' => (string) $plan->id,
            'duration_months' => 'd:3',
            'include_discount' => '0',
            'discount_id' => '',
            'password' => 'trial-password',
            'password_confirmation' => 'trial-password',
        ])
        ->assertHasNoErrors();

    $profile = TherapistProfile::query()
        ->whereHas('user', static fn ($query) => $query->where('email', 'trial.therapist@example.test'))
        ->first();
    $subscription = Subscription::query()->where('therapist_id', $profile?->user_id)->first();

    expect($profile)->not->toBeNull()
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and($subscription)->not->toBeNull()
        ->and($subscription->duration)->toBeNull()
        ->and((float) $subscription->total_price)->toBe(0.0)
        ->and(data_get($subscription->plan_json, 'duration_days'))->toBe(3)
        ->and(data_get($subscription->plan_json, 'is_free_trial'))->toBeTrue();
});

it('clears all four filters and resets to page one', function (): void {
    $admin = User::factory()->admin()->create();

    $plan = SubscriptionPlan::factory()->create(['name' => 'Clear Filters Plan']);
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addHours(6),
    ]);
    $profile->user->update([
        'first_name' => 'Clearable',
        'last_name' => 'Therapist',
        'is_active' => true,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
    ]);

    TherapistProfile::factory()->count(11)->create();

    $this->actingAs($admin);

    Livewire::test(Therapists::class)
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->set('draftSearch', 'Clearable')
        ->set('draftStatus', 'active')
        ->set('draftPlanId', (string) $plan->id)
        ->set('draftEndingWithin', 'today')
        ->call('applyFilters')
        ->assertSet('paginators.page', 1)
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('status', 'all')
        ->assertSet('planId', 'all')
        ->assertSet('endingWithin', 'all')
        ->assertSet('paginators.page', 1);
});

it('clamps to page one when a tight filter leaves the current page empty', function (): void {
    $admin = User::factory()->admin()->create();

    $unique = TherapistProfile::factory()->create();
    $unique->user->update([
        'first_name' => 'PageClamp',
        'last_name' => 'Only',
        'email' => 'page.clamp.only@example.test',
        'is_active' => true,
    ]);

    TherapistProfile::factory()->count(12)->create();

    $this->actingAs($admin);

    $component = Livewire::test(Therapists::class)
        ->set('draftSearch', 'PageClamp')
        ->call('applyFilters')
        ->call('gotoPage', 2);

    $therapists = $component->viewData('therapists');
    $ids = collect($therapists->items())->pluck('id')->all();

    expect($therapists->currentPage())->toBe(1)
        ->and($ids)->toBe([$unique->id]);
});

it('re-queries the full list when search is cleared and applied', function (): void {
    $admin = User::factory()->admin()->create();

    $match = TherapistProfile::factory()->create();
    $match->user->update([
        'first_name' => 'EmptyReset',
        'last_name' => 'Match',
        'email' => 'empty.reset.match@example.test',
        'is_active' => true,
    ]);

    $other = TherapistProfile::factory()->create();
    $other->user->update([
        'first_name' => 'OtherEmpty',
        'last_name' => 'Reset',
        'email' => 'other.empty.reset@example.test',
        'is_active' => true,
    ]);

    $this->actingAs($admin);

    $component = Livewire::test(Therapists::class)
        ->set('draftSearch', 'EmptyReset')
        ->call('applyFilters');

    expect(collect($component->get('therapists')->items())->pluck('id')->all())
        ->toBe([$match->id]);

    $component
        ->set('draftSearch', '')
        ->call('applyFilters');

    $ids = collect($component->get('therapists')->items())->pluck('id')->all();

    expect($ids)->toContain($match->id)
        ->and($ids)->toContain($other->id);
});

it('treats default dropdowns and empty search as unrestricted and ANDs active filters', function (): void {
    $admin = User::factory()->admin()->create();

    $starter = SubscriptionPlan::factory()->create(['name' => 'And Plan Starter']);
    $growth = SubscriptionPlan::factory()->create(['name' => 'And Plan Growth']);

    $activeStarter = TherapistProfile::factory()->create();
    $activeStarter->user->update([
        'first_name' => 'AndActive',
        'last_name' => 'Starter',
        'email' => 'and.active.starter@example.test',
        'is_active' => true,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $activeStarter->user_id,
        'plan_id' => $starter->id,
    ]);

    $activeGrowth = TherapistProfile::factory()->create();
    $activeGrowth->user->update([
        'first_name' => 'AndActive',
        'last_name' => 'Growth',
        'email' => 'and.active.growth@example.test',
        'is_active' => true,
    ]);
    Subscription::factory()->create([
        'therapist_id' => $activeGrowth->user_id,
        'plan_id' => $growth->id,
    ]);

    $suspendedStarter = TherapistProfile::factory()->suspended()->create();
    $suspendedStarter->user->update([
        'first_name' => 'AndSuspended',
        'last_name' => 'Starter',
        'email' => 'and.suspended.starter@example.test',
    ]);
    Subscription::factory()->create([
        'therapist_id' => $suspendedStarter->user_id,
        'plan_id' => $starter->id,
    ]);

    $this->actingAs($admin);

    // All defaults / * → no narrowing (full page includes everyone we seeded).
    $defaults = Livewire::test(Therapists::class)
        ->set('draftSearch', '*')
        ->set('draftStatus', 'all')
        ->set('draftPlanId', 'all')
        ->set('draftEndingWithin', 'all')
        ->call('applyFilters');

    $defaultIds = collect($defaults->get('therapists')->items())->pluck('id')->all();

    expect($defaultIds)
        ->toContain($activeStarter->id)
        ->toContain($activeGrowth->id)
        ->toContain($suspendedStarter->id);

    // status=active alone (search empty = *) → both active therapists, not suspended.
    $activeOnly = Livewire::test(Therapists::class)
        ->set('draftSearch', '')
        ->set('draftStatus', 'active')
        ->set('draftPlanId', 'all')
        ->call('applyFilters');

    $activeIds = collect($activeOnly->get('therapists')->items())->pluck('id')->all();

    expect($activeIds)
        ->toContain($activeStarter->id)
        ->toContain($activeGrowth->id)
        ->not->toContain($suspendedStarter->id);

    // status=active AND plan=starter → only activeStarter (AND, not OR).
    $anded = Livewire::test(Therapists::class)
        ->set('draftSearch', '')
        ->set('draftStatus', 'active')
        ->set('draftPlanId', (string) $starter->id)
        ->call('applyFilters');

    expect(collect($anded->get('therapists')->items())->pluck('id')->all())
        ->toBe([$activeStarter->id]);
});

it('applies select filters from DOM overrides when server draft is stale', function (): void {
    $admin = User::factory()->admin()->create();

    $active = TherapistProfile::factory()->create();
    $active->user->update([
        'first_name' => 'DomFlush',
        'last_name' => 'Active',
        'email' => 'dom.flush.active@example.test',
        'is_active' => true,
    ]);

    $suspended = TherapistProfile::factory()->suspended()->create();
    $suspended->user->update([
        'first_name' => 'DomFlush',
        'last_name' => 'Suspended',
        'email' => 'dom.flush.suspended@example.test',
    ]);

    $this->actingAs($admin);

    // Stale server draft still "active"; DOM override (Apply flush) sends "suspended".
    $component = Livewire::test(Therapists::class)
        ->set('draftSearch', 'DomFlush')
        ->set('draftStatus', 'active')
        ->set('draftPlanId', 'all')
        ->set('draftEndingWithin', 'all')
        ->call('applyFilters', 'DomFlush', 'suspended', 'all', 'all');

    expect($component->get('status'))->toBe('suspended')
        ->and($component->get('draftStatus'))->toBe('suspended')
        ->and(collect($component->get('therapists')->items())->pluck('id')->all())
        ->toBe([$suspended->id]);
});
