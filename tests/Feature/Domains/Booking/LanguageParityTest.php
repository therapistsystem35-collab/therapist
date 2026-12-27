<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Mail\BookingCancelledByPatientMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingTokenService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/**
 * @return array<string, string> dotted key to value
 */
function flatLang(string $file, string $locale): array
{
    return Arr::dot(require base_path("lang/{$locale}/{$file}.php"));
}

/**
 * The React booking pages and their shell.
 *
 * @return list<string>
 */
function bookingReactSources(): array
{
    return [
        ...glob(resource_path('js/spa/pages/booking/{,screens/}*.tsx'), GLOB_BRACE),
        ...glob(resource_path('js/spa/shells/booking/*.tsx')),
        resource_path('js/spa/shells/BookingLayout.tsx'),
    ];
}

// ─── Parity ────────────────────────────────────────────────────────────────

it('has every English key in Arabic and nothing extra, for the pages and the emails', function (string $file): void {
    $en = flatLang($file, 'en');
    $ar = flatLang($file, 'ar');

    expect(array_values(array_diff(array_keys($en), array_keys($ar))))->toBe([])
        ->and(array_values(array_diff(array_keys($ar), array_keys($en))))->toBe([]);

    foreach ($ar as $key => $value) {
        expect(trim((string) $value))->not->toBe('', "empty Arabic text for {$key}");
    }
})->with(['booking', 'booking_mail', 'turnstile', 'booking_portal']);

it('keeps the placeholders identical between English and Arabic', function (string $file): void {
    $en = flatLang($file, 'en');
    $ar = flatLang($file, 'ar');
    $placeholders = fn (string $text): array => (function () use ($text): array {
        preg_match_all('/:[a-z_]+/', $text, $m);
        sort($m[0]);

        return $m[0];
    })();

    foreach ($en as $key => $value) {
        expect($placeholders((string) $ar[$key]))->toBe($placeholders((string) $value), "placeholders differ for {$key}");
    }
})->with(['booking', 'booking_mail', 'turnstile', 'booking_portal']);

it('uses only translation keys that exist in both languages on every booking screen', function (): void {
    $en = flatLang('booking', 'en');
    $ar = flatLang('booking', 'ar');
    $missing = [];

    foreach (bookingReactSources() as $file) {
        preg_match_all("/\\bt\\(['\"`]booking\\.([a-z0-9_.]+)(\\.?\\$\\{)?/", (string) file_get_contents($file), $found, PREG_SET_ORDER);

        foreach ($found as $match) {
            // A key built at run time (`booking.notice.${kind}_title`) is checked below against its real values.
            if (($match[2] ?? '') !== '' || str_ends_with($match[1], '_')) {
                continue;
            }

            if (! isset($en[$match[1]]) || ! isset($ar[$match[1]])) {
                $missing[] = basename($file).':'.$match[1];
            }
        }
    }

    expect($missing)->toBe([]);
});

it('has every translation key the screens build at run time, in both languages', function (): void {
    $en = flatLang('booking', 'en');
    $ar = flatLang('booking', 'ar');

    $keys = ['prefill.request', 'calendar.google', 'manage.calendar_title', 'manage.book_again', 'whatsapp_clinic', 'landing.next_available', 'landing.next_available_at', 'landing.when_today', 'landing.when_tomorrow', 'landing.when_day'];
    foreach (['closed', 'blocked', 'pending_limit', 'upcoming_limit', 'link_paused', 'rate_limited', 'rate_limited_slots'] as $kind) {
        $keys[] = "notice.{$kind}_title";
        $keys[] = "notice.{$kind}_lead";
    }
    foreach (['pending', 'confirmed', 'passed', 'completed', 'rejected', 'expired', 'voided', 'cancelled_by_patient', 'appointment_cancelled', 'clinic_cancelled', 'reassigned', 'closed'] as $state) {
        $keys[] = "manage.status_{$state}";
        $keys[] = "manage.lead_{$state}";
    }
    foreach (['request', 'appointment'] as $kind) {
        $keys[] = "manage.confirm_title_{$kind}";
        $keys[] = "manage.confirm_lead_{$kind}";
    }
    foreach (['morning', 'afternoon', 'evening'] as $part) {
        $keys[] = "time.{$part}";
    }

    foreach ($keys as $key) {
        expect(isset($en[$key]) && isset($ar[$key]) ? $key : "MISSING {$key}")->toBe($key);
    }
});

it('uses only translation keys that exist in both languages in the therapist booking email', function (): void {
    $en = flatLang('booking_mail', 'en');
    $ar = flatLang('booking_mail', 'ar');
    $source = (string) file_get_contents(resource_path('js/mail/BookingTherapistMail.tsx'));
    preg_match_all("/\\bt\\('booking_mail\\.([a-z0-9_.]+)'/", $source, $direct);

    expect($direct[1])->not->toBeEmpty();
    foreach ($direct[1] as $key) {
        expect($en)->toHaveKey($key)->and($ar)->toHaveKey($key);
    }

    // `booking_mail.${kind}.subject|line|button`, for every kind the Mailables send.
    foreach (['request', 'confirmed', 'cancelled'] as $kind) {
        foreach (['subject', 'line', 'button'] as $part) {
            expect($en)->toHaveKey("{$kind}.{$part}")->and($ar)->toHaveKey("{$kind}.{$part}");
        }
    }
});

// ─── Every public page in Arabic, right to left ────────────────────────────

it('serves every public booking page in Arabic, right to left, with the Arabic payload', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(otp: true);
    $patient = createRequestPatient($therapist, '71 123 456');
    $pages = [];
    // The document carries dir and lang, the payload its locale; the Arabic copy each screen draws, with no
    // raw key: resources/js/spa/lib/booking/copy.test.ts.
    $grab = function (string $name, $response) use (&$pages): void {
        $pages[$name] = ['html' => $response->getContent(), 'screen' => bookingScreen($response)];
    };

    $grab('landing', $this->get("/book/{$slug}?lang=ar"));
    // A new patient with codes on: details and code, then the same browser goes back as returning.
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '12:00']);
    $grab('details-new', $this->get("/book/{$slug}/details?lang=ar"));
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug, 'Rami Khoury', '71 999 999');
    $grab('code', $this->get("/book/{$slug}/code?lang=ar"));

    $this->post("/book/{$slug}/type", ['patient_type' => 'returning']);
    $grab('time', $this->get("/book/{$slug}/time?lang=ar"));
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $grab('details-returning', $this->get("/book/{$slug}/details?lang=ar"));
    publicFlowReturningDetails($slug, '000', '71 123 456');
    $grab('details-no-match', $this->get("/book/{$slug}/details?lang=ar"));
    // v1.8: the returning patient proves the phone with a code before the review.
    publicFlowReturningVerified($slug, (string) bookingCodeFor($patient), '71 123 456');
    $grab('review', $this->get("/book/{$slug}/review?lang=ar"));
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
    $grab('done', $this->get("/book/{$slug}/done?lang=ar"));
    $grab('inactive', $this->get('/book/never-existed?lang=ar'));
    $token = app(BookingTokenService::class)->forRequest(BookingRequest::query()->firstOrFail()->uuid);
    $grab('manage', $this->get("/booking/{$token}?lang=ar"));
    $grab('manage-confirm', $this->get("/booking/{$token}/cancel/appointment?lang=ar"));
    BookingSettings::query()->update(['enabled' => false]);
    $grab('closed', $this->get("/book/{$slug}?lang=ar"));

    foreach ($pages as $name => ['html' => $html, 'screen' => $screen]) {
        expect([$name => str_contains($html, 'dir="rtl"') && str_contains($html, 'lang="ar"')])->toBe([$name => true])
            ->and([$name => [$screen['locale'], $screen['dir']]])->toBe([$name => ['ar', 'rtl']])
            ->and([$name => preg_match('/booking\.[a-z_]+\.[a-z_]+/', (string) json_encode($screen)) === 1])->toBe([$name => false]);
    }

    expect(count($pages))->toBe(12)
        ->and($pages['details-no-match']['screen']['props']['noMatch'])->toBeTrue();
});

it('uses logical Tailwind utilities so right to left needs no second stylesheet', function (): void {
    $physical = '/(?<![\w:-])(?:-?(?:m|p)[lr]-|-?(?:left|right)-|text-(?:left|right)\b|float-(?:left|right)|clear-(?:left|right)|border-[lr](?:-|\b)|rounded-[lr](?:-|\b)|rounded-t[lr]-|rounded-b[lr]-|scroll-[mp][lr]-|space-x-|divide-x)/';

    foreach (bookingReactSources() as $file) {
        preg_match_all('/className=["\'`{]+([^"\'`]*)/', (string) file_get_contents($file), $matches);

        foreach ($matches[1] as $classes) {
            expect([basename($file) => preg_match($physical, $classes) === 1 ? $classes : ''])->toBe([basename($file) => '']);
        }
    }
});

it('switches language by link and remembers it in the cookie across pages', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}?lang=ar")->assertCookie('tl_locale', 'ar');
    $this->withCookie('tl_locale', 'ar')->get("/book/{$slug}")->assertSee('dir="rtl"', false);
    $this->withCookie('tl_locale', 'en')->get("/book/{$slug}")->assertSee('dir="ltr"', false);
});

it('sends the therapist emails in Arabic when the locale is Arabic and keeps phone numbers left to right', function (): void {
    $mail = new BookingCancelledByPatientMail('د. حداد', 'أحمد', 'Wed, Nov 4', '10:00 AM', 45, 'عيادة', true, 'https://x.example', 'ar');

    $mail->render();
    $call = collect(app(IRenderer::class)->rendered())->last();

    // The Arabic HTML itself: tests/Feature/Mail/MailRendererContractTest.php (booking-cancelled-by-patient.ar).
    expect($call['template'])->toBe('booking-therapist')
        ->and($call['locale'])->toBe('ar')
        ->and(FakeRenderer::payload($call['template'], $call['props'], $call['locale']))->toContain('"dir":"rtl"')
        ->and($mail->envelope()->subject)->toContain('ألغى أحمد الموعد');
});
