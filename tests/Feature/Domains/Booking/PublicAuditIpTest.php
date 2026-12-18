<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
| Part C, PB2: an audit row written for someone who is not signed in (a patient on the public booking link or
| the manage link) keeps the visitor's IP only as the booking HMAC and no user agent. Staff and signed in
| events (therapist accept, the patient portal) keep the raw IP and user agent as before.
*/

function auditIpOf(string $action): AuditLog
{
    return AuditLog::query()->where('action', $action)->sole();
}

function expectHashedClient(AuditLog $log): void
{
    expect($log->ip_address)->toBe(BookingRateLimits::auditIpHash('127.0.0.1'))
        ->and(strlen((string) $log->ip_address))->toBe(45)
        ->and($log->user_agent)->toBeNull()
        // The same HMAC as booking_requests.ip_hash, in another encoding.
        ->and(bin2hex((string) base64_decode(strtr(substr((string) $log->ip_address, 2), '-_', '+/'))))->toBe(BookingRateLimits::ipHash('127.0.0.1'));
}

function expectRawClient(AuditLog $log): void
{
    expect($log->ip_address)->toBe('127.0.0.1')->and($log->user_agent)->not->toBeNull();
}

it('stores the raw IP and user agent unless the caller asks for the hash', function (): void {
    $plain = app(AuditLogService::class)->log('patient.created');
    $hashed = app(AuditLogService::class)->log('booking_request.created', hashClientIp: fn (?string $ip): string => 'h:'.md5((string) $ip));

    expect($plain->ip_address)->toBe('127.0.0.1')->and($plain->user_agent)->not->toBeNull()
        ->and($hashed->ip_address)->toBe('h:'.md5('127.0.0.1'))->and($hashed->user_agent)->toBeNull();
});

it('hashes the IP of a public request and of a manage link cancel, with no user agent', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    auth()->logout();
    $request = acceptPending($therapist, $location);

    expectHashedClient(auditIpOf('booking_request.created'));

    $this->post('/booking/'.app(BookingTokenService::class)->forRequest($request->uuid).'/cancel/request');

    expectHashedClient(auditIpOf('booking_request.cancelled_by_patient'));
});

it('hashes the IP of a public direct confirm and of a manage link appointment cancel', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    auth()->logout();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null]);
    expect($result->status)->toBe('confirmed');

    expectHashedClient(auditIpOf('booking_request.confirmed_direct'));

    $this->post('/booking/'.app(BookingTokenService::class)->forRequest($result->request->uuid).'/cancel/appointment');

    expectHashedClient(auditIpOf('appointment.cancelled_by_patient'));
});

it('keeps the raw IP and user agent for a therapist accept', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData((int) $request->id));

    expectRawClient(auditIpOf('booking_request.accepted'));
});

it('keeps the raw IP and user agent for a signed in portal booking and portal cancel', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    $this->actingAs($viewer);

    app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'patientId' => $patient->id,
        'fullName' => null,
        'ip' => '127.0.0.1',
    ]), $viewer);
    expectRawClient(auditIpOf('booking_request.confirmed_direct'));

    app(CancelAppointmentByPatientAction::class)->executeForPortal((int) BookingRequest::query()->sole()->id, $viewer);
    expectRawClient(auditIpOf('appointment.cancelled_by_patient'));
});
