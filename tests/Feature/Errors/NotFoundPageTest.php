<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Http\Resources\Site\Marketing\MarketingSeo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| The role-aware 404 (production's spine puzzle page)
|--------------------------------------------------------------------------
|
| Unknown URLs reach the fallback route in routes/web.php (the web group minus the middleware that
| would redirect or write), and errors.404 gets its props from App\Core\ErrorPages\NotFoundPageContext.
| The default run checks the props on the FakeRenderer; the `renderer` group at the end checks the
| markup the Node renderer returns.
|
*/

beforeEach(function (): void {
    $this->withoutVite();
});

function notFoundRenderer(): FakeRenderer
{
    /** @var FakeRenderer */
    return app(IRenderer::class);
}

/** A Physical Therapist on the basic plan whose subscription ends at $endsAt (default: in 30 days). */
function notFoundTherapist(?Carbon $endsAt = null): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => $endsAt ?? now()->addDays(30),
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
        'is_free_trial' => false,
    ]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    return $user->fresh(['therapistProfile']);
}

function expectNotFoundProps(bool $isGuest, string $homeUrl): void
{
    notFoundRenderer()->assertRendered('errors.404', fn (array $props): bool => $props['code'] === '404'
        && $props['isGuest'] === $isGuest
        && $props['homeUrl'] === $homeUrl
        && $props['stretchSeconds'] === 20
        && $props['icons'] === MarketingSeo::icons()
        && $props['game'] === ['displacedCount' => 6, 'snapDistance' => 9, 'keyStep' => 4, 'idleHintSeconds' => 4], 'page');
}

describe('guests', function (): void {
    it('shows the guest 404 with the site root as home when the path has no locale segment', function (): void {
        $this->get('/this-does-not-exist')->assertNotFound();

        expectNotFoundProps(true, url('/'));
    });

    it('links a guest to the matching locale home for an en or ar first segment', function (string $locale): void {
        $this->get("/{$locale}/xyz")->assertNotFound();

        expectNotFoundProps(true, route('public.home', ['locale' => $locale]));
    })->with(['en', 'ar']);

    it('links a guest to the site root for any other first segment', function (string $path): void {
        $this->get($path)->assertNotFound();

        expectNotFoundProps(true, url('/'));
    })->with(['fr' => '/fr/xyz', 'prefix of a locale' => '/english/home', 'panel-like' => '/physio-dashboardx/apointments']);

    it('passes the game and stretch settings from config', function (): void {
        config([
            'not_found_page.stretch_seconds' => 30,
            'not_found_page.game_displaced_count' => 3,
            'not_found_page.game_snap_distance' => 5,
            'not_found_page.game_key_step' => 2,
            'not_found_page.game_idle_hint_seconds' => 7,
        ]);

        $this->get('/nope')->assertNotFound();

        notFoundRenderer()->assertRendered('errors.404', fn (array $props): bool => $props['stretchSeconds'] === 30
            && $props['game'] === ['displacedCount' => 3, 'snapDistance' => 5, 'keyStep' => 2, 'idleHintSeconds' => 7], 'page');
    });

    it('clamps the stretch length to 5-120 seconds', function (): void {
        config(['not_found_page.stretch_seconds' => 900]);

        $this->get('/nope')->assertNotFound();

        notFoundRenderer()->assertRendered('errors.404', fn (array $props): bool => $props['stretchSeconds'] === 120, 'page');
    });

    it('never carries the requested address in the props', function (): void {
        $this->get('/'.rawurlencode('<b>bold-xyz</b>'))->assertNotFound();

        notFoundRenderer()->assertRendered('errors.404', fn (array $props): bool => ! str_contains((string) json_encode($props), 'bold-xyz'), 'page');
    });
});

describe('signed-in users', function (): void {
    it('links each role to its own dashboard and keeps status 404', function (string $role, string $dashboard): void {
        $user = match ($role) {
            'admin' => User::factory()->admin()->create(),
            'physio' => notFoundTherapist(),
            'patient' => User::factory()->patient()->create(),
        };

        $this->actingAs($user)->get('/this-does-not-exist')->assertNotFound();

        expectNotFoundProps(false, url($dashboard));
    })->with([
        'admin' => ['admin', '/admin-dashboard'],
        'physio therapist' => ['physio', '/physio-dashboard'],
        'patient' => ['patient', '/patient-dashboard'],
    ]);

    it('gives a locked-out therapist a 404, not a redirect, linking to the subscription page', function (): void {
        $user = notFoundTherapist(now()->subDays(30));

        $this->actingAs($user)->get('/this-does-not-exist')->assertNotFound();

        expectNotFoundProps(false, url('/physio-dashboard/subscription'));
    });

    it('shows a trashed user the guest version', function (): void {
        $user = User::factory()->admin()->create();
        $user->delete();

        $this->actingAs($user)->get('/this-does-not-exist')->assertNotFound();

        expectNotFoundProps(true, url('/'));
    });

    it('shows an inactive user the guest version', function (): void {
        $user = User::factory()->admin()->create(['is_active' => false]);

        $this->actingAs($user)->get('/this-does-not-exist')->assertNotFound();

        expectNotFoundProps(true, url('/'));
    });

    it('does not record last seen or activity on a 404', function (): void {
        $user = notFoundTherapist();
        $user->forceFill(['last_seen_at' => null])->saveQuietly();
        $daily = DB::table('user_daily_activity')->count();
        $hours = DB::table('user_activity_hours')->count();

        $this->actingAs($user)->get('/this-does-not-exist')->assertNotFound();

        expect($user->fresh()->last_seen_at)->toBeNull()
            ->and(DB::table('user_daily_activity')->count())->toBe($daily)
            ->and(DB::table('user_activity_hours')->count())->toBe($hours);
    });
});

describe('other verbs', function (): void {
    it('answers an unknown POST with the guest 404, not 405 or 419', function (): void {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/this-does-not-exist', ['a' => 'b'])
            ->assertNotFound();

        expectNotFoundProps(true, url('/'));
    });

    it('answers unknown PUT, PATCH, DELETE and OPTIONS with 404', function (string $method): void {
        $this->call($method, '/this-does-not-exist')->assertNotFound();
    })->with(['PUT', 'PATCH', 'DELETE', 'OPTIONS']);

    it('still answers 405 for a known path with the wrong verb', function (): void {
        $this->get('/csp-violation-report')->assertMethodNotAllowed();
        $this->post('/csrf-token')->assertMethodNotAllowed();
    });

    it('answers OPTIONS on a known path with 200 and an Allow header', function (): void {
        $this->call('OPTIONS', '/csp-violation-report')->assertOk()->assertHeader('Allow');
    });
});

describe('real markup', function (): void {
    beforeEach(function (): void {
        if ((string) config('renderer.token') === '') {
            $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
        }

        config(['renderer.fake' => false]);
        app()->forgetInstance(IRenderer::class);
        Cache::flush();
    });

    // The locale comes from the tl_locale cookie, not the URL (as in production): /ar/nope without the cookie is `lang="en"`.
    it('renders the spine puzzle page in English with no dir, in either locale', function (string $path, string $lang): void {
        $response = $this->withCookie('tl_locale', $lang)->get($path)->assertNotFound();
        $html = html_entity_decode((string) $response->getContent(), ENT_QUOTES);

        expect($html)
            ->toContain('<html lang="'.$lang.'" data-portal="site">')
            ->toContain('<body class="nf-body">')
            ->toContain('<title>404 - Page Not Found | '.config('app.name').'</title>')
            ->toContain('<meta name="robots" content="noindex">')
            ->toContain('viewport-fit=cover')
            ->toContain('This page pulled a muscle.')
            ->toContain("The page you are looking for does not exist or has moved. Let's get you back on track.")
            ->toContain('>Back to home</a>')
            ->toContain('Images/Logo-dashboards.svg')
            ->toContain('Try a 20 second neck stretch')
            ->toContain('Rotate and drag the <span data-nf-game-count="">6</span> loose bones back into place.')
            ->toContain('Shuffle again')
            ->toContain('role="img" aria-labelledby="nf-spine-title"')
            ->not->toContain(' dir=')
            ->not->toContain('Go back')
            ->and(substr_count($html, 'data-nf-vertebra=""'))->toBe(20)
            ->and($html)->not->toContain('is-displaced')
            ->and($html)->toMatch('/<div class="nf-game" data-nf-game-panel="" hidden="">/')
            ->and($html)->toMatch('/<div class="nf-stretch" data-nf-stretch="" data-stretch-seconds="20" hidden="">/');

        foreach (['Tilt right', 'Tilt left', 'Chin to chest', 'Neck roll'] as $step) {
            expect($html)->toContain('>'.$step.'</li>');
        }
    })->with([
        'english' => ['/nope', 'en'],
        'english url' => ['/en/nope', 'en'],
        'arabic, English copy' => ['/ar/nope', 'ar'],
    ]);

    it('puts the text and buttons before the game and the stretch', function (): void {
        $html = (string) $this->get('/nope')->assertNotFound()->getContent();

        $title = strpos($html, 'data-nf-title');
        $home = strpos($html, 'data-nf-home');
        $game = strpos($html, 'data-nf-spine-art');
        $stretch = strpos($html, 'data-nf-stretch-toggle');

        expect($title)->toBeLessThan($home)
            ->and($home)->toBeLessThan($game)
            ->and($game)->toBeLessThan($stretch)
            ->and(strpos($html, 'class="nf-logo"'))->toBeLessThan($title);
    });

    it('shows a signed-in user the dashboard link and the hidden Go back button', function (): void {
        $html = (string) $this->actingAs(User::factory()->admin()->create())->get('/nope')->assertNotFound()->getContent();

        expect($html)
            ->toContain('href="'.url('/admin-dashboard').'"')
            ->toContain('>Back to dashboard</a>')
            ->toMatch('/<button[^>]*data-nf-back=""[^>]*hidden=""[^>]*>Go back<\/button>/')
            ->not->toContain('>Back to home</a>');
    });
})->group('renderer');
