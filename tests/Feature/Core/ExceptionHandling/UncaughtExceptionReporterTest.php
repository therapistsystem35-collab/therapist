<?php

declare(strict_types=1);

use App\Core\ExceptionHandling\UncaughtExceptionReporter;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Psy\Exception\BreakException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('logs a generic uncaught exception to LogBull with message and stack trace', function () {
    $logs = listenForLogBullEntries();

    app(UncaughtExceptionReporter::class)->report(new \RuntimeException('boom inside service'));

    assertLogBullLogged($logs, 'exception.uncaught', 'error', function (array $context): bool {
        return ($context['exception_class'] ?? null) === \RuntimeException::class
            && str_contains((string) ($context['message'] ?? ''), 'boom inside service')
            && str_contains((string) ($context['trace'] ?? ''), 'UncaughtExceptionReporterTest');
    });
});

it('captures the authenticated user_id when one is present', function () {
    $logs = listenForLogBullEntries();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    app(UncaughtExceptionReporter::class)->report(new \LogicException('with user'));

    assertLogBullLogged($logs, 'exception.uncaught', 'error', function (array $context) use ($admin): bool {
        return ($context['user_id'] ?? null) === (int) $admin->getKey();
    });
});

it('skips NotFoundHttpException (404)', function () {
    $logs = listenForLogBullEntries();

    app(UncaughtExceptionReporter::class)->report(new NotFoundHttpException());

    expect($logs->entries)->toBeEmpty();
});

it('skips AuthenticationException (401)', function () {
    $logs = listenForLogBullEntries();

    app(UncaughtExceptionReporter::class)->report(new AuthenticationException());

    expect($logs->entries)->toBeEmpty();
});

it('skips ValidationException (422)', function () {
    $logs = listenForLogBullEntries();

    $validator = validator(['x' => null], ['x' => 'required']);

    app(UncaughtExceptionReporter::class)->report(new ValidationException($validator));

    expect($logs->entries)->toBeEmpty();
});

it('skips AuthorizationException (403)', function () {
    $logs = listenForLogBullEntries();

    app(UncaughtExceptionReporter::class)->report(new AuthorizationException('nope'));

    expect($logs->entries)->toBeEmpty();
});

it('skips HttpException with status < 500 (e.g. 429)', function () {
    $logs = listenForLogBullEntries();

    app(UncaughtExceptionReporter::class)->report(new HttpException(429, 'rate limited'));

    expect($logs->entries)->toBeEmpty();
});

it('skips BreakException from a normal Tinker exit', function () {
    $logs = listenForLogBullEntries();

    app(UncaughtExceptionReporter::class)->report(new BreakException('Goodbye', 0));

    expect($logs->entries)->toBeEmpty();
});

it('logs HttpException with status >= 500 (e.g. 503) to LogBull', function () {
    $logs = listenForLogBullEntries();

    app(UncaughtExceptionReporter::class)->report(new HttpException(503, 'service down'));

    assertLogBullLogged($logs, 'exception.uncaught', 'error', function (array $context): bool {
        return str_contains((string) ($context['message'] ?? ''), 'service down');
    });
});

it('never bubbles when LogBull logging itself throws', function () {
    Log::partialMock()
        ->shouldReceive('channel')
        ->with('logbull')
        ->andThrow(new \RuntimeException('LogBull down'));

    expect(fn () => app(UncaughtExceptionReporter::class)->report(new \RuntimeException('original failure')))
        ->not->toThrow(\Throwable::class);
});

it('records errors thrown from controller routes through the global exception handler', function () {
    $logs = listenForLogBullEntries();

    \Illuminate\Support\Facades\Route::get('/__test_throw', function (): void {
        throw new \RuntimeException('route blew up');
    });

    $response = $this->get('/__test_throw');

    expect($response->status())->toBe(500);

    assertLogBullLogged($logs, 'exception.uncaught', 'error', function (array $context): bool {
        return str_contains((string) ($context['message'] ?? ''), 'route blew up')
            && str_contains((string) ($context['url'] ?? ''), '/__test_throw');
    });
});
