<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Support\BookingCalendarEvent;
use App\Domains\Booking\Support\BookingCodeInput;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingQrCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/*
|--------------------------------------------------------------------------
| T15 extras: QR code, link visits, next available, contact and calendar links
|--------------------------------------------------------------------------
*/

// ─── QR code ───────────────────────────────────────────────────────────────

it('renders the booking link as a PNG and an SVG QR code', function (): void {
    $png = BookingQrCode::png('https://theralink.cloud/book/K7PQ-4X2M');
    $svg = BookingQrCode::svg('https://theralink.cloud/book/K7PQ-4X2M');

    expect(substr($png, 0, 8))->toBe("\x89PNG\r\n\x1a\n")
        ->and(getimagesizefromstring($png)[0])->toBeGreaterThan(200)
        ->and($svg)->toContain('<svg')->toContain('</svg>');
});

// ─── Link visits and the monthly line ──────────────────────────────────────

it('counts one visitor per month on the landing page, with no personal data', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}");
    $this->get("/book/{$slug}");
    $this->flushSession();
    $this->get("/book/{$slug}");

    // Same IP and user agent each time: one person, however many loads.
    $row = DB::table('booking_link_visitors')->where('therapist_id', $therapist->id)->sole();

    expect($row->views)->toBe(3)
        ->and($row->month)->toBe('2026-11-01')
        ->and($row->src)->toBe('direct')
        ->and(array_keys((array) $row))->toBe(['id', 'therapist_id', 'month', 'visitor_hash', 'fallback_hash', 'src', 'views', 'first_seen_at', 'last_seen_at']);
});

// ─── Next available on the landing page ────────────────────────────────────

it('shows the next available day and time on the landing page', function (): void {
    [, , $slug] = publicFlowSetUp(['min_notice_hours' => 3]);

    // Now is Monday 2 Nov 10:00, three hours notice: the first free start is 13:00 the same day.
    assertBookingScreen($this->get("/book/{$slug}"), 'landing', 'Next available: Today, 1:00 PM');
});

it('shows no next available line when nothing is free', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    BookingWorkingHours::query()->where('therapist_id', $therapist->id)->delete();

    expect(bookingProps($this->get("/book/{$slug}"))['nextAvailable'] ?? null)->toBeNull();
});

// ─── Contact and calendar links ────────────────────────────────────────────

it('builds wa.me and tel links from E.164 numbers only, URL encoding and capping the text', function (): void {
    expect(BookingContactLinks::whatsApp('+961 71 123 456'))->toBe('https://wa.me/96171123456')
        ->and(BookingContactLinks::whatsApp('+96171123456', "Hi\nthere & you"))->toBe('https://wa.me/96171123456?text=Hi%20there%20%26%20you')
        ->and(strlen(rawurldecode(explode('text=', (string) BookingContactLinks::whatsApp('+96171123456', str_repeat('a', 900)))[1])))->toBe(500)
        ->and(BookingContactLinks::tel('+961 71 123 456'))->toBe('tel:+96171123456')
        ->and(BookingContactLinks::whatsApp(''))->toBeNull()
        ->and(BookingContactLinks::tel('not a phone'))->toBeNull();
});

it('shows Call and WhatsApp the clinic wherever the clinic phone shows', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $therapist->update(['phone' => '+96171999888']);
    $location->update(['phone' => null]);
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    expect(bookingProps($this->get("/book/{$slug}"))['clinicLinks'])
        ->toMatchArray(['call' => 'tel:+96171999888', 'whatsApp' => 'https://wa.me/96171999888']);
});

it('writes a Google Calendar link with UTC times and encoded text', function (): void {
    $event = new BookingCalendarEvent(
        start: CarbonImmutable::parse('2026-11-04 10:00', 'Asia/Beirut'),
        end: CarbonImmutable::parse('2026-11-04 10:45', 'Asia/Beirut'),
        title: 'Appointment with Dr. Rana; Haddad, PT',
        location: 'Hamra Street 5, Beirut',
    );

    expect($event->googleUrl())->toStartWith('https://calendar.google.com/calendar/render?action=TEMPLATE')
        ->toContain('dates=20261104T080000Z%2F20261104T084500Z')
        ->toContain('text=Appointment%20with%20Dr.%20Rana%3B%20Haddad%2C%20PT')
        ->toContain('location=Hamra%20Street%205%2C%20Beirut');
});

// ─── Booking code input (HUS-90) ───────────────────────────────────────────

it('reads a typed booking code in every accepted shape', function (string $typed, string $code): void {
    expect(BookingCodeInput::normalize($typed))->toBe($code);
})->with([
    'as stored' => ['A7K4M9QD', 'A7K4M9QD'],
    'lower case and spaces' => ['  a7k4m9qd ', 'A7K4M9QD'],
    'in groups' => ['A7K4 M9QD', 'A7K4M9QD'],
    'with a dash' => ['a7k4-m9qd', 'A7K4M9QD'],
    'Arabic digits' => ['A٧K٤M٩QD', 'A7K4M9QD'],
    'a file number is kept as typed, and matches no code' => ['P-0042', 'P0042'],
    'empty' => ['   ', ''],
    'too long' => [str_repeat('x', 101), ''],
]);
