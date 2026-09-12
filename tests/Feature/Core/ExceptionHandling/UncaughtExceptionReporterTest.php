<?php

declare(strict_types=1);

use App\Core\ExceptionHandling\UncaughtExceptionReporter;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Psy\Exception\BreakException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('records a generic uncaught exception to system_errors with message and stack trace', function () {
    $logs = listenForLogEntries();

    app(UncaughtExceptionReporter::class)->report(new RuntimeException('boom inside service'));

    assertLogged($logs, 'exception.uncaught', 'error', function (array $context): bool {
        return ($context['exception_class'] ?? null) === RuntimeException::class
            && str_contains((string) ($context['message'] ?? ''), 'boom inside service')
            && str_contains((string) ($context['trace'] ?? ''), 'UncaughtExceptionReporterTest');
    });

    assertSystemErrorRecorded('exception.uncaught', function (string $trace): bool {
        return str_contains($trace, 'boom inside service');
    });
});

it('captures the authenticated user_id when one is present', function () {
    $logs = listenForLogEntries();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    app(UncaughtExceptionReporter::class)->report(new LogicException('with user'));

    assertLogged($logs, 'exception.uncaught', 'error', function (array $context) use ($admin): bool {
        return ($context['user_id'] ?? null) === (int) $admin->getKey();
    });

    $error = assertSystemErrorRecorded('exception.uncaught');
    expect($error->user_id)->toBe((int) $admin->getKey());
});

it('skips NotFoundHttpException (404)', function () {
    $before = SystemError::query()->count();
    $logs = listenForLogEntries();

    app(UncaughtExceptionReporter::class)->report(new NotFoundHttpException);

    expect($logs->entries)->toBeEmpty()
        ->and(SystemError::query()->count())->toBe($before);
});

it('skips AuthenticationException (401)', function () {
    $before = SystemError::query()->count();
    $logs = listenForLogEntries();

    app(UncaughtExceptionReporter::class)->report(new AuthenticationException);

    expect($logs->entries)->toBeEmpty()
        ->and(SystemError::query()->count())->toBe($before);
});

it('skips ValidationException (422)', function () {
    $before = SystemError::query()->count();
    $logs = listenForLogEntries();

    $validator = validator(['x' => null], ['x' => 'required']);

    app(UncaughtExceptionReporter::class)->report(new ValidationException($validator));

    expect($logs->entries)->toBeEmpty()
        ->and(SystemError::query()->count())->toBe($before);
});

it('skips AuthorizationException (403)', function () {
    $before = SystemError::query()->count();
    $logs = listenForLogEntries();

    app(UncaughtExceptionReporter::class)->report(new AuthorizationException('nope'));

    expect($logs->entries)->toBeEmpty()
        ->and(SystemError::query()->count())->toBe($before);
});

it('skips HttpException with status < 500 (e.g. 429)', function () {
    $before = SystemError::query()->count();
    $logs = listenForLogEntries();

    app(UncaughtExceptionReporter::class)->report(new HttpException(429, 'rate limited'));

    expect($logs->entries)->toBeEmpty()
        ->and(SystemError::query()->count())->toBe($before);
});

it('skips Psy BreakException', function () {
    $before = SystemError::query()->count();
    $logs = listenForLogEntries();

    app(UncaughtExceptionReporter::class)->report(new BreakException);

    expect($logs->entries)->toBeEmpty()
        ->and(SystemError::query()->count())->toBe($before);
});

it('logs HttpException with status >= 500 (e.g. 503) to system_errors', function () {
    $logs = listenForLogEntries();

    app(UncaughtExceptionReporter::class)->report(new HttpException(503, 'service down'));

    assertLogged($logs, 'exception.uncaught', 'error', function (array $context): bool {
        return str_contains((string) ($context['message'] ?? ''), 'service down');
    });

    assertSystemErrorRecorded('exception.uncaught', fn (string $trace): bool => str_contains($trace, 'service down'));
});

it('never bubbles when system error recording itself throws', function () {
    Log::partialMock()
        ->shouldReceive('error')
        ->andThrow(new RuntimeException('file log down'));

    expect(fn () => app(UncaughtExceptionReporter::class)->report(new RuntimeException('original failure')))
        ->not->toThrow(Throwable::class);
});

it('records errors thrown from controller routes through the global exception handler', function () {
    $logs = listenForLogEntries();

    Illuminate\Support\Facades\Route::get('/__test_throw', function (): void {
        throw new RuntimeException('route blew up');
    });

    $response = $this->get('/__test_throw');

    expect($response->status())->toBe(500);

    assertLogged($logs, 'exception.uncaught', 'error', function (array $context): bool {
        return str_contains((string) ($context['message'] ?? ''), 'route blew up')
            && str_contains((string) ($context['url'] ?? ''), '/__test_throw');
    });

    assertSystemErrorRecorded('exception.uncaught', function (string $trace): bool {
        return str_contains($trace, 'route blew up');
    });
});
