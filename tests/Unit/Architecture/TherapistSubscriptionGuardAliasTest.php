<?php

declare(strict_types=1);

/**
 * Pure autoload check — lives outside Unit/Domains so RefreshDatabase is not applied.
 */
it('deprecated Therapists alias resolves to Subscriptions TherapistSubscriptionGuard', function (): void {
    expect(class_exists(\App\Domains\Therapists\Support\TherapistSubscriptionGuard::class))->toBeTrue();

    $reflected = (new ReflectionClass(\App\Domains\Therapists\Support\TherapistSubscriptionGuard::class))->getName();

    expect($reflected)->toBe(\App\Domains\Subscriptions\Support\TherapistSubscriptionGuard::class)
        ->and(\App\Domains\Therapists\Support\TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS)
        ->toBe(\App\Domains\Subscriptions\Support\TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS);
});
