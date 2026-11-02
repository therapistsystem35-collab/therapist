<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SPA document guard (Stage 0, report mode)
|--------------------------------------------------------------------------
|
| Source: docs/[09] Sweid/react-conversion/7-real-react-ui-plan.md (section 3.2)
|
| Each host document (admin, physio, patient, auth, booking, public) must
| return 200. Report mode records today's fi- classes on <body>, a missing
| data-portal attribute, a link to public/css/filament, and a stylesheet
| that is not that document's own. A metric fails only when it rises above
| its ceiling. Stage 3.8 sets the body ceilings to 0. Stage 9 sets every
| ceiling to 0.
|
| Stage 1 puts data-portal and data-theme on the panel <html>. Those three
| documents must name their portal. Auth, booking, and public stay on their
| own host views.
|
| Ceilings recorded 2026-11-01, with panel data-portal updated in Stage 1.
| Stage 3.8 sets every panel fi_body ceiling to 0: <body> has no fi- class.
| The classes live on an inner wrapper until Stage 9.
| Vite is faked, so @vite tags are absent; a real <link rel="stylesheet">
| in the Blade still counts.
|
*/

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Testing\TestResponse;

const SPA_DOCUMENT_REPORT_MODE = true;

/**
 * @return array<string, array{fi_body: int, missing_portal: int, filament_links: int, foreign_stylesheets: int}>
 */
function spaDocumentCeilings(): array
{
    $panel = [
        'fi_body' => 0,
        'missing_portal' => 0,
        'filament_links' => 0,
        'foreign_stylesheets' => 0,
    ];

    $plain = [
        'fi_body' => 0,
        'missing_portal' => 1,
        'filament_links' => 0,
        'foreign_stylesheets' => 0,
    ];

    return [
        'admin' => $panel,
        'physio' => $panel,
        'patient' => $panel,
        'auth' => $plain,
        'booking' => $plain,
        'public' => $plain,
    ];
}

/**
 * Stylesheet hrefs that belong to this document. Anything else is foreign.
 * A path under css/filament is counted on its own and is never allowed.
 *
 * @return list<string>
 */
function spaDocumentOwnStylesheets(string $document): array
{
    return match ($document) {
        'admin' => ['styles/base/admin.css', 'styles/admin.css'],
        'physio' => ['styles/base/physio.css', 'styles/physio.css'],
        'patient' => ['styles/base/patient.css', 'styles/patient.css'],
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

test('spa host documents do not pick up more filament document debt', function (): void {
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

        $actual = spaDocumentMetrics((string) $response->getContent(), $document);
        $ceiling = SPA_DOCUMENT_REPORT_MODE
            ? spaDocumentCeilings()[$document]
            : ['fi_body' => 0, 'missing_portal' => 0, 'filament_links' => 0, 'foreign_stylesheets' => 0];

        foreach ($ceiling as $metric => $limit) {
            if ($actual[$metric] > $limit) {
                $problems[] = "{$document} {$metric} is {$actual[$metric]}, ceiling {$limit}";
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
