<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Actions\PurgeBookingRequestDataAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Jobs\ExpireBookingRequestsJob;
use App\Domains\Booking\Jobs\PurgeBookingRequestDataJob;
use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

function sweepExpire(): array
{
    return app(ExpireBookingRequestsAction::class)->execute();
}

// ─── Expiry ────────────────────────────────────────────────────────────────

it('expires a pending request exactly when its hold runs out and not before', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 24]);
    $request = acceptPending($therapist, $location);

    $this->travel(23)->hours();
    expect(sweepExpire())->toBe(['expired' => 0, 'voided' => 0])
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);

    $this->travel(61)->minutes();
    expect(sweepExpire())->toBe(['expired' => 1, 'voided' => 0])
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Expired);
});

it('expires at the slot start when that comes before the response window', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 72, 'min_notice_hours' => 0]);
    $request = acceptPending($therapist, $location, '71 123 456', 'Rami Khoury', ['date' => '2026-11-02', 'startTime' => '12:00']);

    $this->travel(119)->minutes();
    expect(sweepExpire()['expired'])->toBe(0);

    $this->travel(2)->minutes();
    expect(sweepExpire()['expired'])->toBe(1)->and($request->refresh()->status)->toBe(BookingRequestStatus::Expired);
});

it('never touches rows without an expiry, accepted rows or other final rows', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [5]);
    $nullExpiry = BookingRequest::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'status' => 'pending', 'expires_at' => null]);
    $direct = BookingRequest::factory()->confirmedDirectly()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id]);
    $rejected = BookingRequest::factory()->rejected()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'expires_at' => now()->subDay()]);

    $this->travel(10)->days();

    expect(sweepExpire())->toBe(['expired' => 0, 'voided' => 0])
        ->and($nullExpiry->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and($direct->refresh()->status)->toBe(BookingRequestStatus::Accepted)
        ->and($rejected->refresh()->status)->toBe(BookingRequestStatus::Rejected);
});

it('is idempotent: one expiry and one audit event per request, and nothing sent to the patient', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    $this->travel(25)->hours();

    expect(sweepExpire()['expired'])->toBe(1)
        ->and(sweepExpire()['expired'])->toBe(0)
        ->and(sweepExpire()['expired'])->toBe(0)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Expired)
        ->and(AuditLog::query()->where('action', 'booking_request.expired')->count())->toBe(1)
        ->and($channel->sent)->toBe([]);
});

it('audits the expiry as a system event with no actor', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location);
    $this->actingAs($therapist);
    $this->travel(25)->hours();

    sweepExpire();

    $log = AuditLog::query()->where('action', 'booking_request.expired')->sole();
    expect($log->actor_type)->toBe(AuditActorType::System)->and($log->user_id)->toBeNull()->and($log->new_values['status'])->toBe('expired');
});

it('sets decided_at to the moment the request ran out, so the manage link days count from it (A5, A9)', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 24]);
    $request = acceptPending($therapist, $location);
    $ranOut = CarbonImmutable::instance($request->expires_at);

    // The sweep runs late: the decision time is still when it ran out, not when it was noticed.
    $this->travel(30)->hours();
    sweepExpire();

    $request->refresh();
    expect($request->status)->toBe(BookingRequestStatus::Expired)
        ->and($request->decided_by)->toBeNull()
        ->and(CarbonImmutable::instance($request->decided_at)->equalTo($ranOut))->toBeTrue();
});

it('sets decided_at when it voids a request', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 72]);
    $request = acceptPending($therapist, $location);
    $therapist->therapistProfile->update(['subscription_ends_at' => now()->subDays(10)]);

    sweepExpire();

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Void)
        ->and($request->decided_at?->equalTo(now()))->toBeTrue();
});

it('keeps the slot free after the expiry of a hold, with codes on (edge 31 style release)', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 2]);
    config()->set('booking.otp_enabled', true);
    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
    createRequestPhone($therapist, '71 222 333', otpVerified: true);
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::SLOT_UNAVAILABLE);

    $this->travel(3)->hours();
    sweepExpire();
    createRequestPhone($therapist, '71 222 333', otpVerified: true);

    expect(createRequestSubmit($therapist, $location, ['date' => '2026-11-04'])->status)->toBe(R::PENDING);
});

it('lets only one of accept and expiry win (edge 6)', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [2]);
    $a = acceptPending($therapist, $location, '71 100 001');
    $b = acceptPending($therapist, $location, '71 100 002');

    // Accept first, then the sweep finds nothing to expire for it.
    expect(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($a->id))->status)->toBe(AcceptBookingRequestResult::ACCEPTED);
    $this->travel(25)->hours();
    expect(sweepExpire()['expired'])->toBe(1)
        ->and($a->refresh()->status)->toBe(BookingRequestStatus::Accepted)
        ->and($b->refresh()->status)->toBe(BookingRequestStatus::Expired);

    // The other order: expire first, then accept is refused and stays refused.
    expect(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($b->id))->status)->toBe(AcceptBookingRequestResult::ALREADY_HANDLED);
});

it('reports a request accept refuses as expired before the sweep ran (edge 4)', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 2]);
    $request = acceptPending($therapist, $location);
    $this->travel(3)->hours();

    expect(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id))->status)->toBe(AcceptBookingRequestResult::EXPIRED);

    sweepExpire();
    expect($request->refresh()->status)->toBe(BookingRequestStatus::Expired);
});

// ─── Void sweep (edge 10) ──────────────────────────────────────────────────

it('voids pending requests of a locked out therapist even before they expire', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 72]);
    $request = acceptPending($therapist, $location);

    // Subscription ended 10 days ago: past the 3 day grace.
    $therapist->therapistProfile->update(['subscription_ends_at' => now()->subDays(10)]);

    expect(sweepExpire())->toBe(['expired' => 0, 'voided' => 1])
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Void);
    expect(AuditLog::query()->where('action', 'booking_request.voided')->sole()->actor_type)->toBe(AuditActorType::System);

    expect(sweepExpire())->toBe(['expired' => 0, 'voided' => 0])
        ->and(AuditLog::query()->where('action', 'booking_request.voided')->count())->toBe(1);
});

it('does not void during the grace window, for other therapists, or accepted requests', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $pending = acceptPending($therapist, $location, '71 100 001');
    $accepted = BookingRequest::factory()->confirmedDirectly()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id]);

    // In the grace window: ended one day ago.
    $therapist->therapistProfile->update(['subscription_ends_at' => now()->subDay()]);
    expect(sweepExpire()['voided'])->toBe(0)->and($pending->refresh()->status)->toBe(BookingRequestStatus::Pending);

    [$other, , [$otherLocation]] = availabilityScenario();
    $otherPending = BookingRequest::factory()->create(['therapist_id' => $other->id, 'therapist_location_id' => $otherLocation->id, 'status' => 'pending', 'expires_at' => now()->addHours(5)]);
    $therapist->therapistProfile->update(['subscription_ends_at' => now()->subDays(10)]);

    expect(sweepExpire()['voided'])->toBe(1)
        ->and($pending->refresh()->status)->toBe(BookingRequestStatus::Void)
        ->and($accepted->refresh()->status)->toBe(BookingRequestStatus::Accepted)
        ->and($otherPending->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

// ─── Job wrappers and scheduler ────────────────────────────────────────────

it('exits at once while the feature flag is off', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    $this->travel(25)->hours();
    config()->set('booking.enabled', false);

    app()->call([new ExpireBookingRequestsJob, 'handle']);
    expect($request->refresh()->status)->toBe(BookingRequestStatus::Pending);

    config()->set('booking.enabled', true);
    app()->call([new ExpireBookingRequestsJob, 'handle']);
    expect($request->refresh()->status)->toBe(BookingRequestStatus::Expired);
});

it('schedules the expiry job every 5 minutes and the purge daily at 03:15 on one server without overlap', function (): void {
    $events = collect(app(Schedule::class)->events())->keyBy(fn ($e) => $e->description);

    $expire = $events['booking-expire-requests'];
    $purge = $events['booking-purge-request-data'];

    expect($expire->expression)->toBe('*/5 * * * *')
        ->and($expire->withoutOverlapping)->toBeTrue()
        ->and($expire->onOneServer)->toBeTrue()
        ->and($purge->expression)->toBe('15 3 * * *')
        ->and($purge->withoutOverlapping)->toBeTrue()
        ->and($purge->onOneServer)->toBeTrue();
});

// ─── Purge ─────────────────────────────────────────────────────────────────

function purgeable(User $therapist, TherapistLocation $location, string $state, string $closedAt): BookingRequest
{
    $request = BookingRequest::factory()->$state()->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'full_name' => 'Rami Khoury',
    ]);
    DB::table('booking_requests')->where('id', $request->id)->update(['updated_at' => $closedAt, 'decided_at' => $state === 'rejected' ? $closedAt : null]);

    return $request->refresh();
}

it('purges name and phone number 30 days after a final non accepted status and keeps the row, the status and the phone hash', function (string $state): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = purgeable($therapist, $location, $state, now()->subDays(31)->toDateTimeString());
    $hash = $request->phone_hash;
    $updated = $request->updated_at->toDateTimeString();

    $result = app(PurgeBookingRequestDataAction::class)->execute();

    $request->refresh();

    expect($result['purged'])->toBe(1)
        ->and($request->full_name)->toBeNull()
        ->and($request->phone_e164)->toBeNull()
        ->and($request->purged_at)->not->toBeNull()
        ->and($request->phone_hash)->toBe($hash)
        ->and($request->status->isFinal())->toBeTrue()
        ->and($request->updated_at->toDateTimeString())->toBe($updated);
    expect(AuditLog::query()->where('action', 'booking_request.purged')->sole()->actor_type)->toBe(AuditActorType::System);
})->with(['rejected', 'expired', 'cancelledByPatient', 'void']);

it('does not purge before 30 days, pending, accepted or already purged rows', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [5]);
    $young = purgeable($therapist, $location, 'rejected', now()->subDays(29)->toDateTimeString());
    $pending = BookingRequest::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'full_name' => 'Pending Person', 'expires_at' => now()->subDays(40)]);
    $accepted = BookingRequest::factory()->accepted()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'full_name' => 'Accepted Person']);
    DB::table('booking_requests')->where('id', $accepted->id)->update(['updated_at' => now()->subDays(60)->toDateTimeString(), 'decided_at' => now()->subDays(60)->toDateTimeString()]);
    $old = purgeable($therapist, $location, 'rejected', now()->subDays(40)->toDateTimeString());

    expect(app(PurgeBookingRequestDataAction::class)->execute()['purged'])->toBe(1)
        ->and(app(PurgeBookingRequestDataAction::class)->execute()['purged'])->toBe(0)
        ->and($young->refresh()->full_name)->toBe('Rami Khoury')
        ->and($pending->refresh()->full_name)->toBe('Pending Person')
        ->and($accepted->refresh()->full_name)->toBe('Accepted Person')
        ->and($old->refresh()->purged_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'booking_request.purged')->count())->toBe(1);
});

it('never purges an accepted request, however old: name and phone stay', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $accepted = BookingRequest::factory()->accepted()->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'full_name' => 'Accepted Person', 'phone_e164' => '+96171123456',
    ]);
    $old = now()->subDays(400)->toDateTimeString();
    DB::table('booking_requests')->where('id', $accepted->id)->update(['updated_at' => $old, 'decided_at' => $old]);

    expect(app(PurgeBookingRequestDataAction::class)->execute()['purged'])->toBe(0);

    $accepted->refresh();
    expect($accepted->full_name)->toBe('Accepted Person')
        ->and($accepted->phone_e164)->toBe('+96171123456')
        ->and($accepted->purged_at)->toBeNull();
});

it('does not touch the phone of a final request younger than 30 days or of a pending one', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $young = purgeable($therapist, $location, 'rejected', now()->subDays(29)->toDateTimeString());
    $pending = BookingRequest::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'phone_e164' => '+96171222333']);

    app(PurgeBookingRequestDataAction::class)->execute();

    expect($young->refresh()->phone_e164)->not->toBeNull()->and($pending->refresh()->phone_e164)->toBe('+96171222333');
});

it('removes the phone number from a request an older purge already stripped of the name', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = purgeable($therapist, $location, 'rejected', now()->subDays(45)->toDateTimeString());
    $request->forceFill(['full_name' => null, 'purged_at' => now()->subDays(10)])->saveQuietly();
    expect($request->refresh()->phone_e164)->not->toBeNull();
    $purgedAt = $request->purged_at->toDateTimeString();

    expect(app(PurgeBookingRequestDataAction::class)->execute()['purged'])->toBe(1);

    expect($request->refresh()->phone_e164)->toBeNull()->and($request->purged_at->toDateTimeString())->toBe($purgedAt);
});

it('purges at exactly the boundary of 30 days', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $at = purgeable($therapist, $location, 'expired', now()->subDays(30)->addMinute()->toDateTimeString());

    expect(app(PurgeBookingRequestDataAction::class)->execute()['purged'])->toBe(0);

    $this->travel(2)->minutes();
    expect(app(PurgeBookingRequestDataAction::class)->execute()['purged'])->toBe(1);
});

it('deletes booking OTPs older than 24 hours and keeps newer ones', function (): void {
    [$therapist] = acceptSetUp();
    $make = fn (string $age) => BookingOtp::query()->create([
        'therapist_id' => $therapist->id, 'phone_hash' => str_repeat('a', 64), 'code_hash' => 'x', 'attempts' => 0,
        'expires_at' => now()->addMinutes(5), 'created_at' => now()->sub($age),
    ]);
    $old = $make('25 hours');
    $recent = $make('23 hours');

    $result = app(PurgeBookingRequestDataAction::class)->execute();

    expect($result['otps_deleted'])->toBe(1)
        ->and(BookingOtp::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(BookingOtp::query()->whereKey($recent->id)->exists())->toBeTrue();
});

it('exits the purge job while the flag is off and runs it when on', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = purgeable($therapist, $location, 'rejected', now()->subDays(40)->toDateTimeString());

    config()->set('booking.enabled', false);
    app()->call([new PurgeBookingRequestDataJob, 'handle']);
    expect($request->refresh()->purged_at)->toBeNull();

    config()->set('booking.enabled', true);
    app()->call([new PurgeBookingRequestDataJob, 'handle']);
    expect($request->refresh()->purged_at)->not->toBeNull();
});

it('does not reopen a manage link by purging it', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);
    $created->request->update(['status' => 'expired']);

    $this->travel(31)->days();
    app(PurgeBookingRequestDataAction::class)->execute();

    $this->get('/booking/'.$created->plainToken)->assertNotFound();
});
