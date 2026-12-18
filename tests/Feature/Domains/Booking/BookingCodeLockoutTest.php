<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Patients\Models\Patient;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
|--------------------------------------------------------------------------
| HUS-90: failed code attempts lock the returning path for the hour
|--------------------------------------------------------------------------
|
| Per phone across ALL therapists (5 an hour, keyed by the phone hash only) and per IP (30 an hour, from
| config). Locked means the right code is refused too, with the same lock answer, until the hour is over.
|
*/

/**
 * Two therapists open every day, the same patient account with a file at each. Returns [slugA, slugB, patientA, patientB].
 *
 * @return array{0: string, 1: string, 2: Patient, 3: Patient}
 */
function lockoutSetUp(): array
{
    [$a, , $slugA] = publicFlowSetUp();
    [$b, , [$locationB]] = availabilityScenario();
    availabilityHours($b, $locationB, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
    $fileA = createRequestPatient($a, '71 123 456');
    $fileB = Patient::factory()->create(['user_id' => $fileA->user_id, 'therapist_id' => $b->id]);
    $slugB = (string) BookingSettings::query()->where('therapist_id', $b->id)->value('slug');

    return [$slugA, $slugB, $fileA, $fileB];
}

it('locks the phone across therapists: five misses at A, then the right code at B is refused', function (): void {
    [$slugA, $slugB, , $fileB] = lockoutSetUp();
    $code = bookingCodeFor($fileB);
    publicFlowPickSlot($slugA, 'returning');
    publicFlowPickSlot($slugB, 'returning');

    for ($i = 1; $i <= 5; $i++) {
        publicFlowReturningDetails($slugA, 'WRONG'.$i)->assertRedirect(route('booking.public.details', ['slug' => $slugA]));
    }

    publicFlowReturningDetails($slugB, $code)
        ->assertRedirect(route('booking.public.details', ['slug' => $slugB]))
        ->assertSessionHas('booking_details', 'locked');
    expect(bookingProps($this->get("/book/{$slugB}/details"))['locked'])->toBeTrue();

    // The same lock holds at A.
    publicFlowReturningDetails($slugA, $code)->assertSessionHas('booking_details', 'locked');
});

it('clears the phone lock after the hour', function (): void {
    [$slugA, $slugB, , $fileB] = lockoutSetUp();
    $code = bookingCodeFor($fileB);
    publicFlowPickSlot($slugA, 'returning');
    publicFlowPickSlot($slugB, 'returning');

    for ($i = 1; $i <= 5; $i++) {
        publicFlowReturningDetails($slugA, 'WRONG'.$i);
    }
    publicFlowReturningDetails($slugB, $code)->assertSessionHas('booking_details', 'locked');

    $this->travel(61)->minutes();

    publicFlowReturningDetails($slugB, $code)->assertRedirect(route('booking.public.review', ['slug' => $slugB]));
});

it('locks the IP after 30 misses across phones, for any phone, and clears after the hour', function (): void {
    [$slugA, , $fileA] = lockoutSetUp();
    $code = bookingCodeFor($fileA);
    publicFlowPickSlot($slugA, 'returning');

    expect(config('booking.file_match_fails_per_ip_per_hour'))->toBe(30);

    for ($i = 0; $i < 30; $i++) {
        publicFlowReturningDetails($slugA, 'WRONG1', '71 50'.str_pad((string) $i, 4, '0', STR_PAD_LEFT));
    }

    // A phone that never missed is refused too: the IP is locked, with the lock answer.
    publicFlowReturningDetails($slugA, $code)
        ->assertRedirect(route('booking.public.details', ['slug' => $slugA]))
        ->assertSessionHas('booking_details', 'locked');
    expect(bookingProps($this->get("/book/{$slugA}/details"))['locked'])->toBeTrue();

    // Another IP is not affected.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77']);
    publicFlowReturningDetails($slugA, $code)->assertRedirect(route('booking.public.review', ['slug' => $slugA]));
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);

    $this->travel(61)->minutes();

    publicFlowReturningDetails($slugA, $code)->assertRedirect(route('booking.public.review', ['slug' => $slugA]));
});
