<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Exceptions\PlanTermsException;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Support\SelectedPlanTermsResolver;
use App\Domains\Therapists\Support\TherapistDuplicateAccount;
use Illuminate\Database\UniqueConstraintViolationException;

it('rejects a day duration combined with a catalog discount', function (): void {
    $plan = new SubscriptionPlan;
    $plan->id = 4;
    $plan->duration_days = 14;
    $plan->has_1_month = true;

    $resolver = new SelectedPlanTermsResolver(Mockery::mock(DiscountSubscriptionPlanRepository::class));

    try {
        $resolver->resolve($plan, [
            'duration_months' => 'd:14',
            'include_discount' => '1',
        ]);
        $this->fail('A day duration with a discount was accepted.');
    } catch (PlanTermsException $exception) {
        expect($exception->field)->toBe('include_discount')
            ->and($exception->getMessage())->toBe('Discounts apply to month billing periods only.');
    }
});

it('writes the active month discount onto the create form and ignores it for custom terms', function (): void {
    $plan = new SubscriptionPlan;
    $plan->id = 4;
    $plan->has_1_month = true;

    $discount = new DiscountSubscriptionPlan;
    $discount->id = 9;
    $discount->has_1_month = true;

    $discounts = Mockery::mock(DiscountSubscriptionPlanRepository::class);
    $discounts->shouldReceive('findActiveForPlan')->once()->with(4)->andReturn($discount);
    $resolver = new SelectedPlanTermsResolver($discounts);

    $month = $resolver->apply($plan, [
        'duration_months' => '1',
        'include_discount' => '1',
    ]);

    $custom = $resolver->apply($plan, [
        'duration_months' => 'c:3',
        'custom_discount_percent' => '10',
        'include_discount' => '1',
    ]);

    expect($month['discount_id'])->toBe('9')
        ->and($custom['discount_id'])->toBe('')
        ->and($custom['include_discount'])->toBe('0')
        ->and($custom['custom_discount_percent'])->toBe(10.0);
});

it('maps therapist unique violations to the email and phone fields', function (): void {
    $email = new UniqueConstraintViolationException(
        'pgsql',
        'duplicate key value violates unique constraint "users_email_lower_unique"',
        [],
        new Exception('duplicate'),
    );
    $phone = new UniqueConstraintViolationException(
        'pgsql',
        'duplicate key value violates unique constraint "users_phone_unique"',
        [],
        new Exception('duplicate'),
    );
    $other = new UniqueConstraintViolationException(
        'pgsql',
        'duplicate key value violates unique constraint "users_license_unique"',
        [],
        new Exception('duplicate email column mentioned only in prose'),
    );

    expect(TherapistDuplicateAccount::from($email))->toBe([
        'field' => 'email',
        'message' => 'This email is already registered.',
    ])->and(TherapistDuplicateAccount::from($phone))->toBe([
        'field' => 'phone',
        'message' => 'This phone number is already registered.',
    ])->and(TherapistDuplicateAccount::from($other)['message'])->toBe('A therapist with these account details already exists.');
});
