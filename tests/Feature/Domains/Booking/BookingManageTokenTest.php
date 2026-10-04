<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Channels\LogMessageChannel;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingTokenService;
use Illuminate\Support\Facades\Log;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/**
 * The manage link secret (spec 13.2, review decision 4): its own key, 40 or more URL safe characters,
 * only the hash stored, the uuid alone opens nothing, the token never reaches a log or an audit row.
 */
it('derives the token under BOOKING_MANAGE_TOKEN_KEY and throws when it is missing, with no fallback to APP_KEY', function (): void {
    expect(config('app.key'))->not->toBe('')->and(config('booking.manage_token_key'))->not->toBeEmpty();

    foreach ([null, '', '   '] as $missing) {
        config()->set('booking.manage_token_key', $missing);
        expect(fn () => app(BookingTokenService::class)->forRequest('a-uuid'))
            ->toThrow(RuntimeException::class, 'BOOKING_MANAGE_TOKEN_KEY is not set');
    }

    expect(file_get_contents(base_path('app/Domains/Booking/Services/BookingTokenService.php')))->not->toContain('app.key');
});

it('documents the key in .env.example with an empty value', function (): void {
    $example = file_get_contents(base_path('.env.example'));

    expect($example)->toMatch('/^BOOKING_MANAGE_TOKEN_KEY=$/m');
});

it('makes tokens of at least 40 URL safe characters that depend on the key and the uuid', function (): void {
    $tokens = app(BookingTokenService::class);
    $token = $tokens->forRequest('11111111-1111-4111-8111-111111111111');

    expect(strlen($token))->toBeGreaterThanOrEqual(40)
        ->and($token)->toMatch('/^[A-Za-z0-9_-]+$/')
        ->and($tokens->forRequest('11111111-1111-4111-8111-111111111111'))->toBe($token)
        ->and($tokens->forRequest('22222222-2222-4222-8222-222222222222'))->not->toBe($token);

    config()->set('booking.manage_token_key', 'a-different-key');
    expect($tokens->forRequest('11111111-1111-4111-8111-111111111111'))->not->toBe($token);
});

it('stores only the sha256 hash of the token, never the token', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestVerify($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);
    $row = (array) Illuminate\Support\Facades\DB::table('booking_requests')->where('id', $created->request->id)->first();

    expect($row['manage_token_hash'])->toBe(hash('sha256', $created->plainToken))
        ->and(json_encode($row))->not->toContain($created->plainToken);
});

it('does not open the manage page with the uuid, the stored hash or a made up token', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestVerify($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);
    $request = BookingRequest::query()->findOrFail($created->request->id);

    $this->get('/booking/'.$created->plainToken)->assertOk();
    $this->get('/booking/'.$request->uuid)->assertNotFound();
    $this->get('/booking/'.str_repeat($request->uuid, 2))->assertNotFound();
    $this->get('/booking/'.$request->manage_token_hash)->assertNotFound();
    $this->get('/booking/'.str_repeat('a', 48))->assertNotFound();
});

it('keeps links already handed out working after the key rotates, but a later derived link no longer matches', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestVerify($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);
    $request = BookingRequest::query()->findOrFail($created->request->id);

    config()->set('booking.manage_token_key', 'rotated-key-rotated-key-rotated-key');
    $rederived = app(BookingTokenService::class)->forRequest($request->uuid);

    $this->get('/booking/'.$created->plainToken)->assertOk();
    $this->get('/booking/'.$rederived)->assertNotFound();
});

it('never writes the token into an audit row', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestVerify($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);
    $this->get('/booking/'.$created->plainToken)->assertOk();
    $this->post('/booking/'.$created->plainToken.'/cancel/request');

    expect(AuditLog::query()->count())->toBeGreaterThan(0);
    foreach (AuditLog::query()->get() as $row) {
        expect(json_encode($row->getAttributes()))->not->toContain($created->plainToken)
            ->not->toContain(hash('sha256', $created->plainToken));
    }
});

it('masks the token in the message log, in error urls and in redacted messages', function (): void {
    $token = app(BookingTokenService::class)->forRequest('33333333-3333-4333-8333-333333333333');
    $link = url('/booking/'.$token);

    Log::shouldReceive('channel')->with('messages')->once()->andReturnSelf();
    Log::shouldReceive('info')->once()->withArgs(function (string $message, array $context) use ($token): bool {
        $json = json_encode($context, JSON_UNESCAPED_SLASHES);

        return ! str_contains($json, $token) && str_contains($json, '/booking/[token]');
    });

    (new LogMessageChannel)->send(new MessageData(to: 'whatsapp:+96171123456', body: '', variables: ['1' => 'Rami', '6' => $link], contentSid: 'HX1'));

    $context = LogRedactor::exceptionContext(new RuntimeException("Failed on {$link}"), $link, null);

    expect(json_encode($context))->not->toContain($token)
        ->and($context['url'])->toBe(url('/booking/[token]'))
        ->and(LogRedactor::maskSensitiveSubstrings('see /booking/short and /booking/'.$token))->toBe('see /booking/short and /booking/[token]');
});
