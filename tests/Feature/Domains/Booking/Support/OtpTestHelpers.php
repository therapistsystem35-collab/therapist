<?php

declare(strict_types=1);

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\SendBookingOtpAction;
use App\Domains\Booking\DTO\SendBookingOtpData;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

if (! function_exists('otpSetUp')) {
    /**
     * Booking on, a known hash key, and a recording channel so no test can
     * reach Twilio.
     */
    function otpSetUp(): OtpRecordingChannel
    {
        config()->set('booking.enabled', true);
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
    function otpSend(int $therapistId, string $phone, string $ip = '203.0.113.7', string $token = 'turnstile-ok', ?string $honeypot = null): SendBookingOtpResult
    {
        return app(SendBookingOtpAction::class)->execute(new SendBookingOtpData($therapistId, $phone, $token, $honeypot, $ip));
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
