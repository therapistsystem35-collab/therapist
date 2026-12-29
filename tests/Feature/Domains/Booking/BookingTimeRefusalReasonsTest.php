<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\AvailabilityService;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| Recheck 1: a time that cannot be booked says why, instead of "This time was just taken" every time.
| Now is Monday 2 Nov 2026 10:00 Beirut, open every day 08:00 to 20:00 (publicFlowSetUp).
*/

function refusalToReview(string $slug): void
{
    test()->get("/book/{$slug}")->assertOk();
    test()->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect();
    test()->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00'])->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
}

function refusalSubmit(string $slug): TestResponse
{
    return test()->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
}

it('a time that has passed says so', function (): void {
    [, , $slug] = publicFlowSetUp();
    refusalToReview($slug);
    $this->travel(3)->days();

    refusalSubmit($slug)->assertRedirect()->assertSessionHas('booking_notice', __('booking.errors.time_past'));
});

it('a time inside the minimum notice says it is too soon', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    refusalToReview($slug);
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['min_notice_hours' => 72]);

    refusalSubmit($slug)->assertRedirect()->assertSessionHas('booking_notice', __('booking.errors.time_too_soon'));
});

it('a time beyond the horizon says it is too far ahead', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    refusalToReview($slug);
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['horizon_days' => 1]);

    refusalSubmit($slug)->assertRedirect()->assertSessionHas('booking_notice', __('booking.errors.time_too_far'));
});

it('a time outside the working hours says so', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    refusalToReview($slug);
    BookingWorkingHours::query()->where('therapist_id', $therapist->id)->update(['start_time' => '14:00:00']);

    refusalSubmit($slug)->assertRedirect()->assertSessionHas('booking_notice', __('booking.errors.time_outside_hours'));
});

it('a time someone else took still says it was just taken', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    refusalToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    expect(bookingScreen(refusalSubmit($slug)->assertOk())['screen'])->toBe('taken');
});

it('the service names the reason, an unreadable time included', function (string $date, string $time, string $reason): void {
    [$therapist, [$location]] = publicFlowSetUp(['min_notice_hours' => 2]);
    $query = new SlotQueryData($therapist->id, $location->id, $date, BookingPatientType::New);

    expect(app(AvailabilityService::class)->refusal($query, $time))->toBe($reason);
})->with([
    'bad date' => ['2026-13-45', '10:00', 'invalid'],
    'bad time' => ['2026-11-04', '25:99', 'invalid'],
    'off the step grid' => ['2026-11-04', '10:07', 'invalid'],
    'past' => ['2026-11-01', '10:00', 'past'],
    'earlier today' => ['2026-11-02', '09:00', 'past'],
    'too soon' => ['2026-11-02', '10:30', 'too_soon'],
    'too far' => ['2027-06-01', '10:00', 'too_far'],
    'before opening' => ['2026-11-04', '06:00', 'outside_hours'],
]);
