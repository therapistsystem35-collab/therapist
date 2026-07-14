<?php

declare(strict_types=1);

use App\Core\Auth\Services\LoginIdempotency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::store('database')->flush();
});

/**
 * @return array{request: Request, cacheKey: string}
 */
function loginIdempotencyRequest(
    string $email,
    string $password,
    string $csrfToken,
    string $ip = '127.0.0.1',
): array {
    $request = Request::create('/login', 'POST', [
        'email' => $email,
        'password' => $password,
        '_token' => $csrfToken,
    ]);
    $request->server->set('REMOTE_ADDR', $ip);

    $fingerprint = hash('sha256', mb_strtolower($email).'|'.$password.'|'.$ip.'|'.$csrfToken);

    return [
        'request' => $request,
        'cacheKey' => 'login_idempotency:'.$fingerprint,
    ];
}

it('treats the first submission as non-duplicate and stores a database cache entry', function (): void {
    ['request' => $request, 'cacheKey' => $cacheKey] = loginIdempotencyRequest(
        'user@theralink.test',
        'secret-password',
        'csrf-token-one',
    );

    expect(LoginIdempotency::isDuplicate($request))->toBeFalse()
        ->and(Cache::store('database')->has($cacheKey))->toBeTrue();
});

it('treats an identical submission within the window as a duplicate', function (): void {
    ['request' => $request] = loginIdempotencyRequest(
        'user@theralink.test',
        'secret-password',
        'csrf-token-one',
    );

    LoginIdempotency::isDuplicate($request);

    expect(LoginIdempotency::isDuplicate($request))->toBeTrue();
});

it('does not dedupe submissions that differ only by password', function (): void {
    $shared = [
        'email' => 'user@theralink.test',
        'csrfToken' => 'csrf-token-one',
    ];

    ['request' => $firstRequest] = loginIdempotencyRequest(...$shared, password: 'guess-one');
    ['request' => $secondRequest] = loginIdempotencyRequest(...$shared, password: 'guess-two');

    expect(LoginIdempotency::isDuplicate($firstRequest))->toBeFalse()
        ->and(LoginIdempotency::isDuplicate($secondRequest))->toBeFalse();
});

it('normalizes the login identifier to lowercase before hashing', function (): void {
    ['request' => $uppercaseRequest] = loginIdempotencyRequest(
        'User@Theralink.test',
        'secret-password',
        'csrf-token-one',
    );
    ['request' => $lowercaseRequest] = loginIdempotencyRequest(
        'user@theralink.test',
        'secret-password',
        'csrf-token-one',
    );

    LoginIdempotency::isDuplicate($uppercaseRequest);

    expect(LoginIdempotency::isDuplicate($lowercaseRequest))->toBeTrue();
});

it('does not dedupe submissions that differ only by csrf token', function (): void {
    $shared = [
        'email' => 'user@theralink.test',
        'password' => 'secret-password',
    ];

    ['request' => $firstRequest] = loginIdempotencyRequest(...$shared, csrfToken: 'csrf-token-one');
    ['request' => $secondRequest] = loginIdempotencyRequest(...$shared, csrfToken: 'csrf-token-two');

    expect(LoginIdempotency::isDuplicate($firstRequest))->toBeFalse()
        ->and(LoginIdempotency::isDuplicate($secondRequest))->toBeFalse();
});

it('does not dedupe submissions that differ only by client ip', function (): void {
    $shared = [
        'email' => 'user@theralink.test',
        'password' => 'secret-password',
        'csrfToken' => 'csrf-token-one',
    ];

    ['request' => $firstRequest] = loginIdempotencyRequest(...$shared, ip: '127.0.0.1');
    ['request' => $secondRequest] = loginIdempotencyRequest(...$shared, ip: '10.0.0.2');

    expect(LoginIdempotency::isDuplicate($firstRequest))->toBeFalse()
        ->and(LoginIdempotency::isDuplicate($secondRequest))->toBeFalse();
});

it('uses the same fingerprint for phone logins after lowercasing', function (): void {
    ['request' => $firstRequest] = loginIdempotencyRequest(
        '+96171111222',
        'secret-password',
        'csrf-token-one',
    );
    ['request' => $secondRequest] = loginIdempotencyRequest(
        '+96171111222',
        'secret-password',
        'csrf-token-one',
    );

    LoginIdempotency::isDuplicate($firstRequest);

    expect(LoginIdempotency::isDuplicate($secondRequest))->toBeTrue();
});
