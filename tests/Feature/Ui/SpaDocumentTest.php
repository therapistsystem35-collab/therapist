<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SPA document guard (F5)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (rules in 2.7, guards in Progress), deleted when done (git history).
| Originally 7-real-react-ui-plan.md (section 3.2), retired in 56bc5111 (see git history).
|
| Each host document (admin, physio, patient, auth, booking, public) must
| return 200 with no fi- class on <body>, a data-portal attribute, no link
| to public/css/filament, and no stylesheet other than its own.
|
| The panel documents (admin, physio, patient) also name their portal and
| theme on <html>.
|
| Vite is faked, so @vite tags are absent; a real <link rel="stylesheet">
| in the Blade still counts.
|
*/

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Testing\TestResponse;

/**
 * Stylesheet hrefs that belong to this document. Anything else is foreign.
 * A path under css/filament is counted on its own and is never allowed.
 *
 * @return list<string>
 */
function spaDocumentOwnStylesheets(string $document): array
{
    return match ($document) {
        'admin' => ['styles/admin.css'],
        'physio' => ['styles/physio.css'],
        'patient' => ['styles/patient.css'],
        'auth' => ['styles/auth.css'],
        'booking' => ['styles/booking.css'],
        'public' => ['styles/public.css'],
        default => [],
    };
}

/**
 * @return array{fi_body: int, missing_portal: int, filament_links: int, foreign_stylesheets: int}
 */
function spaDocumentMetrics(string $html, string $document): array
{
    $fiBody = 0;
    if (preg_match('/<body\b([^>]*)>/i', $html, $body) === 1) {
        $found = preg_match_all('/\bfi-[A-Za-z0-9_-]+/', $body[1]);
        $fiBody = $found === false ? 0 : $found;
    }

    $filament = 0;
    $foreign = 0;
    $own = spaDocumentOwnStylesheets($document);

    if (preg_match_all('/<link\b[^>]*>/i', $html, $links) !== false) {
        foreach ($links[0] as $tag) {
            if (preg_match('/\brel\s*=\s*["\']stylesheet["\']/i', $tag) !== 1) {
                continue;
            }

            if (preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $href) !== 1) {
                $foreign++;

                continue;
            }

            $url = $href[1];
            if (str_contains($url, 'css/filament')) {
                $filament++;

                continue;
            }

            $allowed = false;
            foreach ($own as $needle) {
                if (str_contains($url, $needle)) {
                    $allowed = true;
                    break;
                }
            }

            if (! $allowed) {
                $foreign++;
            }
        }
    }

    return [
        'fi_body' => $fiBody,
        'missing_portal' => preg_match('/\bdata-portal\s*=/', $html) === 1 ? 0 : 1,
        'filament_links' => $filament,
        'foreign_stylesheets' => $foreign,
    ];
}

beforeEach(function (): void {
    $this->withoutVite();
});

test('spa host documents carry no filament document debt', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    // Guest documents first. actingAs() sticks for the rest of the test, and a
    // signed-in user is redirected off /login.
    // /book/{slug} still renders the Blade booking flow. The SPA booking
    // document is the host SpaController::booking() returns (spa-booking).
    $responses = [
        'auth' => $this->get('/login'),
        'booking' => TestResponse::fromBaseResponse(response(app(SpaController::class)->booking()->render())),
        'public' => $this->get('/errors/404'),
        'admin' => $this->actingAs($admin)->get('/admin-dashboard'),
        'physio' => $this->actingAs($therapist)->get('/physio-dashboard'),
        'patient' => $this->actingAs($patientUser)->get('/patient-dashboard'),
    ];

    $problems = [];

    foreach ($responses as $document => $response) {
        if ($response->status() !== 200) {
            $exception = $response->exceptions->first();
            $detail = $exception instanceof \Throwable ? $exception::class.': '.$exception->getMessage() : '';
            $problems[] = trim("{$document} returned {$response->status()} {$detail}");

            continue;
        }

        foreach (spaDocumentMetrics((string) $response->getContent(), $document) as $metric => $actual) {
            if ($actual > 0) {
                $problems[] = "{$document} {$metric} is {$actual}";
            }
        }

        if (in_array($document, ['admin', 'physio', 'patient'], true)) {
            $tag = [];
            preg_match('/<html\b([^>]*)>/i', (string) $response->getContent(), $tag);
            $attributes = $tag[1] ?? '';

            if (preg_match('/\bdata-portal\s*=\s*"'.preg_quote($document, '/').'"/', $attributes) !== 1) {
                $problems[] = "{$document} html is missing data-portal=\"{$document}\"";
            }

            $theme = $document === 'admin' ? 'light' : 'colored';
            if (preg_match('/\bdata-theme\s*=\s*"'.preg_quote($theme, '/').'"/', $attributes) !== 1) {
                $problems[] = "{$document} html is missing data-theme=\"{$theme}\"";
            }
        }
    }

    expect($problems)->toBe([]);
});
