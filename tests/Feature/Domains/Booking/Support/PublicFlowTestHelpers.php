<?php

declare(strict_types=1);

require_once __DIR__.'/BookingScreenTestHelpers.php';

use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/CreateRequestTestHelpers.php';
require_once __DIR__.'/OtpTestHelpers.php';

if (! function_exists('publicFlowSetUp')) {
    /**
     * Booking on, a therapist open Mon to Sun 08:00 to 20:00, the WhatsApp channel recorded, now is Mon
     * 2 Nov 2026 10:00. Codes are off, as by default (spec 7.4), unless $otp.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<int>  $capacities
     * @return array{0: User, 1: list<TherapistLocation>, 2: string}
     */
    function publicFlowSetUp(array $settings = [], array $capacities = [1], bool $otp = false): array
    {
        otpSetUp();
        config()->set('booking.otp_enabled', $otp);
        [$therapist, $locations] = createRequestSetUp($settings, $capacities);

        return [$therapist, $locations, BookingSettings::query()->where('therapist_id', $therapist->id)->value('slug')];
    }
}

if (! function_exists('publicFlowPickSlot')) {
    /**
     * Landing to the chosen slot for the first location (one location case). Lands on the details step.
     */
    function publicFlowPickSlot(string $slug, string $type = 'new', string $date = '2026-11-04', string $time = '10:00'): void
    {
        test()->get("/book/{$slug}")->assertOk();
        test()->post("/book/{$slug}/type", ['patient_type' => $type])->assertRedirect();
        test()->post("/book/{$slug}/time", ['date' => $date, 'time' => $time])->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    }
}

if (! function_exists('publicFlowDetails')) {
    /**
     * Posts the details step: the phone, and the name (new) or the file number (returning).
     *
     * @param  array<string, mixed>  $fields
     */
    function publicFlowDetails(string $slug, array $fields): Illuminate\Testing\TestResponse
    {
        return test()->post("/book/{$slug}/details", array_merge(['country' => 'LB', 'cf-turnstile-response' => 'tok', 'website' => ''], $fields));
    }
}

if (! function_exists('publicFlowNewDetails')) {
    function publicFlowNewDetails(string $slug, string $name = 'Rami Khoury', string $phone = '71 123 456'): Illuminate\Testing\TestResponse
    {
        return publicFlowDetails($slug, ['full_name' => $name, 'phone' => $phone]);
    }
}

if (! function_exists('publicFlowReturningDetails')) {
    function publicFlowReturningDetails(string $slug, string $fileNumber, string $phone = '71 123 456'): Illuminate\Testing\TestResponse
    {
        return publicFlowDetails($slug, ['file_number' => $fileNumber, 'phone' => $phone]);
    }
}

if (! function_exists('publicFlowReturningVerified')) {
    /**
     * Codes on (v1.8): a returning patient's details step sends a code too; it is entered here. Returns after
     * the review redirect, with the file match and the verified phone in the session.
     */
    function publicFlowReturningVerified(string $slug, string $fileNumber, string $phone = '71 123 456'): void
    {
        Queue::fake([SendBookingOtpJob::class]);
        publicFlowReturningDetails($slug, $fileNumber, $phone)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
        $code = Queue::pushed(SendBookingOtpJob::class)->last()->code;

        test()->post("/book/{$slug}/code", ['code' => $code])
            ->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    }
}

if (! function_exists('publicFlowVerify')) {
    /**
     * Codes on: sends the new patient's details, then the code. Returns after the review redirect.
     */
    function publicFlowVerify(string $slug, string $name = 'Rami Khoury', string $phone = '71 123 456'): void
    {
        Queue::fake([SendBookingOtpJob::class]);
        publicFlowNewDetails($slug, $name, $phone)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
        $code = Queue::pushed(SendBookingOtpJob::class)->last()->code;

        test()->post("/book/{$slug}/code", ['code' => $code])
            ->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    }
}
