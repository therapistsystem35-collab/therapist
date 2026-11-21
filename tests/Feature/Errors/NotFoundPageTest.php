<?php

declare(strict_types=1);

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * The role-aware 404: unknown URLs reach the GET fallback route (web group minus the middleware
 * that would redirect, 503 or write), and errors.404 reads a precomputed NotFoundPageContext.
 */

const NOT_FOUND_GUEST_BUTTON = '>Back to home</a>';
const NOT_FOUND_USER_BUTTON = '>Back to dashboard</a>';

/** A Physical Therapist on the basic plan whose subscription ends at $endsAt (default: in 30 days). */
function notFoundTherapist(?\Illuminate\Support\Carbon $endsAt = null): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => $endsAt ?? now()->addDays(30),
    ]);

    $planRow = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
        'is_free_trial' => false,
    ]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $planRow->id]);

    return $user->fresh(['therapistProfile']);
}

function notFoundMaintenance(bool $enabled): void
{
    $setting = AdminSetting::query()->find(1) ?? tap(new AdminSetting, function (AdminSetting $row): void {
        $row->id = 1;
        $row->fill(AdminSettingDefaults::defaults());
    });

    $setting->maintenance_mode = $enabled;
    $setting->save();

    app(IMaintenanceModeRepository::class)->forget();
}

/**
 * Every URL-like attribute value (href, src, action, data-*) that is not a static asset.
 *
 * @return list<string>
 */
function notFoundPageLinks(string $html): array
{
    preg_match_all('/\s(?:href|src|action|data-[\w-]+)="([^"]*)"/i', $html, $matches);

    return array_values(array_filter(
        array_map(static fn (string $value): string => html_entity_decode($value), $matches[1]),
        static fn (string $value): bool => preg_match('#^(?:https?:)?/#i', $value) === 1
            && preg_match('#\.(?:css|js|svg|png|ico)(?:\?[^"]*)?$#i', $value) !== 1,
    ));
}

/** How often each panel prefix appears anywhere in the page. */
function notFoundPanelMentions(string $html): array
{
    return collect(['/admin-dashboard', '/physio-dashboard', '/patient-dashboard'])
        ->mapWithKeys(static fn (string $prefix): array => [$prefix => substr_count($html, $prefix)])
        ->all();
}

function expectGuestNotFound(string $html, ?string $home = null): void
{
    $home ??= url('/');

    expect($html)
        ->toContain('This page pulled a muscle.')
        ->toContain('href="'.$home.'"')
        ->toContain(NOT_FOUND_GUEST_BUTTON)
        ->not->toContain('Go to Login')
        ->not->toContain(NOT_FOUND_USER_BUTTON)
        ->not->toContain('Go back')
        ->and(notFoundPageLinks($html))->toBe([$home])
        ->and(notFoundPanelMentions($html))->each->toBe(0);
}

describe('guests', function (): void {
    it('shows the guest 404 with a home button and no other page links', function (): void {
        $html = $this->get('/this-does-not-exist')
            ->assertNotFound()
            ->getContent();

        expectGuestNotFound($html);
        expect($html)
            ->toContain('css/errors-404.css')
            ->toContain('js/errors-404.js')
            ->toContain('Images/Logo-dashboards.svg')
            ->toContain('alt="TheraLink"')
            ->toContain('Try a 20 second neck stretch')
            ->toContain('data-stretch-seconds="20"')
            ->toContain('data-displaced-count="6"')
            ->toContain('role="img" aria-labelledby="nf-spine-title"');
    });

    it('puts the text and buttons before the game and the stretch in reading order', function (): void {
        $html = $this->get('/nope')->assertNotFound()->getContent();

        $title = strpos($html, 'data-nf-title');
        $home = strpos($html, 'data-nf-home');
        $game = strpos($html, 'data-nf-spine-art');
        $stretch = strpos($html, 'data-nf-stretch-toggle');

        expect($title)->toBeLessThan($home)
            ->and($home)->toBeLessThan($game)
            ->and($game)->toBeLessThan($stretch)
            ->and(strpos($html, 'class="nf-logo"'))->toBeLessThan($title);
    });

    it('shows short puzzle help, the turn cue and the keyboard hint as the bone description', function (): void {
        $response = $this->get('/nope')->assertNotFound();

        $response->assertSeeText('Rotate and drag the 6 loose bones back into place.')
            ->assertSeeText('Tap a bone to turn it. It only fits upright, in its own gap.')
            ->assertSee('<p class="nf-game__keys" id="nf-game-keys">Keys: R or Space turns, arrows move (Shift for bigger steps), Enter drops, Esc returns it to the tray.</p>', false)
            ->assertDontSee('nf-game-help', false)
            ->assertDontSee('back into line', false);
    });

    it('links a guest only to the home page, even for an unknown address inside a panel', function (): void {
        $html = $this->get('/physio-dashboard/apointments')->assertNotFound()->getContent();

        expectGuestNotFound($html);
    });

    it('links a guest to the matching locale home for a locale-prefixed address', function (): void {
        foreach (['en', 'ar'] as $locale) {
            $html = $this->get("/{$locale}/xyz")->assertNotFound()->getContent();

            expectGuestNotFound($html, route('public.home', ['locale' => $locale]));
        }
    });

    it('passes the game settings from config to the script', function (): void {
        config([
            'not_found_page.game_displaced_count' => 3,
            'not_found_page.game_snap_distance' => 5,
            'not_found_page.game_key_step' => 2,
            'not_found_page.game_idle_hint_seconds' => 7,
        ]);

        $this->get('/nope')
            ->assertNotFound()
            ->assertSee('data-displaced-count="3"', false)
            ->assertSee('data-snap-distance="5"', false)
            ->assertSee('data-key-step="2"', false)
            ->assertSee('data-idle-hint-seconds="7"', false)
            ->assertDontSee('data-min-offset', false)
            ->assertDontSee('data-release-snap-distance', false)
            ->assertSeeText('Rotate and drag the 3 loose bones back into place.');
    });

    it('renders the spine aligned and not interactive before the script runs', function (): void {
        $html = $this->get('/nope')->assertNotFound()->getContent();

        expect(substr_count($html, 'data-nf-vertebra '))->toBe(20)
            ->and($html)
            ->not->toContain('is-displaced')
            ->not->toMatch('/<g class="nf-vertebra[^"]*"[^>]*(?:tabindex|role|style)=/')
            ->toMatch('/<div class="nf-game" data-nf-game-panel hidden>/')
            ->toMatch('/<button[^>]*data-nf-game-reset hidden>Shuffle again<\/button>/');
    });

    it('builds the stretch toggle label from config', function (): void {
        config(['not_found_page.stretch_seconds' => 30]);

        $html = $this->get('/nope')
            ->assertNotFound()
            ->assertSee('data-stretch-seconds="30"', false)
            ->getContent();

        expect($html)
            ->toMatch('/<button[^>]*data-nf-stretch-toggle[^>]*aria-expanded="false"[^>]*>.*?<span data-nf-stretch-label>Try a 30 second neck stretch<\/span>\s*<\/button>/s');
    });

    it('renders the stretch steps as a compact row with one toggle and no separate Stop button', function (): void {
        $html = $this->get('/nope')->assertNotFound()->getContent();

        foreach (['tilt-right' => 'Tilt right', 'tilt-left' => 'Tilt left', 'chin' => 'Chin to chest', 'roll' => 'Neck roll'] as $key => $name) {
            expect($html)->toMatch('/<li class="nf-steps__item" data-nf-step="'.$key.'" data-nf-step-text="[^"]+">'.$name.'<\/li>/');
        }

        expect($html)
            ->not->toContain('data-nf-stop')
            ->not->toContain('nf-steps__text')
            ->toMatch('/<button[^>]*data-nf-restart hidden>Start again<\/button>/');
    });

    it('loads the script with the CSP nonce and no inline handlers', function (): void {
        $html = $this->get('/nope')->assertNotFound()->getContent();

        expect($html)
            ->toMatch('/<script defer src="[^"]*js\/errors-404\.js\?v=\d+" nonce="[^"]+"><\/script>/')
            ->not->toMatch('/\son[a-z]+\s*=/i')
            ->not->toMatch('/<script(?![^>]*\bsrc=)[^>]*>/');
    });

    it('never shows the requested address in any form', function (string $path): void {
        $html = $this->get($path)->assertNotFound()->getContent();
        $decoded = rawurldecode($path);
        $segment = ltrim($decoded, '/');

        expect($html)
            ->not->toContain('Requested address')
            ->not->toContain($decoded)
            ->not->toContain(e($decoded))
            ->not->toContain(rawurlencode($segment))
            ->not->toContain(urlencode($segment))
            ->not->toContain(e($segment))
            ->not->toContain($segment);
    })->with([
        'bold tag' => '/'.rawurlencode('<b>bold-xyz</b>'),
        'script tag' => '/'.rawurlencode('<script>alert(1)</script>'),
        'panel near miss' => '/admin-dashboard/leadsa',
        'long path' => '/'.str_repeat('q', 300),
    ]);
});

describe('signed-in users', function (): void {
    it('links each role to its own dashboard and keeps status 404', function (string $role, string $dashboard): void {
        $user = match ($role) {
            'admin' => User::factory()->admin()->create(),
            'physio' => notFoundTherapist(),
            'patient' => User::factory()->patient()->create(),
        };

        $html = $this->actingAs($user)
            ->get('/this-does-not-exist')
            ->assertNotFound()
            ->getContent();

        expect($html)
            ->toContain('href="'.url($dashboard).'"')
            ->toContain(NOT_FOUND_USER_BUTTON)
            ->toContain('Go back')
            ->not->toContain(NOT_FOUND_GUEST_BUTTON);
    })->with([
        'admin' => ['admin', '/admin-dashboard'],
        'physio therapist' => ['physio', '/physio-dashboard'],
        'patient' => ['patient', '/patient-dashboard'],
    ]);

    it('links each role to its own home and to no other panel page, even from a near-miss panel URL', function (string $role, string $home, string $nearMiss): void {
        $user = match ($role) {
            'admin' => User::factory()->admin()->create(),
            'physio' => notFoundTherapist(),
            'patient' => User::factory()->patient()->create(),
        };

        $html = $this->actingAs($user)
            ->get($nearMiss)
            ->assertNotFound()
            ->getContent();

        $expectedMentions = array_fill_keys(['/admin-dashboard', '/physio-dashboard', '/patient-dashboard'], 0);
        $expectedMentions[$home] = 1;

        expect(notFoundPageLinks($html))->toBe([url($home)])
            ->and(notFoundPanelMentions($html))->toBe($expectedMentions)
            ->and($html)->not->toContain(ltrim($nearMiss, '/'));
    })->with([
        'admin' => ['admin', '/admin-dashboard', '/admin-dashboard/leadsa'],
        'physio therapist' => ['physio', '/physio-dashboard', '/physio-dashboard/apointmentsx'],
        'patient' => ['patient', '/patient-dashboard', '/patient-dashboard/exercisesx'],
    ]);

    it('gives a locked-out therapist a 404, not a redirect, linking to the subscription page', function (): void {
        $user = notFoundTherapist(now()->subDays(30));

        $this->actingAs($user)
            ->get('/this-does-not-exist')
            ->assertNotFound()
            ->assertSee('href="'.url('/physio-dashboard/subscription').'"', false)
            ->assertSee(NOT_FOUND_USER_BUTTON, false);
    });

    it('shows a trashed user the guest version', function (): void {
        $user = User::factory()->admin()->create();
        $user->delete();

        $html = $this->actingAs($user)
            ->get('/this-does-not-exist')
            ->assertNotFound()
            ->getContent();

        expectGuestNotFound($html);
    });

    it('shows an inactive user the guest version', function (): void {
        $user = User::factory()->admin()->create(['is_active' => false]);

        $html = $this->actingAs($user)
            ->get('/this-does-not-exist')
            ->assertNotFound()
            ->getContent();

        expectGuestNotFound($html);
    });

    it('does not record last seen or activity on a 404', function (): void {
        $user = notFoundTherapist();
        $user->forceFill(['last_seen_at' => null])->saveQuietly();
        $daily = DB::table('user_daily_activity')->count();
        $hours = DB::table('user_activity_hours')->count();

        $this->actingAs($user)
            ->get('/this-does-not-exist')
            ->assertNotFound();

        expect($user->fresh()->last_seen_at)->toBeNull()
            ->and(DB::table('user_daily_activity')->count())->toBe($daily)
            ->and(DB::table('user_activity_hours')->count())->toBe($hours);
    });
});

describe('maintenance mode', function (): void {
    afterEach(fn () => notFoundMaintenance(false));

    it('still answers 404 for an unknown URL', function (): void {
        notFoundMaintenance(true);

        $this->get('/this-does-not-exist')->assertNotFound()->assertSee(NOT_FOUND_GUEST_BUTTON, false);

        $this->actingAs(notFoundTherapist())
            ->get('/this-does-not-exist')
            ->assertNotFound()
            ->assertSee(NOT_FOUND_USER_BUTTON, false);
    });
});

describe('other verbs', function (): void {
    it('answers an unknown POST with the guest 404, not 405 or 419', function (): void {
        $html = $this->actingAs(User::factory()->admin()->create())
            ->post('/this-does-not-exist', ['a' => 'b'])
            ->assertNotFound()
            ->getContent();

        expectGuestNotFound($html);
    });

    it('answers unknown PUT, PATCH, DELETE and OPTIONS with 404', function (string $method): void {
        $this->call($method, '/this-does-not-exist')->assertNotFound();
    })->with(['PUT', 'PATCH', 'DELETE', 'OPTIONS']);

    it('still answers 405 for a known path with the wrong verb', function (): void {
        $this->get('/waiting-list')->assertMethodNotAllowed();
        $this->post('/sitemap.xml')->assertMethodNotAllowed();
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin-dashboard/exports/analytics?period=monthly')
            ->assertMethodNotAllowed();
    });
});
