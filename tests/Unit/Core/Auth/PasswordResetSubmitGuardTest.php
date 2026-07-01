<?php

declare(strict_types=1);

use App\Core\Auth\Exceptions\PasswordResetSubmitRateLimitException;
use App\Core\Auth\Support\PasswordResetSubmitGuard;
use App\Domains\Users\Models\User;

it('allows five password reset submit attempts within fifteen minutes', function (): void {
    PasswordResetSubmitGuard::check('user@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('user@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('user@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('user@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('user@theralink.test', '127.0.0.1');

    expect(true)->toBeTrue();
});

it('blocks a sixth password reset submit attempt within fifteen minutes', function (): void {
    for ($i = 0; $i < 5; $i++) {
        PasswordResetSubmitGuard::check('blocked@theralink.test', '127.0.0.1');
    }

    PasswordResetSubmitGuard::check('blocked@theralink.test', '127.0.0.1');
})->throws(PasswordResetSubmitRateLimitException::class, PasswordResetSubmitGuard::RATE_LIMIT_MESSAGE);

it('tracks password reset submit attempts per email and ip pair', function (): void {
    PasswordResetSubmitGuard::check('one@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('one@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('one@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('one@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('one@theralink.test', '127.0.0.1');

    PasswordResetSubmitGuard::check('two@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('two@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('two@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('two@theralink.test', '127.0.0.1');
    PasswordResetSubmitGuard::check('two@theralink.test', '127.0.0.1');

    expect(fn () => PasswordResetSubmitGuard::check('one@theralink.test', '127.0.0.1'))
        ->toThrow(PasswordResetSubmitRateLimitException::class);

    expect(fn () => PasswordResetSubmitGuard::check('two@theralink.test', '127.0.0.1'))
        ->toThrow(PasswordResetSubmitRateLimitException::class);
});

it('clears the submit rate limit bucket for an email and ip pair', function (): void {
    for ($i = 0; $i < 5; $i++) {
        PasswordResetSubmitGuard::check('clear@theralink.test', '127.0.0.1');
    }

    PasswordResetSubmitGuard::clear('clear@theralink.test', '127.0.0.1');

    PasswordResetSubmitGuard::check('clear@theralink.test', '127.0.0.1');

    expect(true)->toBeTrue();
});

it('uses a normalized email when building the submit rate limit key', function (): void {
    expect(PasswordResetSubmitGuard::key('User@Theralink.test', '127.0.0.1'))
        ->toBe(PasswordResetSubmitGuard::key('user@theralink.test', '127.0.0.1'));
});
