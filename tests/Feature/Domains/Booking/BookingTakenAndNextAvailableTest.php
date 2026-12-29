<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Users\Models\User;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| "This time was just taken" (edge 42) and "Next available" on the landing page (spec 5.7.4). Now is
| Monday 2 Nov 2026 10:00 Beirut, open every day 08:00 to 20:00 with 15 minute steps (publicFlowSetUp),
| new patients 60 minutes.
*/

function takenToReview(string $slug, string $date = '2026-11-04', string $time = '10:00', string $query = ''): void
{
    test()->get("/book/{$slug}{$query}")->assertOk();
    test()->post("/book/{$slug}/type{$query}", ['patient_type' => 'new'])->assertRedirect();
    test()->post("/book/{$slug}/time{$query}", ['date' => $date, 'time' => $time])->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
}

function takenSubmit(string $slug, string $query = ''): TestResponse
{
    return test()->post("/book/{$slug}/review{$query}", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
}

/**
 * @return list<string> the "date|time" values offered on the taken screen, in order
 */
function takenOffered(TestResponse $taken): array
{
    return array_map(static fn (array $slot): string => $slot['date'].'|'.$slot['start_time'], bookingProps($taken)['slots']);
}

function takenBlock(User $therapist, string $date, string $from, string $until): void
{
    BookingBlock::query()->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => null,
        'start_date' => $date, 'end_date' => $date, 'start_time' => $from, 'end_time' => $until,
    ]);
}

// ─── A17: "This time was just taken" ───────────────────────────────────────

it('offers the free times nearest to the taken one, earlier ones included', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    takenToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $taken = takenSubmit($slug)->assertOk();
    expect(bookingScreen($taken)['screen'])->toBe('taken');

    // 09:00 and 11:00 are an hour away either side, 08:45 and 11:15 the next nearest.
    expect(takenOffered($taken))->toBe(['2026-11-04|09:00', '2026-11-04|11:00', '2026-11-04|08:45'])
        ->and(BookingRequest::query()->count())->toBe(0);

    // An earlier time can be picked straight from the screen.
    $this->post("/book/{$slug}/time", ['slot' => '2026-11-04|09:00'])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    takenSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->start_time)->toStartWith('09:00');
});

it('goes on to the next day when nothing else is free that day', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    // Wednesday is open only from 10:00 to 11:00.
    takenBlock($therapist, '2026-11-04', '08:00', '10:00');
    takenBlock($therapist, '2026-11-04', '11:00', '20:00');
    takenToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $taken = takenSubmit($slug)->assertOk();

    expect(takenOffered($taken))->toBe(['2026-11-05|08:00', '2026-11-05|08:15', '2026-11-05|08:30'])
        ->and(bookingProps($taken)['slotDays'])->toBe(['2026-11-05' => 'Thursday 5 November']);
});

it('says so when no other time is free in the coming days', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(['horizon_days' => 2]);
    takenBlock($therapist, '2026-11-04', '08:00', '10:00');
    takenBlock($therapist, '2026-11-04', '11:00', '20:00');
    takenToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $taken = takenSubmit($slug)->assertOk();

    expect(bookingScreen($taken)['screen'])->toBe('taken')
        ->and(takenOffered($taken))->toBe([]);
});

it('shows the session length and the zone with the other times, in English', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    takenToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $taken = assertBookingScreen(takenSubmit($slug)->assertOk(), 'taken', 'Wednesday 4 November', '9:00 AM', '11:00 AM');

    expect(bookingProps($taken))->toMatchArray(['duration' => 60, 'zoneLabel' => 'Beirut time']);
});

it('shows the session length, the zone and Levantine times in Arabic', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    takenToReview($slug, query: '?lang=ar');
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    // The Arabic title and "مدة الجلسة: ٦٠ دقيقة" the screen draws from these: copy.test.ts.
    $taken = takenSubmit($slug, '?lang=ar')->assertOk();
    $text = bookingScreenText($taken);

    expect(bookingScreen($taken))->toMatchArray(['screen' => 'taken', 'locale' => 'ar'])
        ->and(bookingProps($taken))->toMatchArray(['duration' => 60, 'zoneLabel' => 'توقيت بيروت'])
        ->and($text)->toContain('الأربعاء 4 تشرين الثاني')
        ->and($text)->toContain('9:00 صباحاً')
        ->and($text)->toContain('11:00 صباحاً')
        ->and($text)->not->toContain('نوفمبر')
        ->and($text)->not->toContain('Beirut time');
});

// ─── A18: next available per type ──────────────────────────────────────────

/**
 * The new and the returning choice's next free time, null when none (the line each card draws from it:
 * resources/js/spa/lib/booking/landing.test.ts and copy.test.ts).
 *
 * @return array{0: ?string, 1: ?string}
 */
function landingTypeNext(TestResponse $landing): array
{
    $next = bookingProps($landing)['typeNext'];

    return [$next['new'], $next['returning']];
}

it('never shows a new patient a next time that only fits the shorter returning session', function (): void {
    // New 120 minutes, returning 30, no notice. Today is blocked until 18:30: 18:30 to 20:00 fits a
    // returning visit only, so a new patient's first time is tomorrow at 08:00.
    [$therapist, , $slug] = publicFlowSetUp(['new_duration_min' => 120, 'returning_duration_min' => 30, 'min_notice_hours' => 0]);
    takenBlock($therapist, '2026-11-02', '00:00', '18:30');

    $landing = $this->get("/book/{$slug}")->assertOk();
    [$new, $returning] = landingTypeNext($landing);

    expect($new)->toBe('Tomorrow, 8:00 AM')
        ->and($returning)->toBe('Today, 6:30 PM')
        // The line above the choices is the earliest of the two.
        ->and(bookingProps($landing)['nextAvailable'])->toStartWith('Next available: Today, 6:30 PM');

    // Once the type is chosen, the calendar and its times use that type's length.
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $today = bookingProps($this->get("/book/{$slug}/time?date=2026-11-02")->assertOk());
    expect(collect($today['grouped'])->flatten(1)->pluck('start_time'))->not->toContain('18:30');
    expect(bookingProps($this->get("/book/{$slug}/time?date=2026-11-03")->assertOk())['duration'])->toBe(120);
});

it('says when a choice has no online time at all', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['new_duration_min' => 120, 'returning_duration_min' => 30, 'horizon_days' => 0, 'min_notice_hours' => 0]);
    takenBlock($therapist, '2026-11-02', '00:00', '18:30');

    [$new, $returning] = landingTypeNext($this->get("/book/{$slug}")->assertOk());

    expect($new)->toBeNull()
        ->and($returning)->toBe('Today, 6:30 PM');
});

it('writes each choice\'s next time the Levantine way in Arabic', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['new_duration_min' => 120, 'returning_duration_min' => 30, 'min_notice_hours' => 0]);
    takenBlock($therapist, '2026-11-02', '00:00', '18:30');
    BookingWorkingHours::query()->where('weekday', 2)->delete();

    [$new, $returning] = landingTypeNext($this->get("/book/{$slug}?lang=ar")->assertOk());

    expect($new)->toBe('الأربعاء 4 تشرين الثاني، 8:00 صباحاً')
        ->and($returning)->toBe('اليوم، 6:30 مساءً');
});
