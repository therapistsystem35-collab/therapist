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
