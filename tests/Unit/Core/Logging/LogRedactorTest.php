<?php

declare(strict_types=1);

use App\Core\Logging\LogRedactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Log\Events\MessageLogged;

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
