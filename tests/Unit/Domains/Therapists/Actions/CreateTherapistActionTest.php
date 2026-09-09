<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

it('creates a therapist profile with linked user and subscription', function () {
    Carbon::setTestNow('2026-06-01 12:00:00');
    $plan = SubscriptionPlan::factory()->create([
        'max_patients' => 250,
        'max_storage_mb' => 4096,
    ]);

    $dto = new CreateTherapistDTO(
        firstName: 'Rami',
        middleName: null,
        lastName: 'Hassan',
        email: 'rami.therapist@example.com',
        type: TherapistType::PhysicalTherapist,
        licenseNb: 'LIC-100',
        phone: '+96170001111',
        dateOfBirth: '1990-01-01',
        clinicAddress: 'Beirut clinic',
        planId: (int) $plan->id,
        durationMonths: 3,
    );

    $profile = app(CreateTherapistAction::class)->execute($dto);

    expect($profile)->toBeInstanceOf(TherapistProfile::class)
        ->and($profile->user->email)->toBe('rami.therapist@example.com')
        ->and($profile->user->phone)->toBe('+96170001111')
        ->and($profile->license_nb)->toBe('LIC-100')
        ->and($profile->max_patients)->toBe(250)
        ->and($profile->max_storage)->toBe(4096)
        ->and($profile->subscription_ends_at)->not->toBeNull()
        ->and($profile->subscription_ends_at->toDateTimeString())
        ->toBe(SubscriptionDurationCalculator::extendFromCurrent(
            null,
            SubscriptionDurationCalculator::daysFromMonths(3),
        )->toDateTimeString());

    expect(DB::table('subscriptions')->where('therapist_id', $profile->user_id)->exists())->toBeTrue();

    Carbon::setTestNow();
});

it('persists therapist user and profile in the database', function () {
    $plan = SubscriptionPlan::factory()->create();

    $dto = new CreateTherapistDTO(
        firstName: 'Maya',
        middleName: 'A',
        lastName: 'Saleh',
        email: 'maya.therapist@example.com',
        type: TherapistType::PhysicalTherapist,
        licenseNb: null,
        phone: '+96170002222',
        dateOfBirth: '1988-05-05',
        clinicAddress: null,
        planId: (int) $plan->id,
        durationMonths: 1,
    );

    $profile = app(CreateTherapistAction::class)->execute($dto);

    expect(DB::table('therapist_profiles')->where('id', $profile->id)->exists())->toBeTrue();
});

it('returns a TherapistProfile model instance', function () {
    $plan = SubscriptionPlan::factory()->create();

    $dto = new CreateTherapistDTO(
        firstName: 'Nadim',
        middleName: null,
        lastName: 'Karam',
        email: 'nadim.therapist@example.com',
        type: TherapistType::PhysicalTherapist,
        licenseNb: null,
        phone: '+96170003333',
        dateOfBirth: '1992-02-02',
        clinicAddress: null,
        planId: (int) $plan->id,
        durationMonths: 1,
    );

    expect(app(CreateTherapistAction::class)->execute($dto))->toBeInstanceOf(TherapistProfile::class);
});
