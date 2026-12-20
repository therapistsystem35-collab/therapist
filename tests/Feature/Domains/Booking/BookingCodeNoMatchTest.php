<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Patients\Models\Patient;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
|--------------------------------------------------------------------------
| HUS-90: one neutral no-match, whatever the reason
|--------------------------------------------------------------------------
|
| A wrong code, an unknown phone, an account that was never activated (has a file, no code) and an account
| with no file at this therapist all get the same redirect, the same flashed outcome and the same screen
| props. The "ask your therapist for an activation link" hint is part of that one message, in both languages.
|
*/

/** The details screen without what the patient typed (shown back on purpose). */
function noMatchPage(string $slug): string
{
    $screen = bookingScreen(test()->get("/book/{$slug}/details"));
    unset($screen['props']['phoneNational'], $screen['props']['old']);

    return (string) json_encode($screen, JSON_UNESCAPED_UNICODE);
}

it('answers a wrong code, an unknown phone, a non-activated account and an account with no file here with the same bytes', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    [$other] = availabilityScenario();
    $activated = createRequestPatient($therapist, '71 123 456');
    $code = bookingCodeFor($activated);
    $notActivated = createRequestPatient($therapist, '71 444 444', 'Nour', 'Aziz');
    $elsewhere = createRequestPatient($other, '71 555 555');
    $elsewhereCode = bookingCodeFor($elsewhere);

    expect($notActivated->user->fresh()->booking_code_hash)->toBeNull();

    $attempts = [
        'wrong code' => ['71 123 456', 'AAAA9999'],
        'unknown phone' => ['71 999 999', $code],
        'non-activated account' => ['71 444 444', $code],
        'no file at this therapist' => ['71 555 555', $elsewhereCode],
    ];

    $flashes = [];
    $locations = [];
    $pages = [];
    foreach ($attempts as $case => [$phone, $typed]) {
        publicFlowPickSlot($slug, 'returning');
        $response = publicFlowReturningDetails($slug, $typed, $phone);
        $response->assertRedirect(route('booking.public.details', ['slug' => $slug]))->assertSessionHasNoErrors();
        $locations[$case] = $response->headers->get('Location');
        $flashes[$case] = session('booking_details');
        $pages[$case] = noMatchPage($slug);
        expect($pages[$case])->toContain('"noMatch":true');
    }

    expect(array_unique($locations))->toHaveCount(1)
        ->and(array_values(array_unique($flashes)))->toBe(['no_match'])
        ->and(array_unique($pages))->toHaveCount(1)
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and($pages['non-activated account'])->not->toContain('Nour')->not->toContain('activat');
});

it('puts the activation link hint in the one no-match message, in English and Arabic', function (): void {
    foreach (['en' => 'activation link', 'ar' => 'رابط التفعيل'] as $locale => $hint) {
        expect(__('booking.details.no_match_next', [], $locale))->toContain($hint);
    }

    // The locked answer keeps its own second line and carries no hint of its own.
    expect(__('booking.details.locked', [], 'en'))->not->toBe(__('booking.details.no_match_next', [], 'en'));
});

it('does not tell a non-activated phone anything the others do not hear (no extra rate-limit or hint state)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    createRequestPatient($therapist, '71 444 444');
    $before = Patient::query()->count();

    publicFlowPickSlot($slug, 'returning');
    publicFlowReturningDetails($slug, 'AAAA9999', '71 444 444');

    expect(bookingProps($this->get("/book/{$slug}/details")))->toMatchArray(['returning' => true, 'noMatch' => true, 'locked' => false])
        ->and(Patient::query()->count())->toBe($before);
});
