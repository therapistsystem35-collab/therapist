<?php

declare(strict_types=1);

use App\Core\Security\Services\TurnstileService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

describe('TurnstileService', function (): void {
    it('returns success when Cloudflare siteverify succeeds', function (): void {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'error-codes' => [],
            ]),
        ]);

        config()->set('services.turnstile.secret_key', 'test-secret');

        $result = app(TurnstileService::class)->verify('valid-token', '203.0.113.10');

        expect($result->success)->toBeTrue()
            ->and($result->errorCodes)->toBe([]);

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
                && $request['secret'] === 'test-secret'
                && $request['response'] === 'valid-token'
                && $request['remoteip'] === '203.0.113.10';
        });
    });

    it('returns failure when Cloudflare siteverify rejects the token', function (): void {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);

        config()->set('services.turnstile.secret_key', 'test-secret');

        $result = app(TurnstileService::class)->verify('bad-token');

        expect($result->success)->toBeFalse()
            ->and($result->errorCodes)->toBe(['invalid-input-response']);
    });

    it('returns failure when the HTTP request fails', function (): void {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([], 500),
        ]);

        config()->set('services.turnstile.secret_key', 'test-secret');

        $result = app(TurnstileService::class)->verify('any-token');

        expect($result->success)->toBeFalse()
            ->and($result->errorCodes)->toBe(['http-error']);
    });

    it('returns failure with connection-error when a network exception occurs', function (): void {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => function (): never {
                throw new ConnectionException('Connection timed out');
            },
        ]);

        config()->set('services.turnstile.secret_key', 'test-secret');

        $result = app(TurnstileService::class)->verify('any-token', '203.0.113.10');

        expect($result->success)->toBeFalse()
            ->and($result->errorCodes)->toBe(['connection-error']);
    });
});
