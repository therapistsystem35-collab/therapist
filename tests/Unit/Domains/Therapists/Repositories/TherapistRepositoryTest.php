<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('finds a therapist profile by id', function () {
    $profile = TherapistProfile::factory()->create();

    $found = app(ITherapistRepository::class)->findById((int) $profile->id);

    expect($found->id)->toBe($profile->id);
});

it('filters therapists by active status', function () {
    $active = TherapistProfile::factory()->create();
    $suspended = TherapistProfile::factory()->create();
    $suspended->user->update(['is_active' => false]);

    $dto = new FilterTherapistsDTO(search: null, status: 'active', planId: null);
    $results = app(ITherapistRepository::class)->filterTherapists($dto);

    expect(collect($results->items())->pluck('id'))->toContain($active->id)
        ->and(collect($results->items())->pluck('id'))->not->toContain($suspended->id);
});

it('filters therapists by subscription plan', function () {
    $planA = SubscriptionPlan::factory()->create();
    $planB = SubscriptionPlan::factory()->create();

    $match = TherapistProfile::factory()->create();
    $other = TherapistProfile::factory()->create();

    Subscription::query()->create([
        'therapist_id' => $match->user_id,
        'plan_id' => $planA->id,
        'start_date' => now(),
        'end_date' => now()->addMonth(),
    ]);

    Subscription::query()->create([
        'therapist_id' => $other->user_id,
        'plan_id' => $planB->id,
        'start_date' => now(),
        'end_date' => now()->addMonth(),
    ]);

    $dto = new FilterTherapistsDTO(search: null, status: null, planId: (int) $planA->id);
    $results = app(ITherapistRepository::class)->filterTherapists($dto);

    expect(collect($results->items())->pluck('id'))->toContain($match->id)
        ->and(collect($results->items())->pluck('id'))->not->toContain($other->id);
});

it('finds therapist profile by user id', function () {
    $profile = TherapistProfile::factory()->create();

    $found = app(ITherapistRepository::class)->findByUserId((int) $profile->user_id);

    expect($found)->not->toBeNull()
        ->and($found->id)->toBe($profile->id);
});

it('returns all therapist profiles', function () {
    TherapistProfile::factory()->count(2)->create();

    expect(app(ITherapistRepository::class)->getAll())->toHaveCount(2);
});

it('excludes therapist profiles whose user was soft-deleted from listings', function () {
    $visible = TherapistProfile::factory()->create();
    $orphan = TherapistProfile::factory()->create();
    $orphan->user->delete();

    $dto = new FilterTherapistsDTO(search: null, status: null, planId: null);
    $results = app(ITherapistRepository::class)->filterTherapists($dto);

    expect(collect($results->items())->pluck('id'))->toContain($visible->id)
        ->and(collect($results->items())->pluck('id'))->not->toContain($orphan->id)
        ->and(app(ITherapistRepository::class)->getAll())->toHaveCount(1);
});
