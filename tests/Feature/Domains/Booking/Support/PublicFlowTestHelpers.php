<?php

declare(strict_types=1);

use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/CreateRequestTestHelpers.php';
require_once __DIR__.'/OtpTestHelpers.php';

if (! function_exists('publicFlowSetUp')) {
    /**
     * Booking on, a therapist open Mon to Sun 08:00 to 20:00, the OTP channel recorded, now is Mon 2 Nov 2026 10:00.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<int>  $capacities
     * @return array{0: User, 1: list<TherapistLocation>, 2: string}
     */
    function publicFlowSetUp(array $settings = [], array $capacities = [1]): array
    {
        otpSetUp();
        // Intake is its own test file. The older flow tests go identity to review.
        [$therapist, $locations] = createRequestSetUp(array_merge(['intake_enabled' => false], $settings), $capacities);

        return [$therapist, $locations, BookingSettings::query()->where('therapist_id', $therapist->id)->value('slug')];
    }
}

if (! function_exists('publicFlowPickSlot')) {
    /**
     * Landing to the chosen slot for the first location (one location case).
     */
    function publicFlowPickSlot(string $slug, string $type = 'new', string $date = '2026-11-04', string $time = '10:00'): void
    {
        test()->get("/book/{$slug}")->assertOk();
        test()->post("/book/{$slug}/type", ['patient_type' => $type])->assertRedirect();
        test()->post("/book/{$slug}/time", ['date' => $date, 'time' => $time])->assertRedirect(route('booking.public.phone', ['slug' => $slug]));
    }
}

if (! function_exists('publicFlowVerify')) {
    /**
     * Sends a code and verifies it. Returns after the identity redirect.
     */
    function publicFlowVerify(string $slug, int $therapistId, string $phone = '71 123 456'): void
    {
        Queue::fake([SendBookingOtpJob::class]);
        test()->post("/book/{$slug}/phone", ['phone' => $phone, 'cf-turnstile-response' => 'tok', 'website' => ''])
            ->assertRedirect(route('booking.public.phone', ['slug' => $slug]));
        $code = Queue::pushed(SendBookingOtpJob::class)->last()->code;

        test()->post("/book/{$slug}/phone/verify", ['code' => $code])
            ->assertRedirect(route('booking.public.identity', ['slug' => $slug]));
    }
}
