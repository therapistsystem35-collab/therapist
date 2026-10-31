<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\BookingRateLimits;
use Illuminate\Console\Command;

/**
 * Dev helper: runs the real booking OTP send flow for one number, without the
 * Turnstile and honeypot checks, so a developer can receive one real code on
 * their own phone. Prints the result, never the code.
 */
final class BookingTestOtpCommand extends Command
{
    protected $signature = 'booking:test-otp
                            {therapistId : users.id of the therapist whose link is being tested}
                            {phone : The mobile number to send the code to}';

    protected $description = 'Send one real booking OTP to a phone through the normal flow (not for production)';

    public function handle(BookingPhoneService $phones, BookingOtpService $otps): int
    {
        if (app()->isProduction()) {
            $this->error('booking:test-otp is a local check and does not run in production.');

            return self::FAILURE;
        }

        try {
            $phone = $phones->parse((string) $this->argument('phone'));
        } catch (InvalidBookingPhoneException $e) {
            $this->error('Phone refused: '.$e->reason.'. '.$e->getMessage());

            return self::FAILURE;
        }

        $result = $otps->issue((int) $this->argument('therapistId'), $phone, BookingRateLimits::ipHash('cli:booking-test-otp'));

        $this->line('Channel: '.(string) config('services.message_channel'));
        $this->line('Result: '.$result->status);

        if ($result->retryAfterSeconds > 0) {
            $this->line('Retry after: '.$result->retryAfterSeconds.' s');
        }

        if ($result->status === SendBookingOtpResult::SENT) {
            $this->info('Code queued for ******'.substr($phone->e164, -3).'. A queue worker must be running to deliver it.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}
