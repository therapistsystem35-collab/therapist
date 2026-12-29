<?php

declare(strict_types=1);

/*
 * Nobody answers (decision 5, group H). Test names carry the scenario ids of
 * docs/najdi/audits/booking-final/scenarios.md.
 */

use App\Core\Audit\Models\SystemError;
use App\Domains\Booking\Actions\ExpireBookingRequestsAction;
use App\Domains\Booking\Jobs\ExpireBookingRequestsJob;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingExpiryWatchdog;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';

/** Monday 2 Nov 2026 10:00 Beirut; returns [therapist, location]. */
function expirySetUp(array $settings = [], array $capacities = [1]): array
{
    [$therapist, $locations] = createRequestSetUp($settings, $capacities);
    Mail::fake();
    Cache::flush();

    return [$therapist, $locations[0]];
}

function expiryRequest(User $therapist, TherapistLocation $location, array $overrides = [], string $phone = '71 123 456'): BookingRequest
{
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, $overrides);

    return BookingRequest::query()->findOrFail($result->request->id);
}

it('H01 the request expires after the response window of 2, 24 and 72 hours', function (int $hours): void {
    [$therapist, $location] = expirySetUp(['response_window_hours' => $hours]);
    $request = expiryRequest($therapist, $location, ['date' => '2026-11-11']);

    expect($request->expires_at->getTimestamp())->toBe(now()->addHours($hours)->getTimestamp());

    test()->travelTo(now()->addHours($hours)->subMinute());
    app(ExpireBookingRequestsAction::class)->execute();
    expect($request->refresh()->status->value)->toBe('pending');

    test()->travelTo(now()->addMinute());
    app(ExpireBookingRequestsAction::class)->execute();
    expect($request->refresh()->status->value)->toBe('expired');
})->with([2, 24, 72]);

it('H02 an appointment sooner than the window expires at the appointment time', function (): void {
    [$therapist, $location] = expirySetUp(['response_window_hours' => 72]);
    $request = expiryRequest($therapist, $location);

    expect($request->expires_at->format('Y-m-d H:i'))
        ->toBe(CarbonImmutable::parse('2026-11-04 10:00', 'Asia/Beirut')->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i'));
});

it('H04 H07 a request past its expiry holds no time and is not listed, even before the job runs', function (): void {
    [$therapist, $location] = expirySetUp(['response_window_hours' => 2]);
    $first = expiryRequest($therapist, $location);
    test()->travelTo(now()->addHours(3));

    expect(app(BookingRequestSheetService::class)->rows((int) $therapist->id))->toBe([]);

    $second = expiryRequest($therapist, $location, [], '70 111 222');
    expect($second->id)->not->toBe($first->id)
        ->and($second->status->value)->toBe('pending');
});

it('H07 a stopped expiry job is reported to the admin once an hour', function (): void {
    [$therapist, $location] = expirySetUp(['response_window_hours' => 2]);
    expiryRequest($therapist, $location);
    $watchdog = app(BookingExpiryWatchdog::class);

    test()->travelTo(now()->addHours(2)->addMinutes(10));
    $watchdog->check();
    expect(SystemError::query()->count())->toBe(0);

    test()->travelTo(now()->addMinutes(10));
    Cache::flush();
    app(BookingRequestSheetService::class)->pendingIds((int) $therapist->id);
    expect(SystemError::query()->count())->toBe(1);

    test()->travelTo(now()->addMinutes(6));
    $watchdog->check();
    expect(SystemError::query()->count())->toBe(1);
});

it('H07 with no web traffic at all, the scheduled heartbeat reports overdue requests once an hour', function (): void {
    [$therapist, $location] = expirySetUp(['response_window_hours' => 2]);
    expiryRequest($therapist, $location);

    test()->travelTo(now()->addHours(2)->addMinutes(20));
    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();

    $error = SystemError::query()->sole();
    expect((string) $error->message_stack_trace)->toContain('booking.expiry_job_stopped');

    test()->travelTo(now()->addMinutes(5));
    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();
    expect(SystemError::query()->count())->toBe(1);

    test()->travelTo(now()->addMinutes(61));
    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();
    expect(SystemError::query()->count())->toBe(2);
});

it('H07 the heartbeat reports a job that has not run for a while, even with no request waiting', function (): void {
    expirySetUp();
    app()->call([new ExpireBookingRequestsJob, 'handle']);

    test()->travelTo(now()->addMinutes(4));
    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();
    expect(SystemError::query()->count())->toBe(0);

    test()->travelTo(now()->addMinutes(20));
    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();
    expect((string) SystemError::query()->sole()->message_stack_trace)->toContain('booking.expiry_job_stopped', 'minutes_since_last_run');
});

it('H07 the heartbeat starts counting on its first run when the job never ran, and is silent while booking is off', function (): void {
    expirySetUp();

    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();
    test()->travelTo(now()->addMinutes(10));
    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();
    expect(SystemError::query()->count())->toBe(0);

    test()->travelTo(now()->addMinutes(10));
    config()->set('booking.enabled', false);
    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();
    expect(SystemError::query()->count())->toBe(0);

    config()->set('booking.enabled', true);
    test()->artisan('booking:expiry-heartbeat')->assertSuccessful();
    expect(SystemError::query()->count())->toBe(1);
});

it('H07 the heartbeat is scheduled every five minutes as a command, so it does not need the queue', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'booking:expiry-heartbeat'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *');
});

it('H08 the job started again closes every overdue request in one run', function (): void {
    [$therapist, $location] = expirySetUp(['response_window_hours' => 2], [3]);

    foreach (['71 123 456', '70 111 222', '76 333 444'] as $phone) {
        expiryRequest($therapist, $location, [], $phone);
    }

    test()->travelTo(now()->addDays(1));
    app(ExpireBookingRequestsAction::class)->execute();

    expect(BookingRequest::query()->where('status', 'expired')->count())->toBe(3);
});

it('H09 changing the response window leaves existing requests as they were', function (): void {
    [$therapist, $location] = expirySetUp(['response_window_hours' => 24]);
    $request = expiryRequest($therapist, $location, ['date' => '2026-11-11']);
    $before = $request->expires_at->getTimestamp();

    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['response_window_hours' => 2]);

    expect($request->refresh()->expires_at->getTimestamp())->toBe($before);
});
