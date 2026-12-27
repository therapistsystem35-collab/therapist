<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/AvailabilityTestHelpers.php';

/**
 * Screenshot tooling, not a regression test. Walks the whole public flow on the test database and writes
 * the HTML of every page to $BOOKING_SCREENS_DIR/{lang}/{name}.html with the real (built) Vite assets, so a
 * headless browser can render them at each device size without touching the dev database. Skipped unless
 * BOOKING_SCREENS_DIR is set:
 *
 *   docker exec -e BOOKING_SCREENS_DIR=/var/www/html/storage/app/mobile-screens \
 *     -e PEST_DB_DATABASE=therapist_testing_booking myproject-app-1 \
 *     php artisan test tests/Feature/Domains/Booking/MobileScreensDumpTest.php
 */
it('dumps every booking page for the mobile screenshots', function (string $lang): void {
    $root = rtrim((string) getenv('BOOKING_SCREENS_DIR'), '/').'/'.$lang;
    @mkdir($root, 0775, true);
    $this->withVite();

    $dump = function (string $name, TestResponse $response) use ($root): TestResponse {
        file_put_contents("{$root}/{$name}.html", $response->getContent());

        return $response;
    };
    $q = '?lang='.$lang;

    [$therapist, $locations, $slug] = publicFlowSetUp(capacities: [1, 1]);
    $therapist->update(['phone' => '+96171123456']);
    $locations[0]->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5, Beirut', 'maps_url' => null]);
    $locations[1]->update(['name' => 'Achrafieh Clinic', 'address' => 'Sassine Square, Achrafieh', 'maps_url' => null]);

    $start = function (string $type) use ($slug, $locations): void {
        $this->get("/book/{$slug}");
        $this->post("/book/{$slug}/type", ['patient_type' => $type]);
        $this->post("/book/{$slug}/location", ['location_id' => $locations[0]->id]);
    };

    // New patient: landing, location, date and time, details, review, done (pending), manage.
    $dump('landing', $this->get("/book/{$slug}{$q}"));
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $dump('location', $this->get("/book/{$slug}/location{$q}"));
    $this->post("/book/{$slug}/location", ['location_id' => $locations[0]->id]);
    $dump('time', $this->get("/book/{$slug}/time?date=2026-11-04&lang={$lang}"));
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $dump('details-new', $this->get("/book/{$slug}/details{$q}"));
    publicFlowNewDetails($slug, 'Rami Khoury', '71 123 456');
    $dump('review', $this->get("/book/{$slug}/review{$q}"));
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
    $done = $dump('done-pending', $this->get("/book/{$slug}/done{$q}"));
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $done->getContent(), $m);
    $token = $m[1];
    $dump('manage-pending', $this->get("/booking/{$token}{$q}"));
    $dump('manage-cancel-confirm', $this->get("/booking/{$token}/cancel/request{$q}"));

    // Returning patient: details, a wrong file number, then confirmed and managed.
    $patient = createRequestPatient($therapist, '71 765 432', 'Ahmad', 'Nasser');
    $start('returning');
    $this->post("/book/{$slug}/time", ['date' => '2026-11-05', 'time' => '11:00']);
    $dump('details-returning', $this->get("/book/{$slug}/details{$q}"));
    publicFlowReturningDetails($slug, 'WRONG-1', '71 765 432');
    $dump('details-nomatch', $this->get("/book/{$slug}/details{$q}"));
    publicFlowReturningDetails($slug, (string) bookingCodeFor($patient), '71 765 432');
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
    $done = $dump('done-confirmed', $this->get("/book/{$slug}/done{$q}"));
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $done->getContent(), $m);
    $dump('manage-confirmed', $this->get("/booking/{$m[1]}{$q}"));

    // "This time was just taken".
    $start('new');
    $this->post("/book/{$slug}/time", ['date' => '2026-11-06', 'time' => '10:00']);
    publicFlowNewDetails($slug, 'Rami Khoury', '71 555 444');
    availabilityAppointment($therapist, $locations[0], '2026-11-06', '10:00');
    $dump('taken', $this->post("/book/{$slug}/review{$q}", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']));

    // The six digit code step.
    config()->set('booking.otp_enabled', true);
    Queue::fake([SendBookingOtpJob::class]);
    $start('new');
    $this->post("/book/{$slug}/time", ['date' => '2026-11-07', 'time' => '10:00']);
    $dump('details-otp', $this->get("/book/{$slug}/details{$q}"));
    publicFlowNewDetails($slug, 'Rami Khoury', '71 999 888');
    $dump('code', $this->get("/book/{$slug}/code{$q}"));

    // The flood pause: landing with the new patient choice drawn as paused.
    config()->set('booking.link_pause_at', 3);
    BookingRequest::factory()->count(3)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $locations[0]->id,
        'status' => BookingRequestStatus::Pending->value, 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);
    $dump('landing-paused', $this->get("/book/{$slug}{$q}"));
    config()->set('booking.link_pause_at', 0);

    // Closed, link not active, unknown manage link.
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
    $dump('closed', $this->get("/book/{$slug}{$q}"));

    // Booking off: one phone, two locations with different phones, no phone, no hours.
    $locations[0]->update(['phone' => null]);
    $locations[1]->update(['phone' => null]);
    $dump('off', $this->get("/book/{$slug}{$q}"));
    $locations[0]->update(['phone' => '+96170123456']);
    $locations[1]->update(['phone' => '+96103555777']);
    $dump('off-multi', $this->get("/book/{$slug}{$q}"));
    $locations[0]->update(['phone' => null]);
    $locations[1]->update(['phone' => null]);
    $therapist->forceFill(['phone' => null])->save();
    $dump('off-nophone', $this->get("/book/{$slug}{$q}"));
    $therapist->forceFill(['phone' => '+96171123456'])->save();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => true]);
    BookingWorkingHours::query()->delete();
    $dump('off-nohours', $this->get("/book/{$slug}{$q}"));
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
    $dump('inactive', $this->get("/book/does-not-exist{$q}"));
    $dump('manage-gone', $this->get('/booking/'.str_repeat('z', 48).$q));

    expect(glob("{$root}/*.html"))->toHaveCount(23);
})->with(['en', 'ar'])->skip(fn (): bool => ! getenv('BOOKING_SCREENS_DIR'), 'Set BOOKING_SCREENS_DIR to dump the booking pages for screenshots.');
