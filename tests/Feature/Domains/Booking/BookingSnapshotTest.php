<?php

declare(strict_types=1);

use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/AvailabilityTestHelpers.php';
require_once dirname(__DIR__, 3).'/Support/Fixtures.php';

/*
|--------------------------------------------------------------------------
| Booking screen JSON snapshots (Track A)
|--------------------------------------------------------------------------
|
| The exact JSON of every booking screen, in en and ar: the contract between
| BookingScreenData and the React booking pages (whose screen tests render these
| files). Recorded in S0 from the Blade-era data; Track A re-recorded them only to
| add what the Blade views used to work out (header, clinic links, time labels,
| flashed errors and answers) and to drop the copy and the CSP nonce.
|
| Ids, UUIDs, the slug and the manage tokens are placeholders
| (bookingSnapshotNormalize); the clock and the seed are fixed.
|
*/

/**
 * Walks the public flow once and returns every screen as [status, decoded JSON].
 *
 * @return array<string, array{status: int, json: array<mixed>}>
 */
function bookingSnapshotScreens(string $lang): array
{
    $test = test();
    $screens = [];
    $q = '?lang='.$lang;

    $take = static function (string $name, TestResponse $response) use (&$screens): TestResponse {
        $screens[$name] = ['status' => $response->getStatusCode(), 'json' => (array) $response->json()];

        return $response;
    };
    $tokenFrom = static function (TestResponse $response): string {
        $json = json_encode($response->json(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $json, $match);

        return $match[1] ?? throw new RuntimeException('No manage link in the done screen.');
    };

    [$therapist, $locations, $slug] = publicFlowSetUp(capacities: [1, 1]);
    // The recorded name, set here: a faker name changes with the tests that ran before in the same process.
    $therapist->update(['phone' => '+96171123456', 'first_name' => 'Margarete', 'middle_name' => null, 'last_name' => 'Carter']);
    $locations[0]->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5, Beirut', 'maps_url' => null, 'phone' => '+9611345678']);
    $locations[1]->update(['name' => 'Achrafieh Clinic', 'address' => 'Sassine Square, Achrafieh', 'maps_url' => null, 'phone' => '+9611876543']);

    $start = static function (string $type) use ($test, $slug, $locations): void {
        $test->get("/book/{$slug}");
        $test->post("/book/{$slug}/type", ['patient_type' => $type]);
        $test->post("/book/{$slug}/location", ['location_id' => $locations[0]->id]);
    };
    $review = ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''];

    // New patient: landing, location, day and times, details, review, done, manage, cancel confirm.
    $take('landing', $test->getJson("/book/{$slug}{$q}"));
    $test->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $take('location', $test->getJson("/book/{$slug}/location{$q}"));
    $test->post("/book/{$slug}/location", ['location_id' => $locations[0]->id]);
    $take('time', $test->getJson("/book/{$slug}/time?date=2026-11-04&lang={$lang}"));
    $take('times', $test->getJson("/book/{$slug}/times?date=2026-11-05&lang={$lang}"));
    $test->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $take('details-new', $test->getJson("/book/{$slug}/details{$q}"));
    publicFlowNewDetails($slug, 'Rami Khoury', '71 123 456');
    $take('review', $test->getJson("/book/{$slug}/review{$q}"));
    $test->post("/book/{$slug}/review", $review);
    $token = $tokenFrom($take('done-pending', $test->getJson("/book/{$slug}/done{$q}")));
    $take('manage-pending', $test->getJson("/booking/{$token}{$q}"));
    $take('manage-confirm', $test->getJson("/booking/{$token}/cancel/request{$q}"));

    // Returning patient: details, a wrong file number, then confirmed and managed.
    $patient = createRequestPatient($therapist, '71 765 432', 'Ahmad', 'Nasser');
    $start('returning');
    $test->post("/book/{$slug}/time", ['date' => '2026-11-05', 'time' => '11:00']);
    $take('details-returning', $test->getJson("/book/{$slug}/details{$q}"));
    publicFlowReturningDetails($slug, 'WRONG-1', '71 765 432');
    $take('details-nomatch', $test->getJson("/book/{$slug}/details{$q}"));
    publicFlowReturningDetails($slug, (string) bookingCodeFor($patient), '71 765 432');
    $test->post("/book/{$slug}/review", $review);
    $confirmed = $tokenFrom($take('done-confirmed', $test->getJson("/book/{$slug}/done{$q}")));
    $take('manage-confirmed', $test->getJson("/booking/{$confirmed}{$q}"));

    // "Who is this booking for?": a guardian whose phone reaches the own file and a dependent (first names only).
    $guardian = createRequestPatient($therapist, '71 654 321', 'Maya', 'Haddad');
    createRequestDependent($therapist, $guardian, 'Lina', 'Haddad');
    $start('returning');
    $test->post("/book/{$slug}/time", ['date' => '2026-11-05', 'time' => '14:00']);
    publicFlowReturningDetails($slug, bookingCodeFor($guardian), '71 654 321');
    $take('patient', $test->getJson("/book/{$slug}/patient{$q}"));
    // The choices carry randomized encrypted ids: placeholders, like the database ids.
    $screens['patient']['json']['props']['patients'] = array_map(
        static fn (array $row): array => [...$row, 'id' => '{patient}'],
        $screens['patient']['json']['props']['patients'],
    );

    // "This time was just taken".
    $start('new');
    $test->post("/book/{$slug}/time", ['date' => '2026-11-06', 'time' => '10:00']);
    publicFlowNewDetails($slug, 'Rami Khoury', '71 555 444');
    availabilityAppointment($therapist, $locations[0], '2026-11-06', '10:00');
    $take('taken', $test->postJson("/book/{$slug}/review{$q}", $review));

    // The six digit code step.
    config()->set('booking.otp_enabled', true);
    Queue::fake([SendBookingOtpJob::class]);
    $start('new');
    $test->post("/book/{$slug}/time", ['date' => '2026-11-07', 'time' => '10:00']);
    $take('details-otp', $test->getJson("/book/{$slug}/details{$q}"));
    publicFlowNewDetails($slug, 'Rami Khoury', '71 999 888');
    $take('code', $test->getJson("/book/{$slug}/code{$q}"));

    // Rate limited: the slots notice and the manage page.
    config()->set('booking.slots_per_ip_per_minute', 0);
    $take('notice', $test->getJson("/book/{$slug}{$q}"));
    config()->set('booking.manage_per_ip_per_minute', 0);
    $take('manage-limited', $test->getJson("/booking/{$token}{$q}"));
    config()->set('booking.slots_per_ip_per_minute', 1000);
    config()->set('booking.manage_per_ip_per_minute', 1000);

    // Closed, link not active, unknown manage link.
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
    $take('closed', $test->getJson("/book/{$slug}{$q}"));
    $take('inactive', $test->getJson("/book/does-not-exist{$q}"));
    $take('manage-gone', $test->getJson('/booking/'.str_repeat('z', 48).$q));

    $replace = [$token => '{token}', $confirmed => '{token}', $slug => '{slug}'];
    $locationKeys = [(int) $locations[0]->id => '{location:0}', (int) $locations[1]->id => '{location:1}'];

    return array_map(static fn (array $screen): array => [
        'status' => $screen['status'],
        'json' => bookingSnapshotNormalize($screen['json'], $replace, $locationKeys),
    ], $screens);
}

/**
 * Database ids (sequences are not rolled back between tests), UUIDs (the idempotency key), the random booking slug and the manage tokens become placeholders, and so do the
 * keys of maps keyed by location id (directions). Everything else is compared as is.
 *
 * @param  array<string, string>  $replace
 * @param  array<int, string>  $locationKeys
 */
function bookingSnapshotNormalize(mixed $value, array $replace, array $locationKeys, int|string|null $key = null): mixed
{
    if (is_array($value)) {
        $isList = array_is_list($value);
        $normalized = [];
        foreach ($value as $childKey => $child) {
            $mappedKey = ! $isList && is_int($childKey) ? ($locationKeys[$childKey] ?? $childKey) : $childKey;
            $normalized[$mappedKey] = bookingSnapshotNormalize($child, $replace, $locationKeys, $childKey);
        }

        return $normalized;
    }

    if (is_string($key) && is_int($value) && preg_match('/^id$|_id$|[a-z]Id$/', $key) === 1) {
        return '{id}';
    }

    if (! is_string($value)) {
        return $value;
    }

    return (string) preg_replace('/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i', '{uuid}', strtr($value, $replace));
}

function bookingSnapshotPath(string $name, string $lang): string
{
    return "tests/Feature/Domains/Booking/Snapshots/{$name}.{$lang}.json";
}

const BOOKING_SNAPSHOT_SCREENS = [
    'landing', 'location', 'time', 'times', 'details-new', 'review', 'done-pending', 'manage-pending',
    'manage-confirm', 'details-returning', 'details-nomatch', 'done-confirmed', 'manage-confirmed', 'patient', 'taken',
    'details-otp', 'code', 'notice', 'manage-limited', 'closed', 'inactive', 'manage-gone',
];

beforeEach(function (): void {
    pinFixtureAppUrl();
    fake()->seed(20261102);
});

test('records the booking screen snapshots', function (string $lang): void {
    $screens = bookingSnapshotScreens($lang);

    foreach ($screens as $name => $screen) {
        writeJsonFixture(bookingSnapshotPath($name, $lang), $screen);
    }

    expect(array_keys($screens))->toBe(BOOKING_SNAPSHOT_SCREENS);
})->with(['en', 'ar'])->skip(fn (): bool => ! recordingFixtures(), 'Set RECORD_FIXTURES=1 to record.');

test('every booking screen returns its recorded json', function (string $lang): void {
    $screens = bookingSnapshotScreens($lang);

    expect(array_keys($screens))->toBe(BOOKING_SNAPSHOT_SCREENS);

    foreach ($screens as $name => $screen) {
        expect(withoutIcuCountryNames($screen))
            ->toBe(withoutIcuCountryNames(readJsonFixture(bookingSnapshotPath($name, $lang))), "Booking screen {$name} ({$lang}) changed.");
    }
})->with(['en', 'ar']);

/**
 * Country names come from the ICU data of the PHP intl build (ICU 72 says "Turkey", newer ICU "Türkiye"), and the list is
 * ordered by name. Drop the names and order by code so the snapshot compares our own data on any machine.
 *
 * @param  array<string, mixed>  $screen
 * @return array<string, mixed>
 */
function withoutIcuCountryNames(array $screen): array
{
    if (! isset($screen['json']['props']['countries']) || ! is_array($screen['json']['props']['countries'])) {
        return $screen;
    }

    $countries = array_map(static function (array $country): array {
        unset($country['name']);

        return $country;
    }, $screen['json']['props']['countries']);

    usort($countries, static fn (array $a, array $b): int => strcmp((string) $a['code'], (string) $b['code']));
    $screen['json']['props']['countries'] = $countries;

    return $screen;
}
