<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Booking\Actions\RejectBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

function reject(array $ids, string $code = 'time_unavailable', ?string $text = null): App\Domains\Booking\DTO\RejectBookingRequestResult
{
    return app(RejectBookingRequestAction::class)->execute(new RejectBookingRequestData($ids, $code, $text));
}

it('rejects a pending request with the reason text, the decider and an audit event', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    $result = reject([$request->id], 'time_unavailable');

    $request->refresh();
    $log = AuditLog::query()->where('action', 'booking_request.rejected')->sole();

    expect($result->rejectedIds)->toBe([$request->id])
        ->and($request->status)->toBe(BookingRequestStatus::Rejected)
        ->and($request->reject_reason)->toBe('Time no longer available')
        ->and($request->decided_by)->toBe($therapist->id)
        ->and($request->decided_at)->not->toBeNull()
        ->and($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->user_id)->toBe($therapist->id)
        ->and($log->new_values['reason'])->toBe('time_unavailable')
        ->and($log->new_values)->not->toHaveKey('reason_text');
});

it('uses the fixed text for each listed reason', function (string $code, string $text): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    reject([$request->id], $code);

    expect($request->refresh()->reject_reason)->toBe($text);
})->with([
    ['time_unavailable', 'Time no longer available'],
    ['not_taking_new', 'Not taking new patients right now'],
    ['contact_clinic', 'Please contact the clinic'],
]);

it('sanitizes the free text reason to one clean line', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    reject([$request->id], 'other', "  I am away\n\n this   week\t\x07 sorry  ");

    $log = AuditLog::query()->where('action', 'booking_request.rejected')->sole();

    expect($request->refresh()->reject_reason)->toBe('I am away this week sorry')
        ->and($log->new_values['reason'])->toBe('other')
        ->and($log->new_values['reason_text'])->toBe('I am away this week sorry');
});

it('refuses an empty or too long free text and an unknown reason without rejecting anything', function (string $code, ?string $text, string $key): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    expect(fn () => reject([$request->id], $code, $text))->toThrow(ValidationException::class)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);
})->with([
    'empty other' => ['other', '   ', 'reason_text'],
    'null other' => ['other', null, 'reason_text'],
    'too long' => ['other', str_repeat('a', 201), 'reason_text'],
    'unknown' => ['made_up', null, 'reason'],
]);

it('accepts exactly 200 characters', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    reject([$request->id], 'other', str_repeat('a', 200));

    expect(mb_strlen($request->refresh()->reject_reason))->toBe(200);
});

it('releases the hold of a verified request so the slot is offered again, with codes on (edge 31)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    config()->set('booking.otp_enabled', true);
    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    $request = createRequestSubmit($therapist, $location)->request;
    createRequestPhone($therapist, '71 222 333', otpVerified: true);
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::SLOT_UNAVAILABLE);

    reject([$request->id]);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
});

it('bulk rejects several with one reason and skips ones that are not pending or not theirs', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [5]);
    $a = acceptPending($therapist, $location, '71 100 001');
    $b = acceptPending($therapist, $location, '71 100 002');
    $already = acceptPending($therapist, $location, '71 100 003');
    $already->update(['status' => 'cancelled_by_patient']);

    [$other] = availabilityScenario();
    $foreign = BookingRequest::factory()->create(['therapist_id' => $other->id, 'status' => 'pending', 'expires_at' => now()->addHour()]);

    $result = reject([$a->id, $b->id, $already->id, $foreign->id, 999999, $a->id], 'not_taking_new');

    expect($result->rejectedIds)->toBe([$a->id, $b->id])
        ->and($result->skippedIds)->toBe([$already->id, $foreign->id, 999999])
        ->and($a->refresh()->reject_reason)->toBe('Not taking new patients right now')
        ->and($already->refresh()->status)->toBe(BookingRequestStatus::CancelledByPatient)
        ->and($foreign->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

it('does not reject twice and keeps the first reason', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    reject([$request->id], 'time_unavailable');
    $second = reject([$request->id], 'contact_clinic');

    expect($second->rejectedIds)->toBe([])->and($second->skippedIds)->toBe([$request->id])
        ->and($request->refresh()->reject_reason)->toBe('Time no longer available')
        ->and(AuditLog::query()->where('action', 'booking_request.rejected')->count())->toBe(1);
});

it('requires a signed in physiotherapist', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    auth()->logout();

    expect(fn () => reject([$request->id]))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});
