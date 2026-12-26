<?php

declare(strict_types=1);

use App\Core\Audit\Models\SystemError;
use App\Core\ExceptionHandling\SystemErrorReporter;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

/*
| B10: an error report never carries a phone, a patient name from a call argument, or a manage link token,
| neither in the system_errors row nor in the file log it mirrors to.
*/

beforeEach(fn () => Cache::flush());

it('masks the manage link token in the URL it reads from the request', function (): void {
    $token = str_repeat('Ab3_', 12);
    app()->instance('request', Request::create('/booking/'.$token.'/cancel/request', 'POST'));

    SystemErrorReporter::report('booking.test_failure', 'warning', ['booking_request_id' => 5]);

    $row = SystemError::query()->sole();
    expect($row->url)->toContain('/booking/[token]/cancel/request')->not->toContain($token)
        ->and($row->message_stack_trace)->not->toContain($token);
});

it('writes the same redaction to the file log as to the system_errors row', function (): void {
    $token = str_repeat('Ab3_', 12);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged): void {
        $logged[] = json_encode([$e->message, $e->context]);
    });

    SystemErrorReporter::report('booking.test_failure', 'error', [
        'url' => 'https://theralink.test/booking/'.$token,
        'error' => 'Recipient +96171123456 refused, contact rami@example.com',
        'nested' => ['to' => '+96171123457'],
    ]);

    $all = implode("\n", $logged).SystemError::query()->sole()->message_stack_trace;
    expect($logged)->not->toBeEmpty()
        ->and($all)->not->toContain($token)->not->toContain('+96171123456')->not->toContain('+96171123457')->not->toContain('rami@');
});

it('keeps call arguments out of the stored trace', function (): void {
    $failure = null;

    try {
        (fn (string $name, string $digits) => throw new RuntimeException('Something broke.'))('Rami Khoury', '96171123456');
    } catch (RuntimeException $failure) {
    }

    SystemErrorReporter::report('booking.test_failure', 'error', [], $failure);

    expect(SystemError::query()->sole()->message_stack_trace)->toContain('Something broke.')->toMatch('/\{closure[^}]*\}\(\)/')
        ->not->toContain('Rami')->not->toContain('96171123456');
});
