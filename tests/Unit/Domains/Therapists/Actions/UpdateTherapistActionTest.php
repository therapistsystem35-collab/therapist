<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Models\TherapistProfile;

it('updates therapist profile and user email', function () {
    $plan = SubscriptionPlan::factory()->create();
    $profile = TherapistProfile::factory()->create();

    \App\Domains\Subscriptions\Models\Subscription::query()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => $plan->id,
        'status' => 'trial',
        'start_date' => now(),
        'end_date' => now()->addMonth(),
        'renewal_date' => now()->addMonth(),
        'auto_renew' => false,
    ]);

    $dto = new UpdateTherapistDTO(
        firstName: 'Updated',
        middleName: null,
        lastName: 'Therapist',
        email: 'updated.therapist@example.com',
        password: null,
        licenseNb: 'LIC-UPDATED',
        phone: '+96179999999',
        dateOfBirth: '1991-03-03',
        clinicAddress: 'New clinic',
        planId: null,
        durationMonths: null,
    );

    $updated = app(UpdateTherapistAction::class)->execute((int) $profile->id, $dto);

    expect($updated->license_nb)->toBe('LIC-UPDATED')
        ->and($updated->user->fresh()->email)->toBe('updated.therapist@example.com')
        ->and($updated->user->fresh()->phone)->toBe('+96179999999');
});

it('returns the updated TherapistProfile model', function () {
    $profile = TherapistProfile::factory()->create();

    $dto = new UpdateTherapistDTO(
        firstName: null,
        middleName: null,
        lastName: null,
        email: null,
        password: null,
        licenseNb: 'LIC-ONLY',
        phone: null,
        dateOfBirth: null,
        clinicAddress: null,
        planId: null,
        durationMonths: null,
    );

    expect(app(UpdateTherapistAction::class)->execute((int) $profile->id, $dto))
        ->toBeInstanceOf(TherapistProfile::class);
});
