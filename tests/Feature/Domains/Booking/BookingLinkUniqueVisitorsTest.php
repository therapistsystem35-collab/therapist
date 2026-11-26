<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingLinkVisitorRepository;
use App\Domains\Booking\Interface\Services\IBookingLinkStatsService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Booking link stats: count real people, not page loads
|--------------------------------------------------------------------------
|
| One row per person per practice month in booking_link_visitors, by HMAC hashes only. Bookings by outcome
| and a conversion rate come from the public link requests of the same month.
|
*/

const UV_HUMAN = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile Safari/604.1';
const UV_IG_IN_APP = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 312.0.0.29.112 (iPhone14,5; iOS 17_1; en_US; en; scale=3.00; 1170x2532; 548339486)';

function uvId(string $seed): string
{
    return substr(md5($seed), 0, 32);
}

function uvHmac(string $value): string
{
    return hash_hmac('sha256', $value, (string) config('booking.stats.salt'));
}

/**
 * One request with its own cookie and headers (the test case keeps both between calls).
 *
 * @param  array<string, string>  $headers
 * @return Illuminate\Testing\TestResponse
 */
function uvVisit(string $slug, ?string $id = null, string $query = '', string $agent = UV_HUMAN, string $method = 'GET', array $headers = [])
{
    // Cleared by value: an empty header or cookie reads as absent.
    $test = test()
        ->withHeaders($headers + ['User-Agent' => $agent, 'Purpose' => '', 'Sec-Purpose' => '', 'X-Purpose' => ''])
        ->withCookie('tl_bv', $id ?? '');

    if ($method === 'GET') {
        return $test->get("/book/{$slug}{$query}");
    }

    return $test->call($method, "/book/{$slug}{$query}", [], [], [], ['HTTP_USER_AGENT' => $agent]);
}

/** A free slot per request, so capacity never limits a test. @return array{date: string, startTime: string} */
function uvSlot(int $n): array
{
    return ['date' => '2026-11-0'.(4 + intdiv($n, 11)), 'startTime' => sprintf('%02d:00', 8 + $n % 11)];
}

function uvRows(User $therapist): Illuminate\Support\Collection
{
    return DB::table('booking_link_visitors')->where('therapist_id', $therapist->id)->orderBy('id')->get();
}

function uvSeedVisitors(int $therapistId, int $count, ?string $fallbackFor = null): void
{
    $repo = app(IBookingLinkVisitorRepository::class);
    $now = CarbonImmutable::now('Asia/Beirut');

    for ($i = 0; $i < $count; $i++) {
        $repo->insertIfNew($therapistId, $now->startOfMonth()->toDateString(), uvHmac("seed-{$i}"), $i === 0 ? $fallbackFor : null, 'direct', $now);
    }
}

it('counts one visitor who opens the start page 20 times in a month', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    for ($i = 0; $i < 20; $i++) {
        uvVisit($slug, uvId('same'))->assertOk();
    }

    $rows = uvRows($therapist);

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->views)->toBe(20)
        ->and(app(IBookingLinkStatsService::class)->thisMonth((int) $therapist->id)['visits'])->toBe(1);
});

it('counts the same visitor once in each of two months', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    uvVisit($slug, uvId('same'));
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00', 'Asia/Beirut'));
    uvVisit($slug, uvId('same'));
    uvVisit($slug, uvId('same'));

    expect(uvRows($therapist)->pluck('month')->all())->toBe(['2026-11-01', '2026-12-01'])
        ->and(uvRows($therapist)->pluck('views')->all())->toBe([1, 2]);
});

it('counts a visitor without cookies once, and once when the cookie arrives later', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    // Cookies blocked: the same IP and user agent are the identity.
    uvVisit($slug)->assertOk();
    uvVisit($slug)->assertOk();
    uvVisit($slug)->assertOk();

    expect(uvRows($therapist))->toHaveCount(1)->and(uvRows($therapist)->first()->views)->toBe(3);

    // A different person (another user agent), first without, then with the cookie the first response set.
    $first = uvVisit($slug, null, '', 'Mozilla/5.0 (Linux; Android 14) Chrome/120 Mobile Safari/537.36');
    $cookie = $first->getCookie('tl_bv');

    expect($cookie)->not->toBeNull()->and($cookie->getValue())->toMatch('/^[0-9a-f]{32}$/')
        ->and($cookie->getPath())->toBe('/book')->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax');

    uvVisit($slug, $cookie->getValue(), '', 'Mozilla/5.0 (Linux; Android 14) Chrome/120 Mobile Safari/537.36');
    uvVisit($slug, null, '', 'Mozilla/5.0 (Linux; Android 14) Chrome/120 Mobile Safari/537.36');

    expect(uvRows($therapist))->toHaveCount(2)->and(uvRows($therapist)->last()->views)->toBe(3);
});

it('sets the cookie only when the load created the row, so a cleared cookie jar is not counted twice', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $first = uvVisit($slug)->assertOk();

    expect($first->getCookie('tl_bv'))->not->toBeNull()
        ->and(uvRows($therapist))->toHaveCount(1);

    // The jar was cleared: same IP and user agent, no cookie. The row exists, so no cookie is issued.
    // (The test app lives across requests, so the cookie queued by the first one is dropped by hand.)
    app('cookie')->flushQueuedCookies();
    $second = uvVisit($slug)->assertOk();

    expect($second->getCookie('tl_bv'))->toBeNull()
        ->and(uvRows($therapist))->toHaveCount(1)
        ->and(uvRows($therapist)->first()->views)->toBe(2);
});

it('ignores a cookie that is not 32 hex characters', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $response = uvVisit($slug, 'not-a-visitor-id');

    expect($response->getCookie('tl_bv'))->not->toBeNull()
        ->and(uvRows($therapist)->first()->fallback_hash)->not->toBeNull();
});

it('inserts the same identity once, and says so the second time', function (): void {
    [$therapist] = publicFlowSetUp();
    $repo = app(IBookingLinkVisitorRepository::class);
    $now = CarbonImmutable::now('Asia/Beirut');
    $month = $now->startOfMonth()->toDateString();

    $first = $repo->insertIfNew((int) $therapist->id, $month, uvHmac('a'), uvHmac('fb'), 'qr', $now);
    $sameVisitor = $repo->insertIfNew((int) $therapist->id, $month, uvHmac('a'), null, 'direct', $now);
    $sameFallback = $repo->insertIfNew((int) $therapist->id, $month, uvHmac('b'), uvHmac('fb'), 'direct', $now);
    $other = $repo->insertIfNew((int) $therapist->id, $month, uvHmac('c'), null, 'direct', $now);
    $anotherNull = $repo->insertIfNew((int) $therapist->id, $month, uvHmac('d'), null, 'direct', $now);

    expect([$first, $sameVisitor, $sameFallback, $other, $anotherNull])->toBe([1, 0, 0, 1, 1])
        ->and(uvRows($therapist))->toHaveCount(3)
        ->and(uvRows($therapist)->first()->src)->toBe('qr');
});

it('counts only a GET of the start page: no steps, API calls, HEAD, prefetch, preview or owner', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    foreach (['time', 'details', 'review', 'done', 'location'] as $step) {
        $this->withHeaders(['User-Agent' => UV_HUMAN])->withCookie('tl_bv', uvId('x'))->get("/book/{$slug}/{$step}");
    }

    $this->actingAs($therapist)->withHeaders(['User-Agent' => UV_HUMAN])->getJson('/api/physio/settings/booking');
    $this->flushSession();
    auth()->guard('web')->logout();
    expect(uvRows($therapist))->toHaveCount(0);

    uvVisit($slug, uvId('x'), '', UV_HUMAN, 'HEAD');
    uvVisit($slug, uvId('x'), '?preview=1');

    foreach (['Purpose' => 'prefetch', 'Sec-Purpose' => 'prefetch;prerender', 'X-Purpose' => 'Prefetch'] as $name => $value) {
        uvVisit($slug, uvId('x'), '', UV_HUMAN, 'GET', [$name => $value]);
    }

    expect(uvRows($therapist))->toHaveCount(0);

    $this->actingAs($therapist);
    uvVisit($slug, uvId('owner'));
    expect(uvRows($therapist))->toHaveCount(0);

    $this->actingAs(User::factory()->create());
    uvVisit($slug, uvId('other'));
    expect(uvRows($therapist))->toHaveCount(1);
});

it('never counts a bot, and counts a person in the Instagram in-app browser', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $bots = [
        '^WhatsApp/' => 'WhatsApp/2.23.20.0 A',
        'facebookexternalhit' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
        'Facebot' => 'Mozilla/5.0 (compatible; Facebot 1.0; +https://developers.facebook.com/docs/sharing/webmasters/crawler)',
        '^Instagram' => 'Instagram 312.0.0.29.112 Android (30/11; 420dpi; 1080x2220; samsung; SM-G975F; beyond2; exynos9820; en_US; 548339486)',
        'Twitterbot' => 'Twitterbot/1.0',
        'Slackbot' => 'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)',
        'TelegramBot' => 'TelegramBot (like TwitterBot)',
        'Discordbot' => 'Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)',
        'LinkedInBot' => 'LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +https://www.linkedin.com)',
        'Googlebot' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        'bingbot' => 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
    ];

    expect(array_keys($bots))->toBe(config('booking.stats.bot_user_agents'));

    foreach ($bots as $agent) {
        uvVisit($slug, uvId($agent), '', $agent)->assertOk();
    }

    expect(uvRows($therapist))->toHaveCount(0);

    uvVisit($slug, uvId('ig'), '?src=instagram', UV_IG_IN_APP)->assertOk();

    expect(uvRows($therapist))->toHaveCount(1)->and(uvRows($therapist)->first()->src)->toBe('instagram');
});

it('does not count and does not fail when the stats salt is missing', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    config()->set('booking.stats.salt', '');

    uvVisit($slug, uvId('a'))->assertOk();

    expect(uvRows($therapist))->toHaveCount(0);
});

it('stores no IP, user agent or visitor id, only hashes', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    config()->set('booking.otp_enabled', false);
    $id = uvId('privacy');
    $ip = '198.51.100.77';

    // Once with the cookie, once without it (the fallback hash).
    $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['User-Agent' => UV_HUMAN]);
    uvVisit($slug)->assertOk();
    $this->withCookie('tl_bv', $id)->get("/book/{$slug}");

    $this->withCookie('tl_bv', $id);
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    publicFlowNewDetails($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $request = BookingRequest::query()->sole();
    $visitor = uvRows($therapist)->first();

    expect($visitor->visitor_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($request->visitor_hash)->toBe(uvHmac($id));

    foreach ([$visitor, DB::table('booking_requests')->where('id', $request->id)->first()] as $row) {
        $json = json_encode((array) $row);

        foreach ([$ip, UV_HUMAN, 'iPhone', $id] as $secret) {
            expect($json)->not->toContain($secret);
        }
    }

    foreach (uvRows($therapist) as $row) {
        expect($row->visitor_hash)->toMatch('/^[0-9a-f]{64}$/');

        if ($row->fallback_hash !== null) {
            expect($row->fallback_hash)->toMatch('/^[0-9a-f]{64}$/');
        }
    }
});

it('stores the fallback hash on a request from a visitor without the cookie', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    config()->set('booking.otp_enabled', false);
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->withHeaders(['User-Agent' => UV_HUMAN]);

    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect();

    expect(BookingRequest::query()->sole()->visitor_hash)->toBe(uvHmac('198.51.100.9|'.UV_HUMAN.'|'.$therapist->id.'|2026-11'));
});

it('counts bookings by outcome for public link requests of the month only', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [1]);
    $make = function (int $n, array $overrides = []) use ($therapist, $location): BookingRequest {
        createRequestPhone($therapist, '71 300 0'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), otpVerified: true);
        createRequestSubmit($therapist, $location, $overrides + uvSlot($n));

        return BookingRequest::query()->latest('id')->firstOrFail();
    };

    // Direct confirm of a returning patient.
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null, 'startTime' => '19:00']);
    expect(BookingRequest::query()->sole()->confirmed_directly)->toBeTrue();

    $statuses = [
        BookingRequestStatus::Accepted, BookingRequestStatus::Pending, BookingRequestStatus::Pending,
        BookingRequestStatus::Rejected, BookingRequestStatus::Expired,
        BookingRequestStatus::Void, BookingRequestStatus::CancelledByPatient,
    ];

    foreach ($statuses as $n => $status) {
        $make($n)->forceFill(['status' => $status->value])->save();
    }

    // Patient panel bookings are counted nowhere, and neither is a request from last month.
    $make(20)->forceFill(['source' => BookingRequestSource::PatientPortal->value, 'status' => BookingRequestStatus::Accepted->value])->save();
    $make(21)->forceFill(['created_at' => now()->subMonths(2), 'status' => BookingRequestStatus::Accepted->value])->save();

    $month = app(IBookingLinkStatsService::class)->thisMonth((int) $therapist->id);

    expect($month['bookings'])->toBe(2)
        ->and($month['waiting'])->toBe(2)
        ->and($month['declined'])->toBe(2);
});

it('measures conversion in unique visitors, null below the minimum and never above 100', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [1]);
    $stats = fn (): array => app(IBookingLinkStatsService::class)->thisMonth((int) $therapist->id);
    $submit = function (int $n, string $hash) use ($therapist, $location): void {
        createRequestPhone($therapist, '71 400 0'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), otpVerified: true);
        createRequestSubmit($therapist, $location, ['visitorHash' => $hash] + uvSlot($n));
    };

    uvSeedVisitors((int) $therapist->id, 19, uvHmac('fallback-of-seed-0'));
    $submit(1, uvHmac('seed-1'));
    expect($stats()['conversion'])->toBeNull();

    uvSeedVisitors((int) $therapist->id, 20, uvHmac('fallback-of-seed-0'));

    // Two requests by one visitor, one by a visitor matched through the fallback hash, one stranger.
    $submit(2, uvHmac('seed-1'));
    $submit(3, uvHmac('fallback-of-seed-0'));
    $submit(4, uvHmac('nobody'));

    expect($stats()['visits'])->toBe(20)
        ->and($stats()['conversion'])->toBe(10);

    config()->set('booking.stats.min_visits_for_conversion', 1);
    foreach (range(2, 19) as $i) {
        $submit(10 + $i, uvHmac("seed-{$i}"));
    }

    expect($stats()['conversion'])->toBe(100);
});

it('measures conversion from a real visit and submit', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.otp_enabled', false);
    config()->set('booking.stats.min_visits_for_conversion', 1);
    $this->withHeaders(['User-Agent' => UV_HUMAN])->withCookie('tl_bv', uvId('buyer'));

    $this->get("/book/{$slug}")->assertOk();
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    publicFlowNewDetails($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect();

    $therapistId = (int) BookingRequest::query()->sole()->therapist_id;

    expect(app(IBookingLinkStatsService::class)->thisMonth($therapistId))->toMatchArray(['visits' => 1, 'waiting' => 1, 'conversion' => 100]);
});

it('keeps the source of the first counted visit, and reads an unknown one as direct', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    uvVisit($slug, uvId('a'), '?src=qr');
    uvVisit($slug, uvId('a'), '?src=whatsapp');
    uvVisit($slug, uvId('b'), '?src=nonsense');

    expect(uvRows($therapist)->pluck('src')->all())->toBe(['qr', 'direct'])
        ->and(app(BookingLinkBuilder::class)->urlFor('abcd-efgh', 'qr'))->toEndWith('/book/abcd-efgh?src=qr');
});

it('leaves the old daily counter untouched through the migration round trip and new visits', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    DB::table('booking_link_visits')->insert([
        ['therapist_id' => $therapist->id, 'date' => '2026-10-30', 'src' => 'direct', 'visits' => 7],
        ['therapist_id' => $therapist->id, 'date' => '2026-11-02', 'src' => 'qr', 'visits' => 3],
    ]);
    $before = DB::table('booking_link_visits')->orderBy('id')->get()->toJson();

    $names = ['2026_11_26_000001_create_booking_link_visitors_table', '2026_11_26_000002_add_visitor_hash_to_booking_requests_table'];

    foreach (array_reverse($names) as $name) {
        (require database_path("migrations/{$name}.php"))->down();
    }

    expect(Schema::hasTable('booking_link_visitors'))->toBeFalse()
        ->and(Schema::hasColumn('booking_requests', 'visitor_hash'))->toBeFalse();

    foreach ($names as $name) {
        (require database_path("migrations/{$name}.php"))->up();
    }

    expect(Schema::hasTable('booking_link_visitors'))->toBeTrue()
        ->and(Schema::hasColumn('booking_requests', 'visitor_hash'))->toBeTrue();

    uvVisit($slug, uvId('a'), '?src=qr');
    uvVisit($slug, uvId('a'));

    expect(DB::table('booking_link_visits')->orderBy('id')->get()->toJson())->toBe($before)
        ->and(uvRows($therapist))->toHaveCount(1);
});
