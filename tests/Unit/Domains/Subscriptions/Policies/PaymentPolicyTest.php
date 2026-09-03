<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Policies\PaymentPolicy;
use App\Domains\Users\Models\User;

it('allows an admin to update a payment amount', function (): void {
    $admin = User::factory()->admin()->create();
    $payment = Payment::factory()->paid()->create();
    $policy = new PaymentPolicy;

    expect($policy->update($admin, $payment))->toBeTrue();
});

it('denies therapists from updating a payment amount', function (): void {
    $therapist = User::factory()->therapist()->create();
    $payment = Payment::factory()->paid()->create();
    $policy = new PaymentPolicy;

    expect($policy->update($therapist, $payment))->toBeFalse();
});

it('denies patients from updating a payment amount', function (): void {
    $patient = User::factory()->patient()->create();
    $payment = Payment::factory()->paid()->create();
    $policy = new PaymentPolicy;

    expect($policy->update($patient, $payment))->toBeFalse();
});
