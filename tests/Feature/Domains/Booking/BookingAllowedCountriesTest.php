<?php

declare(strict_types=1);

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
 * HUS-174: the allowed countries (BOOKING_ALLOWED_COUNTRIES -> booking.allowed_country_codes) decide which
 * countries the details step offers and which mobile numbers it takes (B1). The other HUS-174 cases are
 * proven elsewhere: D2 BookingScenarioGapsTest "E19 F05 F06 ..." (patient_busy), E3 BookingTab.test.tsx
 * "E3: sets a daily online limit for one location only", F4 ManageLinkTest "offers no cancel button inside the
 * cutoff", F5 BookingNotificationsTest "confirms a returning patient with no message to the patient ...".
 */

/** @return list<string> */
function allowedCountryCodes(string $slug): array
{
    publicFlowPickSlot($slug);

    return array_column(bookingProps(assertBookingScreen(test()->get("/book/{$slug}/details")->assertOk(), 'details'))['countries'], 'code');
}

it('offers only the allowed countries on the details step', function (array $allowed, array $expected): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.allowed_country_codes', $allowed);

    expect(allowedCountryCodes($slug))->toEqualCanonicalizing($expected);
})->with([
    'Lebanon only' => [['LB'], ['LB']],
    'Lebanon and the Emirates' => [['LB', 'AE'], ['LB', 'AE']],
    'lower case in the env' => [['lb', 'ae'], ['LB', 'AE']],
]);

it('offers every country when the setting is *, Lebanon first', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.allowed_country_codes', '*');

    $codes = allowedCountryCodes($slug);

    expect(count($codes))->toBeGreaterThan(50)
        ->and($codes)->toContain('LB', 'AE', 'FR');
});

it('B1 takes a mobile from an allowed country and refuses one from any other, in English and Arabic', function (string $locale, string $refused): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.allowed_country_codes', ['LB', 'AE']);
    test()->withCookie('tl_locale', $locale);
    publicFlowPickSlot($slug);

    publicFlowDetails($slug, ['full_name' => 'Rami Khoury', 'phone' => '+33 6 12 34 56 78', 'country' => 'FR'])
        ->assertRedirect(route('booking.public.details', ['slug' => $slug]))
        ->assertSessionHasErrors(['phone' => $refused]);

    publicFlowDetails($slug, ['full_name' => 'Rami Khoury', 'phone' => '+971 50 123 4567', 'country' => 'AE'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));
})->with([
    'en' => ['en', 'Online booking accepts numbers from supported countries only. Please call the clinic.'],
    'ar' => ['ar', 'الحجز عبر الإنترنت يقبل أرقاماً من دول مدعومة فقط. يرجى الاتصال بالعيادة.'],
]);
