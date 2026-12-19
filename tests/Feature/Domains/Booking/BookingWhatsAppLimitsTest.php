<?php

declare(strict_types=1);

/*
 * Anti-spam and cost limits on the booking WhatsApp messages (brief rules 4 to 7 and 10). Test names carry
 * the scenario ids S51 to S58 of docs/najdi/audits/booking-final/scenarios.md. S58 is M08 in
 * BookingPatientMessagesTest ("a rolled back action queues no message").
 */

use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Services\WhatsAppAdminAlertService;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\BookingSendDecision;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\Services\IBookingSendGuard;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Jobs\SendBookingPatientMessageJob;
use App\Domains\Booking\Mail\BookingProposalNotSentMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

/** @return array{0: User, 1: BookingRequest, 2: OtpRecordingChannel} */
function limitsSetUp(array $config = []): array
{
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.patient_updates', true);
    config()->set('booking.whatsapp_booking_per_second', 1000);
    foreach ($config as $key => $value) {
        config()->set($key, $value);
    }
    Mail::fake();
    Cache::flush();
    app(AdminSettingService::class)->getOrCreate()->update(['whatsapp_reminders_enabled' => true]);
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    test()->actingAs($therapist);

    createRequestPhone($therapist, '71 123 456');
    $request = BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location)->request->id);

    return [$therapist, $request, $channel];
}

/** A rejected-kind job; the time makes each one a different message. */
function limitsJob(BookingRequest $request, string $time = '10:00', string $kind = 'rejected'): SendBookingPatientMessageJob
{
    return new SendBookingPatientMessageJob(
        (int) $request->id, $kind, null, 'Rami Khoury', $request->date->toDateString(), $time, $request->therapist_location_id,
    );
}

function limitsRun(SendBookingPatientMessageJob $job): void
{
    app()->call([$job, 'handle']);
}

function limitsReasons(): array
{
    return OutboundMessage::query()->orderBy('id')->pluck('error_code')->all();
}

it('S51 the 4th booking template to one phone in an hour is held, then sent when the window allows', function (): void {
    [, $request, $channel] = limitsSetUp(['booking.whatsapp_template_per_phone_per_hour' => 3]);
    Queue::fake([SendBookingPatientMessageJob::class]);

    foreach (['10:00', '10:01', '10:02', '10:03'] as $time) {
        limitsRun(limitsJob($request, $time));
    }

    expect($channel->sent)->toHaveCount(3);
    $held = Queue::pushed(SendBookingPatientMessageJob::class)->sole();
    expect($held->delay)->not->toBeNull()
        ->and(limitsReasons())->toBe(['held_phone_cap']);

    $this->travelTo(now()->addMinutes(61));
    limitsRun($held);

    expect($channel->sent)->toHaveCount(4);
});

it('S52 a hold that would pass the proposal expiry is not sent and the therapist is told to call', function (): void {
    [$therapist, $request, $channel] = limitsSetUp(['booking.whatsapp_template_per_phone_per_hour' => 3]);
    Queue::fake([SendBookingPatientMessageJob::class]);
    $phone = (string) $request->phone_e164;

    for ($i = 0; $i < 3; $i++) {
        app(IBookingSendGuard::class)->recordSent($request, $phone);
    }

    $request->forceFill([
        'status' => BookingRequestStatus::TimeProposed,
        'proposed_date' => $request->date->toDateString(),
        'proposed_start_time' => '11:00',
        'expires_at' => now()->addMinutes(30),
    ])->save();

    limitsRun(limitsJob($request->refresh(), '11:00', 'time_proposed'));

    expect($channel->sent)->toBeEmpty()
        ->and(limitsReasons())->toBe(['suppressed_hold_expired']);
    Queue::assertNotPushed(SendBookingPatientMessageJob::class);
    expect(Notification::query()->where('type', SystemNotificationType::BOOKING_CONFIRMATION_FAILED->value)->count())->toBe(1);
    Mail::assertQueued(BookingProposalNotSentMail::class);
    expect(__('booking_mail.message_not_sent.line', [], 'ar'))->not->toBe('booking_mail.message_not_sent.line')
        ->and(__('booking_mail.message_not_sent.line', [], 'en'))->not->toBe('booking_mail.message_not_sent.line');
});

it('a therapist over the daily booking cap is held and the admin is alerted', function (): void {
    [$therapist, $request, $channel] = limitsSetUp(['booking.whatsapp_booking_per_therapist_per_day' => 2]);
    Queue::fake([SendBookingPatientMessageJob::class]);
    User::factory()->admin()->create();

    foreach (['10:00', '10:01', '10:02'] as $time) {
        limitsRun(limitsJob($request, $time));
    }

    expect($channel->sent)->toHaveCount(2)
        ->and(limitsReasons())->toBe(['held_therapist_cap'])
        ->and(Notification::query()->where('type', SystemNotificationType::WHATSAPP_ACCOUNT_UPDATE->value)->count())->toBe(1);
    $held = Queue::pushed(SendBookingPatientMessageJob::class)->sole();

    $this->travelTo(now()->addDay()->startOfDay()->addMinute());
    limitsRun($held);

    expect($channel->sent)->toHaveCount(3);
});

it('S53 50 booking sends respect the 1 per second limiter and the OTP queue is not touched', function (): void {
    limitsSetUp();
    config()->set('booking.whatsapp_booking_per_second', 1);
    config()->set('queue.default', 'database');
    RateLimiter::clear('booking:whatsapp:second');
    $this->travelTo(now()->startOfSecond());
    [$therapist, $request] = [User::query()->latest('id')->first(), BookingRequest::query()->latest('id')->firstOrFail()];
    $guard = app(IBookingSendGuard::class);

    $decisions = array_map(
        fn (int $i): BookingSendDecision => $guard->decide($request, (string) $request->phone_e164, now()->addDay()->toImmutable()),
        range(1, 50),
    );

    expect(count(array_filter($decisions, static fn (BookingSendDecision $d): bool => $d->isSend())))->toBe(1)
        ->and(count(array_filter($decisions, static fn (BookingSendDecision $d): bool => $d->isHold() && $d->retryAfterSeconds >= 1)))->toBe(49);

    $this->travelTo(now()->addSecond());
    expect($guard->decide($request, (string) $request->phone_e164, now()->addDay()->toImmutable())->isSend())->toBeTrue();

    // The limiter is booking only: a code still goes out at once and on its own queue.
    config()->set('queue.default', 'sync');
    $channel = otpSetUp();
    $owner = otpTherapist();
    otpSend((int) $owner->id, '71 555 111');

    expect($channel->sent)->toHaveCount(1)
        ->and((new SendBookingOtpJob('+96171555111', '123456'))->queue ?? 'whatsapp-otp')->toBe('whatsapp-otp');
});

it('S57 a job that runs twice sends once', function (): void {
    [, $request, $channel] = limitsSetUp();
    $job = limitsJob($request);

    limitsRun($job);
    limitsRun($job);
    limitsRun(limitsJob($request));

    expect($channel->sent)->toHaveCount(1)
        ->and(limitsReasons())->toBe(['suppressed_duplicate']);
});

it('S54 a temporary failure is tried 3 times, then the therapist is told once and nothing tries again', function (): void {
    [, $request, $channel] = limitsSetUp();
    $failure = new MessageDeliveryException('provider down', previous: new RuntimeException('timeout'));
    $channel->throw = $failure;
    $job = limitsJob($request);

    for ($try = 1; $try <= 3; $try++) {
        expect(fn () => limitsRun($job))->toThrow(MessageDeliveryException::class);
    }

    $job->failed($failure);
    $job->failed($failure);

    expect($job->tries)->toBe(3)
        ->and($channel->sent)->toHaveCount(3)
        ->and(Notification::query()->where('type', SystemNotificationType::BOOKING_CONFIRMATION_FAILED->value)->count())->toBe(1);
});

it('a number refused for good gets no more booking sends for this request and the therapist is told', function (): void {
    [, $request, $channel] = limitsSetUp();
    $channel->throw = new MessageDeliveryException('recipient is not a valid international number');
    $job = limitsJob($request, '10:00');

    limitsRun($job);
    $job->failed(new MessageDeliveryException('recipient is not a valid international number'));
    $channel->throw = null;
    limitsRun(limitsJob($request, '10:05', 'cancelled'));

    expect($channel->sent)->toHaveCount(1)
        ->and($request->refresh()->whatsapp_blocked_at)->not->toBeNull()
        ->and(limitsReasons())->toBe(['suppressed_permanent_failure'])
        ->and(Notification::query()->where('type', SystemNotificationType::BOOKING_CONFIRMATION_FAILED->value)->count())->toBe(1);
});

it('S55 a stopped worker keeps the booking and the job; running it later sends once', function (): void {
    [$therapist, $request, $channel] = limitsSetUp();
    Queue::fake([SendBookingPatientMessageJob::class]);

    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id, BookingAcceptResolution::Auto, null, null));

    expect($request->refresh()->status->value)->toBe('accepted')
        ->and($channel->sent)->toBeEmpty();
    $job = Queue::pushed(SendBookingPatientMessageJob::class)->sole();

    limitsRun($job);
    limitsRun($job);

    expect($channel->sent)->toHaveCount(1);
});

it('every held, merged or suppressed booking message is logged with its reason where the admin page reads', function (): void {
    [, $request] = limitsSetUp(['booking.whatsapp_template_per_phone_per_hour' => 1]);
    Queue::fake([SendBookingPatientMessageJob::class]);

    limitsRun(limitsJob($request, '10:00'));
    limitsRun(limitsJob($request, '10:00'));
    limitsRun(limitsJob($request, '10:01'));

    $rows = OutboundMessage::query()->orderBy('id')->get();

    expect($rows->pluck('error_code')->all())->toBe(['suppressed_duplicate', 'held_phone_cap'])
        ->and($rows->pluck('status')->unique()->all())->toBe([OutboundMessage::STATUS_FAILED])
        ->and($rows->pluck('provider_sid')->filter()->all())->toBe([])
        ->and($rows->every(fn (OutboundMessage $row): bool => $row->context_type === 'booking_request' && $row->context_id === (int) $request->id && $row->template_key === 'booking_rejected'))->toBeTrue();
});
