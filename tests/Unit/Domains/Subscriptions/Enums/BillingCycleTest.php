<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\BillingCycle;

it('exposes monthly, quarterly and yearly cases', function () {
    $values = array_map(
        static fn (BillingCycle $c): string => $c->value,
        BillingCycle::cases(),
    );

    expect($values)->toEqual(['monthly', 'quarterly', 'yearly']);
});

it('returns human readable labels', function () {
    expect(BillingCycle::Monthly->label())->toBe('Monthly')
        ->and(BillingCycle::Quarterly->label())->toBe('Quarterly')
        ->and(BillingCycle::Yearly->label())->toBe('Yearly');
});

it('maps to the right number of months', function () {
    expect(BillingCycle::Monthly->months())->toBe(1)
        ->and(BillingCycle::Quarterly->months())->toBe(3)
        ->and(BillingCycle::Yearly->months())->toBe(12);
});

it('throws when constructed from an unknown value', function () {
    BillingCycle::from('biennial');
})->throws(ValueError::class);
