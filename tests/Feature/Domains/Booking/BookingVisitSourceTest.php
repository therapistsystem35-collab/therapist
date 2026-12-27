<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Presentation\BookingPageStatusData;
use App\Domains\Booking\Repositories\BookingLinkVisitorRepository;
use App\Domains\Booking\Services\BookingLinkStatsService;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Booking\Support\BookingQrCode;
use App\Domains\Booking\Support\BookingSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Spec v1.8: visit sources and bots
|--------------------------------------------------------------------------
|
| Unique visitor counting by hashes only, no IP stored. `src` (instagram, facebook, whatsapp, qr, direct) detected on the
| first counted visit and stored on the visit and on requests, obvious bot user agents skipped, and the three-bucket
| source breakdown (instagram, facebook, direct which includes whatsapp and qr) on the Booking tab line.
|
*/

const V18_HUMAN = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile Safari/604.1';
const V18_INSTAGRAM = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 312.0.0.29.112 (iPhone14,5; iOS 17_1; en_US; en; scale=3.00; 1170x2532; 548339486)';
const V18_FBAN = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/440.0.0.30.113;FBBV/500000;FBDV/iPhone14,5;FBMD/iPhone;FBSN/iOS;FBSV/17.1;FBSS/3;FBID/phone;FBLC/en_US]';
const V18_FBAV = 'Mozilla/5.0 (Linux; Android 14; SM-S911B) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/120.0.0.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/440.0.0.30.113;]';

it('counts a visitor under the source of the first visit, and never stores an IP', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $human = ['User-Agent' => V18_HUMAN];
    $visit = fn (string $id, string $query) => $this->withHeaders($human)->withCookie('tl_bv', str_pad($id, 32, '0'))->get("/book/{$slug}{$query}");

    $visit('a', '?src=whatsapp');
    $visit('a', '?src=instagram');
    foreach (['b' => '?src=qr', 'c' => '?src=facebook', 'd' => '?src=somethingelse', 'e' => ''] as $id => $query) {
        $visit($id, $query);
    }

    $rows = DB::table('booking_link_visitors')->where('therapist_id', $therapist->id)->orderBy('id')->pluck('src')->all();

    expect($rows)->toBe(['whatsapp', 'qr', 'facebook', 'direct', 'direct'])
        ->and(DB::table('booking_link_visits')->count())->toBe(0)
        ->and(Schema::getColumnListing('booking_link_visits'))->toBe(['id', 'therapist_id', 'date', 'visits', 'src']);
});

function detectVisit($test, string $slug, string $id, string $agent = V18_HUMAN, ?string $referrer = null, string $query = ''): void
{
    $headers = ['User-Agent' => $agent] + ($referrer !== null ? ['Referer' => $referrer] : []);
    $test->withHeaders($headers)->withCookie('tl_bv', str_pad($id, 32, '0'))->get("/book/{$slug}{$query}");
}

function detectedSrc(int $therapistId): array
{
    return DB::table('booking_link_visitors')->where('therapist_id', $therapistId)->orderBy('id')->pluck('src')->all();
}

it('detects Instagram from the in-app user agent', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    detectVisit($this, $slug, 'a', V18_INSTAGRAM);

    expect(detectedSrc((int) $therapist->id))->toBe(['instagram']);
});

it('detects Facebook from the in-app user agent', function (string $agent): void {
    [$therapist, , $slug] = publicFlowSetUp();

    detectVisit($this, $slug, 'a', $agent);

    expect(detectedSrc((int) $therapist->id))->toBe(['facebook']);
})->with([
    'FBAN' => [V18_FBAN],
    'FBAV' => ['Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/120.0.0.0 Mobile Safari/537.36 FBAV/440.0.0.30.113'],
    'FB_IAB' => [V18_FBAV],
]);

it('counts a Facebook in-app user agent as a person, not a bot', function (string $agent): void {
    expect(BookingSource::isBot($agent))->toBeFalse();
})->with([[V18_FBAN], [V18_FBAV], [V18_INSTAGRAM]]);

it('detects the source from the referrer host', function (string $referrer, string $expected): void {
    [$therapist, , $slug] = publicFlowSetUp();

    detectVisit($this, $slug, 'a', V18_HUMAN, $referrer);

    expect(detectedSrc((int) $therapist->id))->toBe([$expected]);
})->with([
    'facebook.com' => ['https://facebook.com/', 'facebook'],
    'm.facebook.com' => ['https://m.facebook.com/story.php?id=1', 'facebook'],
    'www.facebook.com' => ['https://www.facebook.com/', 'facebook'],
    'l.facebook.com' => ['https://L.Facebook.com/l.php?u=x', 'facebook'],
    'lm.facebook.com' => ['https://www.lm.facebook.com/', 'facebook'],
    'l.messenger.com' => ['https://l.messenger.com/l.php?u=x', 'facebook'],
    'instagram.com' => ['https://instagram.com/', 'instagram'],
    'l.instagram.com' => ['https://l.instagram.com/?u=x', 'instagram'],
    'wa.me' => ['https://wa.me/96171123456', 'whatsapp'],
    'whatsapp.com' => ['https://whatsapp.com/', 'whatsapp'],
    'web.whatsapp.com' => ['https://web.whatsapp.com/', 'whatsapp'],
    'upper case host' => ['https://WWW.Facebook.COM/', 'facebook'],
    'other site' => ['https://example.com/', 'direct'],
    'wider subdomain is not matched' => ['https://business.facebook.com/', 'direct'],
    'look alike host' => ['https://notfacebook.com/', 'direct'],
]);

it('lets the user agent rules beat the referrer in order', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    detectVisit($this, $slug, 'a', V18_INSTAGRAM, 'https://facebook.com/');
    detectVisit($this, $slug, 'b', V18_FBAN, 'https://l.instagram.com/');
    detectVisit($this, $slug, 'c', V18_HUMAN, 'https://web.whatsapp.com/');

    expect(detectedSrc((int) $therapist->id))->toBe(['instagram', 'facebook', 'whatsapp']);
});

it('lets a valid ?src beat the user agent and the referrer, and falls through when it is not valid', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    detectVisit($this, $slug, 'a', V18_FBAN, 'https://facebook.com/', '?src=instagram');
    detectVisit($this, $slug, 'b', V18_HUMAN, 'https://wa.me/', '?src=QR');
    detectVisit($this, $slug, 'c', V18_FBAN, null, '?src=nonsense');
    detectVisit($this, $slug, 'd', V18_HUMAN, 'https://instagram.com/', '?src=');

    expect(detectedSrc((int) $therapist->id))->toBe(['instagram', 'qr', 'facebook', 'instagram']);
});

it('reads direct when nothing identifies the source', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    detectVisit($this, $slug, 'a');

    expect(detectedSrc((int) $therapist->id))->toBe(['direct']);
});

it('only lets the first counted visit set the source', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    detectVisit($this, $slug, 'a', V18_HUMAN, 'https://facebook.com/');
    detectVisit($this, $slug, 'a', V18_INSTAGRAM, 'https://l.instagram.com/', '?src=whatsapp');

    expect(detectedSrc((int) $therapist->id))->toBe(['facebook'])
        ->and(DB::table('booking_link_visitors')->where('therapist_id', $therapist->id)->value('views'))->toBe(2);
});

it('stores the detected source on the booking request from the first page of the session', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.otp_enabled', false);

    $this->withHeaders(['User-Agent' => V18_HUMAN, 'Referer' => 'https://m.facebook.com/'])->get("/book/{$slug}");
    $this->withHeaders(['User-Agent' => V18_HUMAN, 'Referer' => 'https://instagram.com/'])->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    publicFlowNewDetails($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->src)->toBe('facebook');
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

    createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null, 'src' => 'whatsapp']);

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
    $visitors = app(BookingLinkVisitorRepository::class);
    $now = CarbonImmutable::now('Asia/Beirut');

    foreach ($sources as $i => $src) {
        $visitors->insertIfNew($therapistId, $now->startOfMonth()->toDateString(), hash('sha256', "v{$i}"), null, $src, $now);
    }
}

it('shows the stats line with the source breakdown, and none when there are no visitors', function (): void {
    [$therapist] = createRequestSetUp();
    $line = fn (): string => app(BookingPageStatusData::class)->for($therapist)['month_line'];

    expect($line())->not->toContain('From ');

    visitorSeed((int) $therapist->id, ['whatsapp', 'whatsapp', 'qr', 'direct', 'instagram', 'facebook', 'facebook']);

    $month = app(BookingLinkStatsService::class)->thisMonth((int) $therapist->id);

    expect($month['visits'])->toBe(7)
        ->and($month['sources'])->toBe([['key' => 'instagram', 'visits' => 1], ['key' => 'facebook', 'visits' => 2], ['key' => 'direct', 'visits' => 4]])
        ->and($line())->toContain('7 people visited your link')->toContain('From Instagram 1, Facebook 2, Direct or WhatsApp 4.');

    app()->setLocale('ar');
    expect($line())->toContain('فيسبوك 2')->toContain('مباشر أو واتساب 4');
});

it('shares the plain link: no source on the WhatsApp share link', function (): void {
    $links = app(BookingLinkBuilder::class);

    expect($links->whatsAppShareUrl('abcd-efgh'))->toBe('https://wa.me/?text='.rawurlencode($links->url('abcd-efgh')))
        ->and($links->url('abcd-efgh'))->not->toContain('src=');
});

it('encodes the plain booking link in the QR code, with no source', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $url = app(BookingLinkBuilder::class)->url($slug);

    $svg = $this->actingAs($therapist)->get('/api/physio/settings/booking/qr?format=svg')->assertOk()->streamedContent();

    expect($svg)->toBe(BookingQrCode::svg($url))
        ->and($svg)->not->toBe(BookingQrCode::svg($url.'?src=qr'));
});

it('sends the month as numbers: visitors, bookings by outcome, a null conversion and the sources', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [5]);
    $month = fn (): array => app(BookingPageStatusData::class)->for($therapist)['month'];

    expect($month())->toBe(['visits' => 0, 'bookings' => 0, 'waiting' => 0, 'declined' => 0, 'conversion' => null, 'sources' => []]);

    visitorSeed((int) $therapist->id, ['whatsapp', 'whatsapp', 'qr', 'direct', 'direct', 'direct', 'facebook']);

    createRequestPhone($therapist, '71 100 001', otpVerified: true);
    createRequestSubmit($therapist, $location, ['src' => 'whatsapp']);

    // Seven visitors is below the minimum for a conversion rate. whatsapp and qr rows count as direct.
    expect($month())->toBe([
        'visits' => 7,
        'bookings' => 0,
        'waiting' => 1,
        'declined' => 0,
        'conversion' => null,
        'sources' => [['key' => 'facebook', 'visits' => 1], ['key' => 'direct', 'visits' => 6]],
    ]);
});
