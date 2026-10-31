<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Jobs\SendBookingConfirmedWhatsAppJob;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Settings\Services\AdminSettingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/OtpTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

// ─── Booking OTP through verification_code ─────────────────────────────────

it('keeps booking codes open under Meta without any Twilio booking SID', function (): void {
    otpSetUp();
    config([
        'services.whatsapp_provider' => 'meta',
        'services.twilio.whatsapp_booking_otp_template_en' => '',
        'services.twilio.whatsapp_booking_otp_template_ar' => '',
    ]);
    Queue::fake([SendBookingOtpJob::class]);

    $result = otpSend((int) otpTherapist()->id, '71 123 456');

    expect($result->status)->toBe(SendBookingOtpResult::SENT);
    Queue::assertPushed(SendBookingOtpJob::class, fn (SendBookingOtpJob $job): bool => $job->contentSid === null);
});

it('still closes booking codes under Twilio without a booking SID', function (): void {
    otpSetUp();
    config(['services.whatsapp_provider' => 'twilio', 'services.twilio.whatsapp_booking_otp_template_en' => '']);

    expect(otpSend((int) otpTherapist()->id, '71 123 456')->status)->toBe(SendBookingOtpResult::UNAVAILABLE);
});

it('sends the code through verification_code in English even from the Arabic page', function (): void {
    $channel = otpSetUp();
    config(['services.whatsapp_provider' => 'meta']);
    app()->setLocale('ar');
    Queue::fake([SendBookingOtpJob::class]);

    otpSend((int) otpTherapist()->id, '71 123 456');
    $job = Queue::pushed(SendBookingOtpJob::class)->last();

    $job->handle($channel);

    $sent = $channel->sent[0];
    expect($sent->template?->template)->toBe(WhatsAppTemplate::VerificationCode)
        ->and($sent->template->language)->toBe('en')
        ->and($sent->template->bodyParameters)->toBe([$job->code])
        ->and($sent->template->buttonParameters)->toBe([0 => $job->code]);
});

it('sends English for a job queued with a locale', function (): void {
    $channel = otpSetUp();
    config(['services.whatsapp_provider' => 'meta']);

    (new SendBookingOtpJob('+96171123456', '123456', null, 'ar'))->handle($channel);

    expect($channel->sent[0]->template?->language)->toBe('en');
});

// ─── booking_confirmed ─────────────────────────────────────────────────────

function metaBookingAccept(int $requestId): AcceptBookingRequestResult
{
    return app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($requestId));
}

it('queues booking_confirmed after commit when a new patient request is accepted', function (): void {
    Queue::fake([SendBookingConfirmedWhatsAppJob::class]);
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    $result = metaBookingAccept((int) $request->id);

    expect($result->status)->toBe(AcceptBookingRequestResult::ACCEPTED);
    Queue::assertPushed(SendBookingConfirmedWhatsAppJob::class, fn (SendBookingConfirmedWhatsAppJob $job): bool => $job->bookingRequestId === $request->id
        && $job->appointmentId === $result->appointment->id);
});

it('does not queue booking_confirmed for a returning patient request', function (): void {
    Queue::fake([SendBookingConfirmedWhatsAppJob::class]);
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    DB::table('booking_requests')->where('id', $request->id)->update(['patient_type' => BookingPatientType::Returning->value]);

    expect(metaBookingAccept((int) $request->id)->status)->toBe(AcceptBookingRequestResult::ACCEPTED);
    Queue::assertNotPushed(SendBookingConfirmedWhatsAppJob::class);
});

it('sends booking_confirmed with the reminder layout to the number the patient booked with', function (): void {
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    config(['services.whatsapp_provider' => 'meta', 'services.message_channel' => 'whatsapp']);
    Queue::fake([SendBookingConfirmedWhatsAppJob::class]);
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    metaBookingAccept((int) $request->id);

    Queue::pushed(SendBookingConfirmedWhatsAppJob::class)->sole()->handle(
        $channel,
        app(App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder::class),
        app(AdminSettingService::class),
        app(App\Core\Audit\Services\AuditLogService::class),
    );

    expect($channel->sent)->toHaveCount(1);
    $sent = $channel->sent[0];
    expect($sent->to)->toBe('+96171123456')
        ->and($sent->contentSid)->toBeNull()
        ->and($sent->template?->template)->toBe(WhatsAppTemplate::BookingConfirmed)
        ->and($sent->template->bodyParameters)->toHaveCount(12)
        ->and($sent->template->bodyParameters[0])->toBe('Rami Khoury')
        ->and(array_keys($sent->template->buttonParameters))->toBe([0, 1])
        ->and(AuditLog::query()->where('action', 'booking_request.confirmation_whatsapp_sent')->count())->toBe(1);
});

it('sends no booking_confirmed under Twilio, which has no template for it', function (): void {
    $channel = new OtpRecordingChannel;
    config(['services.whatsapp_provider' => 'twilio', 'services.message_channel' => 'whatsapp']);
    Queue::fake([SendBookingConfirmedWhatsAppJob::class]);
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    metaBookingAccept((int) $request->id);

    Queue::pushed(SendBookingConfirmedWhatsAppJob::class)->sole()->handle(
        $channel,
        app(App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder::class),
        app(AdminSettingService::class),
        app(App\Core\Audit\Services\AuditLogService::class),
    );

    expect($channel->sent)->toBe([]);
});

it('audits the booking_confirmed send as the system, with no phone or name, even with a therapist signed in', function (): void {
    $channel = new OtpRecordingChannel;
    config(['services.whatsapp_provider' => 'meta', 'services.message_channel' => 'whatsapp']);
    Queue::fake([SendBookingConfirmedWhatsAppJob::class]);
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    metaBookingAccept((int) $request->id);

    // The worker runs in the same process as the signed in therapist here: the row must still not name them.
    Queue::pushed(SendBookingConfirmedWhatsAppJob::class)->sole()->handle(
        $channel,
        app(App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder::class),
        app(AdminSettingService::class),
        app(App\Core\Audit\Services\AuditLogService::class),
    );

    $log = AuditLog::query()->where('action', 'booking_request.confirmation_whatsapp_sent')->sole();

    expect($log->actor_type)->toBe(App\Core\Audit\Enums\AuditActorType::System)
        ->and($log->user_id)->toBeNull()
        ->and($log->entity_id)->toBe($request->id)
        ->and($log->new_values)->toBe(['channel' => 'whatsapp', 'patient_type' => 'new', 'date' => '2026-11-04'])
        ->and(json_encode([$log->new_values, $log->old_values]))->not->toContain('Rami')->not->toContain('71123456');
});

it('reports a failed booking_confirmed with no phone or name from the call arguments', function (): void {
    // A failure thrown below a call that took the name and the digits only phone, the way the builder and the
    // Graph client do. With zend.exception_ignore_args off (the PHP default) both sit in the raw trace.
    $failure = null;

    try {
        (fn (string $name, string $digits) => throw new RuntimeException('Meta Graph API refused the message.'))('Rami Khoury', '96171123456');
    } catch (RuntimeException $failure) {
    }

    expect($failure->getTraceAsString())->toContain('96171123456');

    (new SendBookingConfirmedWhatsAppJob(5, 6))->failed($failure);

    $row = App\Core\Audit\Models\SystemError::query()->sole();
    expect($row->message_stack_trace)->toContain('booking.confirmation_whatsapp_failed')->toContain('"booking_request_id": 5')
        ->not->toContain('Rami')->not->toContain('96171123456');
});

// ─── booking_confirmed skips and failures (Part C, C1) ─────────────────────

/**
 * An accepted new patient request under Meta, its queued booking_confirmed job, and a recording channel.
 *
 * @return array{0: OtpRecordingChannel, 1: SendBookingConfirmedWhatsAppJob, 2: App\Domains\Booking\Models\BookingRequest, 3: App\Domains\Users\Models\User}
 */
function metaConfirmSetUp(): array
{
    $channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $channel);
    config(['services.whatsapp_provider' => 'meta', 'services.message_channel' => 'whatsapp']);
    Queue::fake([SendBookingConfirmedWhatsAppJob::class]);
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    metaBookingAccept((int) $request->id);

    return [$channel, Queue::pushed(SendBookingConfirmedWhatsAppJob::class)->sole(), $request->refresh(), $therapist];
}

function metaRunConfirm(SendBookingConfirmedWhatsAppJob $job, IMessageChannel $channel): void
{
    $job->handle(
        $channel,
        app(App\Domains\Appointments\Support\AppointmentWhatsAppMessageBuilder::class),
        app(AdminSettingService::class),
        app(App\Core\Audit\Services\AuditLogService::class),
    );
}

function metaGraphFailure(int $code): App\Domains\Automation\Exceptions\MessageDeliveryException
{
    return new App\Domains\Automation\Exceptions\MessageDeliveryException(
        "WhatsApp delivery failed: Meta Graph API error {$code}",
        $code,
        new App\Domains\Automation\Exceptions\MetaWhatsAppApiException("Meta Graph API error {$code}", $code),
    );
}

function metaFailureNotes(): Illuminate\Support\Collection
{
    return App\Domains\Notifications\Models\Notification::query()->where('type', 'booking_confirmation_failed')->get();
}

it('sends no booking_confirmed while admin WhatsApp messages are off', function (): void {
    [$channel, $job] = metaConfirmSetUp();
    app(AdminSettingService::class)->getOrCreate()->forceFill(['whatsapp_reminders_enabled' => false])->save();

    metaRunConfirm($job, $channel);

    expect($channel->sent)->toBe([])
        ->and(AuditLog::query()->where('action', 'like', 'booking_request.confirmation_whatsapp_%')->count())->toBe(0)
        ->and(metaFailureNotes())->toHaveCount(0);
});

it('sends no booking_confirmed when the appointment was cancelled before the job ran', function (): void {
    [$channel, $job, $request, $therapist] = metaConfirmSetUp();
    app(App\Domains\Appointments\Services\AppointmentService::class)->cancel((int) $request->appointment_schedule_id, (int) $therapist->id);

    metaRunConfirm($job, $channel);

    expect($channel->sent)->toBe([])
        ->and(AuditLog::query()->where('action', 'like', 'booking_request.confirmation_whatsapp_%')->count())->toBe(0)
        ->and(metaFailureNotes())->toHaveCount(0);
});

it('sends nothing and reports no failure under Twilio', function (): void {
    [$channel, $job] = metaConfirmSetUp();
    config(['services.whatsapp_provider' => 'twilio']);

    metaRunConfirm($job, $channel);

    expect($channel->sent)->toBe([])->and(metaFailureNotes())->toHaveCount(0);
});

it('audits a booking_confirmed the webhook reports failed and tells the therapist once', function (): void {
    [$channel, $job, $request, $therapist] = metaConfirmSetUp();
    app(App\Domains\Automation\Interface\Repositories\IWhatsAppMessageRepository::class)->recordAccepted(
        'wamid.CONFIRM', 'booking_confirmed', '+96171123456',
        new App\Domains\Automation\DTO\MessageContext(App\Domains\Automation\DTO\MessageContext::BOOKING_REQUEST, (int) $request->id),
    );

    foreach ([1, 2] as $ignored) {
        app(App\Domains\Automation\Actions\ProcessWhatsAppStatusAction::class)->execute('wamid.CONFIRM', 'failed', 1790000100, '131026', 'Message undeliverable');
    }

    $log = AuditLog::query()->where('action', 'booking_request.confirmation_whatsapp_failed')->sole();
    expect($log->actor_type)->toBe(App\Core\Audit\Enums\AuditActorType::System)
        ->and($log->user_id)->toBeNull()
        ->and($log->entity_id)->toBe($request->id)
        ->and($log->new_values)->toBe(['channel' => 'whatsapp', 'stage' => 'delivery', 'error_code' => '131026', 'date' => '2026-11-04'])
        ->and(json_encode($log->new_values))->not->toContain('Rami')->not->toContain('71123456')
        // The reminder listener keeps to its own context.
        ->and(AuditLog::query()->where('action', 'reminder.delivery_failed')->count())->toBe(0);

    $note = metaFailureNotes()->sole();
    expect($note->to_user_id)->toBe($therapist->id)->and($note->from_user_id)->toBe($therapist->id)
        ->and($note->message)->toBe('We could not deliver the confirmation to Rami. Please contact them.')
        ->and($note->metadata)->toBe(['booking_request_id' => $request->id]);
});

it('audits and tells the therapist when the send still fails after the retries', function (): void {
    [, $job, $request] = metaConfirmSetUp();

    $job->failed(metaGraphFailure(131000));

    expect(AuditLog::query()->where('action', 'booking_request.confirmation_whatsapp_failed')->sole()->new_values)
        ->toBe(['channel' => 'whatsapp', 'stage' => 'send', 'error_code' => '131000', 'date' => '2026-11-04'])
        ->and(metaFailureNotes()->sole()->message)->toContain('Rami');
});

it('writes the failure notice in Arabic when the app speaks Arabic', function (): void {
    [, $job] = metaConfirmSetUp();
    config()->set('app.locale', 'ar');

    $job->failed(metaGraphFailure(131000));

    expect(metaFailureNotes()->sole()->message)->toBe('لم نتمكن من إيصال التأكيد إلى Rami. يرجى التواصل معه.');
});

it('audits but does not notify when the appointment was cancelled before the failure came in', function (): void {
    [, $job, $request, $therapist] = metaConfirmSetUp();
    app(App\Domains\Appointments\Services\AppointmentService::class)->cancel((int) $request->appointment_schedule_id, (int) $therapist->id);

    $job->failed(metaGraphFailure(131000));

    expect(AuditLog::query()->where('action', 'booking_request.confirmation_whatsapp_failed')->count())->toBe(1)
        ->and(metaFailureNotes())->toHaveCount(0);
});

it('fails at once on a permanent Meta error and retries a transient one', function (int $code, bool $permanent): void {
    [$channel, $job] = metaConfirmSetUp();
    $channel->throw = metaGraphFailure($code);
    $job->withFakeQueueInteractions();

    if ($permanent) {
        metaRunConfirm($job, $channel);
        $job->assertFailedWith(App\Domains\Automation\Exceptions\MessageDeliveryException::class);
    } else {
        expect(fn () => metaRunConfirm($job, $channel))->toThrow(App\Domains\Automation\Exceptions\MessageDeliveryException::class);
        $job->assertNotFailed();
    }

    expect($channel->sent)->toHaveCount(1);
})->with([
    'not a WhatsApp user' => [131026, true],
    'parameter mismatch' => [132000, true],
    'template paused' => [132015, true],
    'policy block' => [368, true],
    'invalid parameter' => [100, true],
    'rate limited' => [130429, false],
    'something went wrong' => [131000, false],
    'service unavailable' => [131016, false],
]);

it('runs a permanent failure through the queue once: one try, then the audit and the notice', function (): void {
    [$channel, $job] = metaConfirmSetUp();
    $channel->throw = metaGraphFailure(131026);
    $queue = new Illuminate\Queue\SyncQueue;
    $queue->setContainer(app());
    $queue->setConnectionName('sync');

    $queue->push(new SendBookingConfirmedWhatsAppJob($job->bookingRequestId, $job->appointmentId));

    expect($channel->sent)->toHaveCount(1)
        ->and(AuditLog::query()->where('action', 'booking_request.confirmation_whatsapp_failed')->sole()->new_values['error_code'])->toBe('131026')
        ->and(AuditLog::query()->where('action', 'booking_request.confirmation_whatsapp_sent')->count())->toBe(0)
        ->and(metaFailureNotes())->toHaveCount(1);
});

it('treats a refusal before any provider call as permanent and a Twilio error as not', function (): void {
    expect((new App\Domains\Automation\Exceptions\MessageDeliveryException('recipient is not a valid international number'))->isPermanent())->toBeTrue()
        ->and((new App\Domains\Automation\Exceptions\MessageDeliveryException('twilio', 0, new Twilio\Exceptions\TwilioException('x')))->isPermanent())->toBeFalse()
        ->and((new App\Domains\Automation\Exceptions\MetaWhatsAppApiException('x'))->isPermanent())->toBeFalse();
});
