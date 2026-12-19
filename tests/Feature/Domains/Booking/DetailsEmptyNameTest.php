<?php

declare(strict_types=1);

use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingRequest;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

// New patient details step: an empty name is shown under the name field and nothing is sent or created.

it('shows the name error under full_name for an empty name with a valid phone, sends no code, creates no request', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    Queue::fake([SendBookingOtpJob::class]);

    publicFlowNewDetails($slug, '', '71 123 456')
        ->assertRedirect(route('booking.public.details', ['slug' => $slug]))
        ->assertSessionHasErrors(['full_name' => __('booking.errors.name')])
        ->assertSessionDoesntHaveErrors('phone');

    Queue::assertNotPushed(SendBookingOtpJob::class);
    expect(BookingRequest::query()->count())->toBe(0);
});

it('documents the answer when both phone and name are empty', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    Queue::fake([SendBookingOtpJob::class]);

    // The phone is parsed first, so only the phone error comes back; the name error shows once the phone is fixed.
    publicFlowNewDetails($slug, '', '')
        ->assertRedirect(route('booking.public.details', ['slug' => $slug]))
        ->assertSessionHasErrors('phone')
        ->assertSessionDoesntHaveErrors('full_name');

    Queue::assertNotPushed(SendBookingOtpJob::class);
    expect(BookingRequest::query()->count())->toBe(0);
});
