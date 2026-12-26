<?php

declare(strict_types=1);

use App\Core\Logging\LogRedactor;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

it('describes slow query bindings without emitting raw values', function (): void {
    $context = LogRedactor::slowQueryContext(
        'update patients set diagnosis = ? where id = ?',
        ['Rotator cuff tendinopathy', 42],
        1250,
    );

    expect($context)->toMatchArray([
        'sql' => 'update patients set diagnosis = ? where id = ?',
        'binding_count' => 2,
        'binding_types' => ['string', 'int'],
        'time_ms' => 1250,
    ])->and(json_encode($context))->not->toContain('Rotator cuff');
});

it('masks email addresses for log output', function (): void {
    expect(LogRedactor::maskEmail('jane.doe@example.com'))->toBe('j***@example.com')
        ->and(LogRedactor::maskContact('jane.doe@example.com'))->toBe('j***@example.com');
});

it('masks phone-like login identifiers for log output', function (): void {
    expect(LogRedactor::maskContact('+96171234567'))->toBe('***67');
});

it('masks email substrings inside exception messages', function (): void {
    $context = LogRedactor::exceptionContext(
        new RuntimeException('Failed for jane.doe@example.com'),
        null,
        null,
    );

    expect($context['message'])->toBe('Failed for j***@example.com')
        ->and($context['message'])->not->toContain('jane.doe@example.com');
});

it('masks phone substrings inside exception traces', function (): void {
    $exception = new RuntimeException('delivery failed');
    $context = LogRedactor::exceptionContext(
        $exception,
        'https://theralink.test/admin',
        42,
    );

    $traceWithPhone = $exception->getTraceAsString()."\ncontact: +96171234567";
    $maskedTrace = LogRedactor::maskSensitiveSubstrings($traceWithPhone);

    expect($maskedTrace)->toContain('***67')
        ->and($maskedTrace)->not->toContain('+96171234567')
        ->and($context)->toMatchArray([
            'exception_class' => RuntimeException::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'url' => 'https://theralink.test/admin',
            'user_id' => 42,
        ]);
});

it('writes exception traces without the call arguments', function (): void {
    $exception = null;

    try {
        (fn (string $name, string $digits, string $token) => throw new RuntimeException('boom'))('Rami Khoury', '96171123456', 'secret-token');
    } catch (RuntimeException $exception) {
    }

    $context = LogRedactor::exceptionContext($exception, null, null);

    expect($exception->getTraceAsString())->toContain('Rami Khoury')
        ->and($context['trace'])->toStartWith('#0 ')->toMatch('/\{closure[^}]*\}\(\)/')->toEndWith('{main}')
        ->not->toContain('Rami')->not->toContain('96171123456')->not->toContain('secret-token');
});

it('truncates exception traces to 65000 characters', function (): void {
    $recurse = null;
    $recurse = function (int $remaining) use (&$recurse): void {
        if ($remaining > 0) {
            $recurse($remaining - 1);

            return;
        }

        throw new RuntimeException('trace overflow');
    };

    try {
        $recurse(600);
    } catch (RuntimeException $exception) {
        $context = LogRedactor::exceptionContext($exception, null, null);

        expect(strlen($exception->getTraceAsString()))->toBeGreaterThan(65000)
            ->and(strlen($context['trace']))->toBe(65000);

        return;
    }

    throw new RuntimeException('Expected nested exception');
});

it('does not write raw clinical bindings when slow query logging runs', function (): void {
    /** @var list<MessageLogged> $logged */
    $logged = [];

    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event;
    });

    $listener = static function ($query): void {
        if ($query->time >= 0) {
            logger()->warning(
                'Slow query detected',
                LogRedactor::slowQueryContext($query->sql, $query->bindings, $query->time),
            );
        }
    };

    DB::listen($listener);

    DB::table('users')->where('id', 1)->update(['first_name' => 'Plaintext first name']);

    expect($logged)->not->toBeEmpty();

    $payload = json_encode($logged[0]->context ?? []);

    expect($payload)->not->toContain('Plaintext first name')
        ->and($logged[0]->context['binding_count'] ?? null)->toBeGreaterThan(0);
});

it('does not write raw emails in activation success logs', function (): void {
    /** @var list<MessageLogged> $logged */
    $logged = [];

    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event;
    });

    $email = 'activated.user@theralink.test';

    logger()->info('Activation: account activated successfully', [
        'user_id' => 99,
        'masked_contact' => LogRedactor::maskContact($email),
    ]);

    expect($logged)->toHaveCount(1);

    $payload = json_encode($logged[0]->context ?? []);

    expect($payload)->not->toContain($email)
        ->and($logged[0]->context['masked_contact'] ?? null)->toBe(LogRedactor::maskContact($email));
});
