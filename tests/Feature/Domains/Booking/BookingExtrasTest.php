<?php

declare(strict_types=1);

use App\Domains\Booking\Support\BookingCalendarEvent;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingFileNumber;
use App\Domains\Booking\Support\BookingQrCode;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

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

it('downloads the QR code from the Booking tab as PNG and SVG, and nothing else', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSeeHtml('aria-label="Download QR code as PNG"')->assertSeeHtml('aria-label="Download QR code as SVG"')
        ->call('downloadQr', 'png')->assertFileDownloaded('booking-link-qr.png', contentType: 'image/png')
        ->call('downloadQr', 'svg')->assertFileDownloaded('booking-link-qr.svg', contentType: 'image/svg+xml')
        ->call('downloadQr', 'gif')->assertNoFileDownloaded();
});

// ─── Link visits and the monthly line ──────────────────────────────────────

it('counts one visit per browser session on the landing page, with no personal data', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}");
    $this->get("/book/{$slug}");
    $this->flushSession();
    $this->get("/book/{$slug}");

    $row = DB::table('booking_link_visits')->where('therapist_id', $therapist->id)->sole();

    expect($row->visits)->toBe(2)
        ->and($row->date)->toBe('2026-11-02')
        ->and(array_keys((array) $row))->toBe(['id', 'therapist_id', 'date', 'visits']);
});

it('shows this month\'s link visits and bookings on the Booking tab', function (): void {
    config()->set('booking.enabled', true);
    [$therapist, , $slug] = publicFlowSetUp();
    $this->actingAs($therapist);

    $this->get("/book/{$slug}");
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
    // Last month does not count.
    DB::table('booking_link_visits')->insert(['therapist_id' => $therapist->id, 'date' => '2026-10-31', 'visits' => 40]);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSeeInOrder(['1', 'visit', '1', 'booking or request', 'this month']);
});

// ─── Next available on the landing page ────────────────────────────────────

it('shows the next available day and time on the landing page', function (): void {
    [, , $slug] = publicFlowSetUp(['min_notice_hours' => 3]);

    // Now is Monday 2 Nov 10:00, three hours notice: the first free start is 13:00 the same day.
    $this->get("/book/{$slug}")->assertSee('Next available: Monday 2 November at 1:00 PM');
});

it('shows no next available line when nothing is free', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    App\Domains\Booking\Models\BookingWorkingHours::query()->where('therapist_id', $therapist->id)->delete();

    $this->get("/book/{$slug}")->assertDontSee('Next available');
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
    [$therapist, , $slug] = publicFlowSetUp();
    $therapist->update(['phone' => '+96171999888']);
    App\Domains\Booking\Models\BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    $this->get("/book/{$slug}")->assertSee('href="tel:+96171999888"', false)->assertSee('https://wa.me/96171999888', false)->assertSee('WhatsApp the clinic');
});

it('writes a valid calendar file: escaped text, folded long lines, UTC times', function (): void {
    $event = new BookingCalendarEvent(
        uid: 'abc@theralink',
        start: CarbonImmutable::parse('2026-11-04 10:00', 'Asia/Beirut'),
        end: CarbonImmutable::parse('2026-11-04 10:45', 'Asia/Beirut'),
        title: 'Appointment with Dr. Rana; Haddad, PT',
        location: str_repeat('Hamra Street ', 10),
    );

    $ics = $event->ics();

    expect($ics)->toContain("DTSTART:20261104T080000Z\r\n")->toContain("DTEND:20261104T084500Z\r\n")
        ->and($ics)->toContain('SUMMARY:Appointment with Dr. Rana\; Haddad\, PT')
        ->and(collect(explode("\r\n", $ics))->every(fn (string $line): bool => strlen($line) <= 75))->toBeTrue()
        ->and($event->googleUrl())->toContain('dates=20261104T080000Z%2F20261104T084500Z');
});

// ─── File number input ─────────────────────────────────────────────────────

it('reads a typed file number in every accepted shape', function (string $typed, array $forms): void {
    expect(BookingFileNumber::forms($typed))->toBe($forms);
})->with([
    'generated' => ['P-0042', ['P-0042']],
    'lower case and spaces' => ['  p-0042 ', ['P-0042']],
    'digits only' => ['42', ['42', 'P-0042']],
    'leading zeros' => ['0042', ['0042', 'P-0042']],
    'no dash' => ['P42', ['P42', 'P-0042']],
    'long number' => ['P-12345678', ['P-12345678']],
    'therapist shape' => ['demo-a007', ['DEMO-A007']],
    'empty' => ['   ', []],
    'too long' => [str_repeat('x', 101), []],
]);
