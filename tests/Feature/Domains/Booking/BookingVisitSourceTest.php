<?php

declare(strict_types=1);

use App\Domains\Booking\Interface\IBookingLinkVisitorRepository;
use App\Domains\Booking\Interface\Services\IBookingLinkStatsService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Presentation\BookingPageStatusData;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Booking\Support\BookingSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Spec v1.8: visit sources and bots
|--------------------------------------------------------------------------
|
| Unique visitor counting by hashes only, no IP stored. `src` (whatsapp, instagram, qr, direct) on the visit counters and on
| requests, obvious bot user agents skipped, and the source breakdown on the Booking tab line.
|
*/

const V18_HUMAN = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile Safari/604.1';

it('counts a visitor under the source of the first visit, and never stores an IP', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $human = ['User-Agent' => V18_HUMAN];
    $visit = fn (string $id, string $query) => $this->withHeaders($human)->withCookie('tl_bv', str_pad($id, 32, '0'))->get("/book/{$slug}{$query}");

    $visit('a', '?src=whatsapp');
    $visit('a', '?src=instagram');
    foreach (['b' => '?src=qr', 'c' => '?src=whatsapp', 'd' => '?src=somethingelse', 'e' => ''] as $id => $query) {
        $visit($id, $query);
    }

    $rows = DB::table('booking_link_visitors')->where('therapist_id', $therapist->id)->orderBy('id')->pluck('src')->all();

    expect($rows)->toBe(['whatsapp', 'qr', 'whatsapp', 'direct', 'direct'])
        ->and(DB::table('booking_link_visits')->count())->toBe(0)
        ->and(Schema::getColumnListing('booking_link_visits'))->toBe(['id', 'therapist_id', 'date', 'visits', 'src']);
});

it('skips obvious bots and link previews', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    foreach (['facebookexternalhit/1.1', 'WhatsApp/2.23.20 A', 'Googlebot/2.1', 'curl/8.4.0', 'python-requests/2.31', 'Mozilla/5.0 HeadlessChrome/120.0', ''] as $agent) {
        $this->withHeaders(['User-Agent' => $agent])->get("/book/{$slug}?src=whatsapp")->assertOk();
    }

    expect(DB::table('booking_link_visitors')->where('therapist_id', $therapist->id)->count())->toBe(0);

    $this->withHeaders(['User-Agent' => V18_HUMAN])->get("/book/{$slug}?src=whatsapp");

    expect(DB::table('booking_link_visitors')->where('therapist_id', $therapist->id)->count())->toBe(1);
});

it('keeps the source of the first page of a session and stores it on the request', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.otp_enabled', false);
    $human = ['User-Agent' => V18_HUMAN];

    $this->withHeaders($human)->get("/book/{$slug}?src=instagram");
    $this->withHeaders($human)->get("/book/{$slug}?src=qr");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    publicFlowNewDetails($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->src)->toBe('instagram');
});

it('stores the source on a direct confirm too', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456', otpVerified: true);

    createRequestSubmit($therapist, $location, ['patientType' => App\Domains\Booking\Enums\BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null, 'src' => 'whatsapp']);

    expect(BookingRequest::query()->sole()->src)->toBe('whatsapp');
});

it('reads the source safely: a fixed list, case insensitive, anything else is direct', function (): void {
    expect(BookingSource::fromQuery('WhatsApp'))->toBe('whatsapp')
        ->and(BookingSource::fromQuery(' qr '))->toBe('qr')
        ->and(BookingSource::fromQuery('<script>'))->toBe('direct')
        ->and(BookingSource::fromQuery(['qr']))->toBe('direct')
        ->and(BookingSource::fromQuery(null))->toBe('direct')
        ->and(BookingSource::isBot('Mozilla/5.0 (Linux; Android 14) Chrome/120 Mobile Safari/537.36'))->toBeFalse()
        ->and(BookingSource::isBot(null))->toBeTrue();
});

function visitorSeed(int $therapistId, array $sources): void
{
    $visitors = app(IBookingLinkVisitorRepository::class);
    $now = Carbon\CarbonImmutable::now('Asia/Beirut');

    foreach ($sources as $i => $src) {
        $visitors->insertIfNew($therapistId, $now->startOfMonth()->toDateString(), hash('sha256', "v{$i}"), null, $src, $now);
    }
}

it('shows the stats line with the source breakdown, and none when there are no visitors', function (): void {
    [$therapist] = createRequestSetUp();
    $line = fn (): string => app(BookingPageStatusData::class)->for($therapist)['month_line'];

    expect($line())->not->toContain('From ');

    visitorSeed((int) $therapist->id, ['whatsapp', 'whatsapp', 'qr', 'direct']);

    $month = app(IBookingLinkStatsService::class)->thisMonth((int) $therapist->id);

    expect($month['visits'])->toBe(4)
        ->and($month['sources'])->toBe([['key' => 'whatsapp', 'visits' => 2], ['key' => 'qr', 'visits' => 1], ['key' => 'direct', 'visits' => 1]])
        ->and($line())->toContain('4 people visited your link')->toContain('From WhatsApp 2, QR code 1, direct 1.');

    app()->setLocale('ar');
    expect($line())->toContain('واتساب 2')->toContain('رمز QR 1');
});

it('adds the WhatsApp source to the share link and the QR source to the QR address', function (): void {
    $links = app(BookingLinkBuilder::class);

    expect($links->urlFor('abcd-efgh', 'qr'))->toEndWith('/book/abcd-efgh?src=qr')
        ->and($links->whatsAppShareUrl('abcd-efgh'))->toBe('https://wa.me/?text='.rawurlencode($links->url('abcd-efgh').'?src=whatsapp'));
});

it('sends the month as numbers: visitors, bookings by outcome, a null conversion and the sources', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [5]);
    $month = fn (): array => app(BookingPageStatusData::class)->for($therapist)['month'];

    expect($month())->toBe(['visits' => 0, 'bookings' => 0, 'waiting' => 0, 'declined' => 0, 'conversion' => null, 'sources' => []]);

    visitorSeed((int) $therapist->id, ['whatsapp', 'whatsapp', 'qr', 'direct', 'direct', 'direct']);

    createRequestPhone($therapist, '71 100 001', otpVerified: true);
    createRequestSubmit($therapist, $location, ['src' => 'whatsapp']);

    // Six visitors is below the minimum for a conversion rate.
    expect($month())->toBe([
        'visits' => 6,
        'bookings' => 0,
        'waiting' => 1,
        'declined' => 0,
        'conversion' => null,
        'sources' => [['key' => 'whatsapp', 'visits' => 2], ['key' => 'qr', 'visits' => 1], ['key' => 'direct', 'visits' => 3]],
    ]);
});
