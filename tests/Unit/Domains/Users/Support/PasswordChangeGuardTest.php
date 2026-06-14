<?php

declare(strict_types=1);

use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Support\PasswordChangeGuard;

it('allows two password change attempts within one hour', function (): void {
    PasswordChangeGuard::check(42);
    PasswordChangeGuard::check(42);

    expect(true)->toBeTrue();
});

it('blocks a third password change attempt within one hour', function (): void {
    PasswordChangeGuard::check(99);
    PasswordChangeGuard::check(99);

    PasswordChangeGuard::check(99);
})->throws(PasswordChangeRateLimitException::class);

it('tracks password change attempts per user', function (): void {
    PasswordChangeGuard::check(1);
    PasswordChangeGuard::check(1);
    PasswordChangeGuard::check(2);
    PasswordChangeGuard::check(2);

    expect(fn () => PasswordChangeGuard::check(1))
        ->toThrow(PasswordChangeRateLimitException::class);

    expect(fn () => PasswordChangeGuard::check(2))
        ->toThrow(PasswordChangeRateLimitException::class);
});
