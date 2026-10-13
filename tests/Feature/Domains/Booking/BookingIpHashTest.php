<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use Livewire\Livewire;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

/**
 * ip_hash is an HMAC under BOOKING_IP_HASH_KEY, the way phone_hash is (spec 15.4.4). Rows written before
 * it was a plain SHA-256 and are left as they are: nothing compares them.
 */
it('makes ipHash an HMAC-SHA256 under its own key, not a plain hash', function (): void {
    config()->set('booking.ip_hash_key', 'key-a');
    $a = BookingRateLimits::ipHash('203.0.113.9');

    expect($a)->toHaveLength(64)
        ->and($a)->toBe(hash_hmac('sha256', '203.0.113.9', 'key-a'))
        ->and($a)->not->toBe(hash('sha256', '203.0.113.9'))
        ->and(BookingRateLimits::ipHash('203.0.113.9'))->toBe($a)
        ->and(BookingRateLimits::ipHash('203.0.113.10'))->not->toBe($a)
        ->and(BookingRateLimits::ipHash(null))->toBe(hash_hmac('sha256', '', 'key-a'));

    config()->set('booking.ip_hash_key', 'key-b');

    expect(BookingRateLimits::ipHash('203.0.113.9'))->not->toBe($a);
});

it('throws when BOOKING_IP_HASH_KEY is empty, with no fallback to another key', function (): void {
    config()->set('booking.phone_hash_key', 'a-phone-key');
    config()->set('booking.manage_token_key', 'a-manage-key');

    foreach ([null, ''] as $empty) {
        config()->set('booking.ip_hash_key', $empty);

        expect(fn () => BookingRateLimits::ipHash('203.0.113.9'))->toThrow(RuntimeException::class, 'BOOKING_IP_HASH_KEY is not set');
    }

    expect(file_get_contents(base_path('app/Domains/Booking/Support/BookingRateLimits.php')))->not->toContain('app.key');
});

it('stores the HMAC on a pending request and on a direct confirm', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    $patient = createRequestPatient($therapist, '71 777 888');

    createRequestPhone($therapist, '71 123 456');
    $pending = createRequestSubmit($therapist, $location, ['ip' => '203.0.113.77']);

    createRequestPhone($therapist, '71 777 888');
    $direct = createRequestSubmit($therapist, $location, [
        'ip' => '203.0.113.78', 'patientType' => App\Domains\Booking\Enums\BookingPatientType::Returning,
        'fileNumber' => $patient->file_no, 'fullName' => null, 'startTime' => '14:00',
    ]);

    expect($pending->status)->toBe(R::PENDING)
        ->and($direct->status)->toBe(R::CONFIRMED)
        ->and($pending->request->ip_hash)->toHaveLength(64)->toBe(BookingRateLimits::ipHash('203.0.113.77'))
        ->and($direct->request->ip_hash)->toHaveLength(64)->toBe(BookingRateLimits::ipHash('203.0.113.78'))
        ->and($pending->request->ip_hash)->not->toBe(hash('sha256', '203.0.113.77'));
});

it('leaves an old plain SHA-256 ip_hash untouched when the therapist accepts the request', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');
    $old = hash('sha256', '203.0.113.9');
    $request->forceFill(['ip_hash' => $old])->save();

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('startAccept', $request->id)
        ->set('acceptChoice', 'link_existing')
        ->call('confirmAccept');

    expect($request->refresh()->status->value)->toBe('accepted')
        ->and($request->ip_hash)->toBe($old);
});

it('keeps the booking pages and the manage page working with the key set', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);

    $this->get("/book/{$slug}")->assertOk();
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->get("/book/{$slug}/times?date=2026-11-04")->assertOk();
    $this->get('/booking/'.$created->plainToken)->assertOk();
});

it('lists the key, empty, in every env example that lists the booking secrets', function (): void {
    foreach (['.env.example', '.env.production.example', '.env.staging.example', 'env/.env.example'] as $file) {
        expect(file_get_contents(base_path($file)))->toMatch('/^BOOKING_IP_HASH_KEY=$/m');
    }
});
