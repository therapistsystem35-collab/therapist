<?php

declare(strict_types=1);

use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Support\BookingPhoneFormatter;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
 * HUS-170: Back on the review screen goes to the details step and the details keep what was typed.
 * Back skips the code screen on purpose: a verified phone is never asked for a code again, and the
 * details are the last step the visitor typed anything on (BookingScreenParts::progress).
 * The Back link and the prefilled fields on screen: resources/js/spa/lib/booking/review.test.ts and details.test.ts.
 */

function backDetailsUrl(string $slug): string
{
    return route('booking.public.details', ['slug' => $slug], false);
}

it('HUS-170 Back on review goes to the details with codes off, and the details keep the name, phone and who it is for', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowDetails($slug, ['full_name' => 'Lina Khoury', 'phone' => '71 123 456', 'booking_for' => 'child', 'booker_name' => 'Rima Khoury'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    $review = $this->get("/book/{$slug}/review")->assertOk();
    expect(bookingScreen($review)['screen'])->toBe('review')
        ->and(bookingProps($review)['progress']['back'])->toBe(backDetailsUrl($slug));

    $details = $this->get(bookingProps($review)['progress']['back'])->assertOk();
    expect(bookingScreen($details)['screen'])->toBe('details')
        ->and(bookingProps($details))->toMatchArray([
            'fullName' => 'Lina Khoury',
            'bookingFor' => 'child',
            'bookerName' => 'Rima Khoury',
            'phoneNational' => BookingPhoneFormatter::national('+96171123456'),
        ]);

    // Sending the same answers again lands on the review once more, nothing lost.
    publicFlowDetails($slug, ['full_name' => 'Lina Khoury', 'phone' => '71 123 456', 'booking_for' => 'child', 'booker_name' => 'Rima Khoury'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));
});

it('HUS-170 with codes on, Back on review skips the code screen of a verified phone and the same phone goes straight back to review', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, 'Lina Khoury', '71 123 456');

    $review = $this->get("/book/{$slug}/review")->assertOk();
    expect(bookingProps($review)['progress']['back'])->toBe(backDetailsUrl($slug))
        ->and(bookingProps($review)['progress']['back'])->not->toContain('/code');

    $details = $this->get(backDetailsUrl($slug))->assertOk();
    expect(bookingScreen($details)['screen'])->toBe('details')
        ->and(bookingProps($details)['fullName'])->toBe('Lina Khoury')
        ->and(bookingProps($details)['phoneNational'])->toBe(BookingPhoneFormatter::national('+96171123456'));

    // Within the 60 s resend wait and after it: no "wait" error and no second WhatsApp code.
    $sent = Queue::pushed(SendBookingOtpJob::class)->count();
    publicFlowNewDetails($slug, 'Lina Maria Khoury', '71 123 456')
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->travel(2)->minutes();
    publicFlowNewDetails($slug, 'Lina Maria Khoury', '71 123 456')->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    expect(Queue::pushed(SendBookingOtpJob::class)->count())->toBe($sent)
        ->and(bookingScreenText($this->get("/book/{$slug}/review")->assertOk()))->toContain('Lina Maria Khoury');
});

it('HUS-170 with codes on, a phone changed after Back is asked for a code again', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, 'Lina Khoury', '71 123 456');

    $this->get(backDetailsUrl($slug))->assertOk();
    publicFlowNewDetails($slug, 'Lina Khoury', '70 111 222')->assertRedirect(route('booking.public.code', ['slug' => $slug]));
});

it('HUS-170 a returning patient goes Back to the details with the phone kept and the booking code never sent back', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    publicFlowPickSlot($slug, 'returning');
    publicFlowReturningVerified($slug, (string) bookingCodeFor($patient));

    $review = $this->get("/book/{$slug}/review")->assertOk();
    expect(bookingProps($review)['progress']['back'])->toBe(backDetailsUrl($slug));

    $details = $this->get(backDetailsUrl($slug))->assertOk();
    expect(bookingScreen($details)['screen'])->toBe('details')
        ->and(bookingProps($details)['returning'])->toBeTrue()
        ->and(bookingProps($details)['phoneNational'])->toBe(BookingPhoneFormatter::national('+96171123456'))
        ->and($details->getContent())->not->toContain((string) bookingCodeFor($patient));

    publicFlowReturningVerified($slug, (string) bookingCodeFor($patient));
});
