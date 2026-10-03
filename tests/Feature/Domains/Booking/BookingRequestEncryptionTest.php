<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingRequest;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| Encrypted columns on booking_requests (T1 scope 6.5, spec 15.4.4)
|--------------------------------------------------------------------------
|
| Two things must hold for every encrypted field: it survives a write/read cycle
| unchanged, and the value actually on disk is not the plaintext. The second half
| is the one that catches a cast being dropped — without it a missing cast looks
| identical to a working one from the application's point of view.
|
*/

/** @return list<string> */
function encryptedBookingRequestFields(): array
{
    return ['phone_e164', 'full_name', 'dob', 'email'];
}

it('round trips every encrypted scalar field', function (): void {
    $values = [
        'phone_e164' => '+96170123456',
        'full_name' => 'Ahmad Al-Najdi',
        'dob' => '1989-06-05',
        'email' => 'ahmad@example.com',
    ];

    $request = BookingRequest::factory()->create($values);
    $fresh = $request->fresh();

    foreach (encryptedBookingRequestFields() as $field) {
        expect($fresh->{$field})->toBe($values[$field], "{$field} should round trip");
    }
});

it('stores ciphertext on disk for every encrypted scalar field', function (): void {
    $values = [
        'phone_e164' => '+96170999888',
        'full_name' => 'Layla Fakhoury',
        'dob' => '1995-02-11',
        'email' => 'layla@example.com',
    ];

    $request = BookingRequest::factory()->create($values);

    $raw = DB::table('booking_requests')->where('id', $request->id)->first();

    foreach (encryptedBookingRequestFields() as $field) {
        expect($raw->{$field})
            ->not->toBe($values[$field], "{$field} must not be stored as plaintext")
            ->and($raw->{$field})->not->toContain($values[$field]);
    }
});

it('round trips the intake payload as an array', function (): void {
    $intake = [
        'main_complaint' => 'Lower back pain',
        'pain_level' => 7,
        'medical_history' => 'No prior surgery',
        'allergies' => 'Penicillin',
        'medications' => 'Ibuprofen',
    ];

    $request = BookingRequest::factory()->create(['intake' => $intake]);

    expect($request->fresh()->intake)->toBe($intake);
});

it('stores the intake payload as ciphertext, not readable JSON', function (): void {
    $request = BookingRequest::factory()->create([
        'intake' => ['main_complaint' => 'Shoulder impingement'],
    ]);

    $raw = DB::table('booking_requests')->where('id', $request->id)->value('intake');

    expect($raw)
        ->not->toContain('Shoulder impingement')
        ->and($raw)->not->toContain('main_complaint');
});

it('keeps utm as plain JSON, since it holds no personal data', function (): void {
    $utm = ['source' => 'instagram', 'campaign' => 'spring'];

    $request = BookingRequest::factory()->create(['utm' => $utm]);

    expect($request->fresh()->utm)->toBe($utm)
        ->and(DB::table('booking_requests')->where('id', $request->id)->value('utm'))
        ->toContain('instagram');
});

it('allows the encrypted identity fields to be nulled by a purge', function (): void {
    // Spec 15.4.5: identity and intake are stripped 30 days after a final status,
    // and the row survives for stats and strikes.
    $request = BookingRequest::factory()->rejected()->withIntake()->create();

    $request->update([
        'full_name' => null,
        'dob' => null,
        'email' => null,
        'intake' => null,
        'purged_at' => now(),
    ]);

    $fresh = $request->fresh();

    expect($fresh->full_name)->toBeNull()
        ->and($fresh->dob)->toBeNull()
        ->and($fresh->email)->toBeNull()
        ->and($fresh->intake)->toBeNull()
        ->and($fresh->isPurged())->toBeTrue()
        // phone_hash survives the purge: strikes are keyed on it.
        ->and($fresh->phone_hash)->not->toBeNull();
});

it('finds a request by phone_hash without decrypting anything', function (): void {
    $hash = bin2hex(random_bytes(32));
    $request = BookingRequest::factory()->withPhoneHash($hash)->create();

    $found = BookingRequest::query()->where('phone_hash', $hash)->first();

    expect($found)->not->toBeNull()
        ->and($found->id)->toBe($request->id);
});
