<?php

declare(strict_types=1);

use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\System_Loggings\Interface\Repositories\ISystemErrorRepository;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\System_Loggings\Repositories\SystemErrorRepository;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Psy\Exception\BreakException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('binds the system error repository interface to the eloquent implementation', function () {
    expect(app(ISystemErrorRepository::class))->toBeInstanceOf(SystemErrorRepository::class);
});

it('persists a generic uncaught exception with message and stack trace', function () {
    $reporter = app(SystemErrorReporter::class);

    $reporter->report(new \RuntimeException('boom inside service'));

    expect(SystemError::query()->count())->toBe(1);

    $row = SystemError::query()->first();
    expect($row)->not->toBeNull();
    expect($row->message_stack_trace)->toContain('boom inside service');
    expect($row->message_stack_trace)->toContain('SystemErrorReporterTest');
    expect($row->user_id)->toBeNull();
});

it('captures the authenticated user_id when one is present', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    app(SystemErrorReporter::class)->report(new \LogicException('with user'));

    $row = SystemError::query()->first();
    expect($row)->not->toBeNull();
    expect((int) $row->user_id)->toBe((int) $admin->getKey());
});

it('skips NotFoundHttpException (404)', function () {
    app(SystemErrorReporter::class)->report(new NotFoundHttpException());

    expect(SystemError::query()->count())->toBe(0);
});

it('skips AuthenticationException (401)', function () {
    app(SystemErrorReporter::class)->report(new AuthenticationException());

    expect(SystemError::query()->count())->toBe(0);
});

it('skips ValidationException (422)', function () {
    $validator = validator(['x' => null], ['x' => 'required']);

    app(SystemErrorReporter::class)->report(new ValidationException($validator));

    expect(SystemError::query()->count())->toBe(0);
});

it('skips AuthorizationException (403)', function () {
    app(SystemErrorReporter::class)->report(new AuthorizationException('nope'));

    expect(SystemError::query()->count())->toBe(0);
});

it('skips HttpException with status < 500 (e.g. 429)', function () {
    app(SystemErrorReporter::class)->report(new HttpException(429, 'rate limited'));

    expect(SystemError::query()->count())->toBe(0);
});

it('skips BreakException from a normal Tinker exit', function () {
    app(SystemErrorReporter::class)->report(new BreakException('Goodbye', 0));

    expect(SystemError::query()->count())->toBe(0);
});

it('persists HttpException with status >= 500 (e.g. 503)', function () {
    app(SystemErrorReporter::class)->report(new HttpException(503, 'service down'));

    $row = SystemError::query()->first();
    expect($row)->not->toBeNull();
    expect($row->message_stack_trace)->toContain('service down');
});

it('never bubbles when the repository itself throws', function () {
    $this->app->bind(ISystemErrorRepository::class, function () {
        return new class implements ISystemErrorRepository {
            public function create(array $data): SystemError
            {
                throw new \RuntimeException('DB exploded mid-log');
            }

            public function countAll(): int
            {
                return 0;
            }

            public function countCreatedSince(\Carbon\Carbon $moment): int
            {
                return 0;
            }

            public function countWithUserSince(\Carbon\Carbon $moment): int
            {
                return 0;
            }

            public function countWithoutUserSince(\Carbon\Carbon $moment): int
            {
                return 0;
            }

            public function paginateForAdmin(int $page, int $perPage, int $maxPages): \Illuminate\Pagination\LengthAwarePaginator
            {
                return new \Illuminate\Pagination\LengthAwarePaginator([], 0, max(1, $perPage), 1);
            }

            public function deleteById(int $id): bool
            {
                return false;
            }

            public function deleteManyByIds(array $ids): int
            {
                return 0;
            }
        };
    });

    // Must NOT throw — secondary failure must be swallowed.
    app(SystemErrorReporter::class)->report(new \RuntimeException('original failure'));

    expect(SystemError::query()->count())->toBe(0);
});

it('records errors thrown from controller routes through the global exception handler', function () {
    \Illuminate\Support\Facades\Route::get('/__test_throw', function (): void {
        throw new \RuntimeException('route blew up');
    });

    // Let Laravel's normal exception handler run so withExceptions(report()) is invoked.
    $response = $this->get('/__test_throw');

    expect($response->status())->toBe(500);

    $row = SystemError::query()->first();
    expect($row)->not->toBeNull();
    expect($row->message_stack_trace)->toContain('route blew up');
    expect($row->url)->toContain('/__test_throw');
});
