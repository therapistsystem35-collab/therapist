<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SPA document guard (F5, S2)
|--------------------------------------------------------------------------
|
| Source: .cursor/rules/theralink.mdc (SPA UI rules); from the shadcn migration plan (rules in 2.7, guards in Progress), deleted when done (git history).
| Originally 7-real-react-ui-plan.md (section 3.2), retired in 56bc5111 (see git history).
| S2 of docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md: the host
| documents are App\Core\Spa\SpaDocument over resources/js/documents/*.html.
|
| Each host document (admin, physio, patient, auth, booking, public) must
| return 200 with no fi- class on <body>, a data-portal attribute, no link
| to public/css/filament, and no stylesheet other than its own.
|
| The panel documents (admin, physio, patient) also name their portal and
| theme on <html>.
|
| No document renders a Blade view, every <script> carries the request's
| CSP nonce, no template placeholder is left, and the bootstrap JSON cannot
| break out of its <script> tag.
|
| Vite is faked, so the Vite tags are absent; a real <link rel="stylesheet">
| in a template still counts.
|
*/

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Support\Facades\View;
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

/**
 * Guest documents first: actingAs() sticks for the rest of the test, and a
 * signed-in user is redirected off /login. /book/{slug} still renders the Blade
 * booking flow (Track A), so the booking document is SpaController::booking().
 *
 * @return array<string, TestResponse>
 */
function spaDocumentResponses(): array
{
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

    return [
        'auth' => test()->get('/login'),
        'booking' => TestResponse::fromBaseResponse(app(SpaController::class)->booking()),
        'public' => test()->get('/errors/404'),
        'admin' => test()->actingAs($admin)->get('/admin-dashboard'),
        'physio' => test()->actingAs($therapist)->get('/physio-dashboard'),
        'patient' => test()->actingAs($patientUser)->get('/patient-dashboard'),
    ];
}

beforeEach(function (): void {
    $this->withoutVite();
});

test('spa host documents carry no filament document debt', function (): void {
    $problems = [];

    foreach (spaDocumentResponses() as $document => $response) {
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

test('spa host documents render no blade view', function (): void {
    $rendered = [];
    View::creator('*', function ($view) use (&$rendered): void {
        $rendered[] = $view->name();
    });

    foreach (spaDocumentResponses() as $document => $response) {
        expect($response->status())->toBe(200, "{$document} returned {$response->status()}");
    }

    expect($rendered)->toBe([]);
});

test('every script in a spa host document carries the request nonce', function (): void {
    $problems = [];

    foreach (spaDocumentResponses() as $document => $response) {
        $html = (string) $response->getContent();

        if (preg_match('/<meta name="csp-nonce" content="([^"]+)" id="theralink-csp-nonce">/', $html, $meta) !== 1) {
            $problems[] = "{$document} has no csp-nonce meta";

            continue;
        }

        preg_match_all('/<script\b[^>]*>/i', $html, $scripts);

        if (count($scripts[0]) < 2) {
            $problems[] = "{$document} is missing its bootstrap or boot script";
        }

        foreach ($scripts[0] as $tag) {
            if (! str_contains($tag, 'nonce="'.$meta[1].'"')) {
                $problems[] = "{$document}: {$tag}";
            }
        }
    }

    expect($problems)->toBe([]);
});

test('spa host documents leave no template placeholder', function (): void {
    foreach (spaDocumentResponses() as $document => $response) {
        expect((string) $response->getContent())->not->toContain('<!--app-', $document);
    }
});

test('the bootstrap json cannot break out of its script tag', function (): void {
    $payload = '</script><script>alert(1)</script><!--';

    $response = $this->withSession(['error' => $payload])->get('/login');

    $response->assertOk();

    expect((string) $response->getContent())->not->toContain('</script><script>alert(1)')
        ->and(spaDocumentBootstrap($response)['spa']['login']['error'])->toBe($payload);
});

test('the panel documents hand boot.ts their portal, theme and favicons', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id, 'panel_theme' => 'dark']);

    $response = $this->actingAs($therapist)->get('/physio-dashboard');

    $response->assertOk()->assertSee('data-theme="dark"', false);

    $document = spaDocumentBootstrap($response)['document'];

    expect($document['portal'])->toBe('physio')
        ->and($document['theme'])->toBe('dark')
        ->and($document['favicons']['light'])->toContain('black icon.png')
        ->and($document['favicons']['dark'])->toContain('white icon.png')
        ->and(spaDocumentBootstrap($response)['spa']['panel'])->toBe('physio');
});
