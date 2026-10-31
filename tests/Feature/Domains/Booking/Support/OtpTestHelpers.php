<?php

declare(strict_types=1);

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\SubmitBookingDetailsAction;
use App\Domains\Booking\DTO\BookingDetailsData;
use App\Domains\Booking\DTO\BookingDetailsResult;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

if (! function_exists('otpSetUp')) {
    /**
     * Booking on with codes on (spec 7.4), a known hash key, and a recording
     * channel so no test can reach Twilio.
     */
    function otpSetUp(): OtpRecordingChannel
    {
        config()->set('booking.enabled', true);
        config()->set('booking.otp_enabled', true);
        config()->set('booking.phone_hash_key', 'test-booking-phone-hash-key');
        // The password reset template is set on purpose: booking must never use it.
        config()->set('services.twilio.whatsapp_otp_template', 'HXpasswordresetotp00000000000000');
        config()->set('services.twilio.whatsapp_booking_otp_template_en', 'HXbookingotpen000000000000000000');
        config()->set('services.twilio.whatsapp_booking_otp_template_ar', 'HXbookingotpar000000000000000000');
        config()->set('services.message_channel', 'whatsapp');
        app()->setLocale('en');

        $channel = new OtpRecordingChannel;
        app()->instance(IMessageChannel::class, $channel);

        return $channel;
    }
}

if (! function_exists('otpTherapist')) {
    function otpTherapist(array $settings = []): User
    {
        $user = User::factory()->therapist()->create(['phone' => '+9617'.random_int(1000000, 9999999)]);
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        BookingSettings::factory()->create(array_merge(['therapist_id' => $user->id, 'enabled' => true, 'strike_limit' => 2], $settings));

        return $user;
    }
}

if (! function_exists('otpSend')) {
    /**
     * A new patient's details step with codes on, which sends the code. The answer is read as the
     * code send result, so the send rules read the same as before the details step existed.
     */
    function otpSend(int $therapistId, string $phone, string $ip = '203.0.113.7', string $token = 'turnstile-ok', ?string $honeypot = null): SendBookingOtpResult
    {
        $result = app(SubmitBookingDetailsAction::class)->execute(new BookingDetailsData(
            therapistId: $therapistId,
            patientType: BookingPatientType::New,
            phone: $phone,
            fileNumber: null,
            fullName: 'Rami Khoury',
            turnstileToken: $token,
            honeypot: $honeypot,
            ip: $ip,
        ));

        return match ($result->status) {
            BookingDetailsResult::CODE_SENT => SendBookingOtpResult::sent(),
            BookingDetailsResult::CLOSED => new SendBookingOtpResult(SendBookingOtpResult::UNAVAILABLE),
            BookingDetailsResult::INVALID_PHONE => new SendBookingOtpResult(SendBookingOtpResult::INVALID_PHONE, phoneError: $result->phoneError),
            BookingDetailsResult::RATE_LIMITED => new SendBookingOtpResult(SendBookingOtpResult::RATE_LIMITED, $result->retryAfterSeconds),
            default => new SendBookingOtpResult($result->status),
        };
    }
}

if (! function_exists('otpSendAndCapture')) {
    /**
     * Sends with the queue faked and returns the plain code from the job.
     */
    function otpSendAndCapture(int $therapistId, string $phone, string $ip = '203.0.113.7'): string
    {
        Queue::fake([SendBookingOtpJob::class]);
        $result = otpSend($therapistId, $phone, $ip);
        expect($result->status)->toBe(SendBookingOtpResult::SENT);

        return Queue::pushed(SendBookingOtpJob::class)->last()->code;
    }
}

if (! class_exists('OtpRecordingChannel')) {
    final class OtpRecordingChannel implements IMessageChannel
    {
        /** @var list<MessageData> */
        public array $sent = [];

        public ?Throwable $throw = null;

        public function send(MessageData $data): void
        {
            $this->sent[] = $data;

            if ($this->throw !== null) {
                throw $this->throw;
            }
        }
    }
}
