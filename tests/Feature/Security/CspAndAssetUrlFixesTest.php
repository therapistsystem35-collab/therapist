<?php

declare(strict_types=1);

use App\Core\Security\Jobs\LogCspViolationJob;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;

it('returns 204 immediately and dispatches a queued system error write', function (): void {
    Bus::fake();

    $response = $this->postJson('/csp-violation-report', [
        'csp-report' => [
            'document-uri' => 'https://thera-link.fly.dev/admin-dashboard/patients',
            'violated-directive' => 'script-src-attr',
            'blocked-uri' => 'inline',
        ],
    ])->assertNoContent();

    expect($response->getStatusCode())->toBe(204);

    Bus::assertDispatched(LogCspViolationJob::class, function (LogCspViolationJob $job): bool {
        return $job->documentUri === 'https://thera-link.fly.dev/admin-dashboard/patients'
            && $job->violatedDirective === 'script-src-attr'
            && $job->blockedUri === 'inline';
    });
});

it('does not record system errors synchronously in the report request cycle', function (): void {
    Queue::fake();

    $this->postJson('/csp-violation-report', [
        'csp-report' => [
            'document-uri' => 'https://example.test/page',
            'violated-directive' => 'img-src',
            'blocked-uri' => 'http://example.test/icon.png',
        ],
    ])->assertNoContent();

    Queue::assertPushed(LogCspViolationJob::class);
});

it('responds quickly under a burst of violation reports within the rate limit', function (): void {
    Queue::fake();

    $start = microtime(true);

    for ($i = 0; $i < 25; $i++) {
        $this->postJson('/csp-violation-report', [
            'csp-report' => [
                'document-uri' => 'https://example.test/page',
                'violated-directive' => 'script-src-attr',
                'blocked-uri' => 'inline',
            ],
        ])->assertNoContent();
    }

    $elapsed = microtime(true) - $start;

    expect($elapsed)->toBeLessThan(5.0);
    Queue::assertPushed(LogCspViolationJob::class, 25);
});

it('rate limits violation reports per IP', function (): void {
    Queue::fake();

    for ($i = 0; $i < 30; $i++) {
        $this->postJson('/csp-violation-report', [
            'csp-report' => [
                'document-uri' => 'https://example.test/page',
                'violated-directive' => 'script-src-attr',
                'blocked-uri' => 'inline',
            ],
        ])->assertNoContent();
    }

    $this->postJson('/csp-violation-report', [
        'csp-report' => [
            'document-uri' => 'https://example.test/page',
            'violated-directive' => 'script-src-attr',
            'blocked-uri' => 'inline',
        ],
    ])->assertTooManyRequests();

    Queue::assertPushed(LogCspViolationJob::class, 30);
});

it('renders admin patients rows without inline event handler attributes', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $html = $this->actingAs($admin)
        ->get('/admin-dashboard/patients')
        ->assertSuccessful()
        ->getContent();

    expect($html)->not->toContain('onclick=')
        ->and($html)->not->toContain('onkeydown=')
        ->and($html)->toContain('id="root"', false);
});

it('renders a scheme-relative favicon on filament panels', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertSuccessful()
        ->getContent();

    expect($html)->toContain('href="/favicon.ico?v=');
});

it('generates https asset URLs when the request is served over https', function (): void {
    config(['app.url' => 'http://thera-link.fly.dev']);

    $this->withHeaders(['X-Forwarded-Proto' => 'https'])
        ->get('/login')
        ->assertSuccessful();

    expect(parse_url(asset('Images/icon.png'), PHP_URL_SCHEME))->toBe('https');
});

it('runs the admin host document boot script under the request nonce', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('id="root"', false)
        ->toMatch('/<script(?=[^>]*nonce="[^"]+")[^>]*>(?:(?!<\/script>).)*window\.__theralinkCsp=/s')
        ->toMatch('/<script(?=[^>]*nonce="[^"]+")[^>]*>(?:(?!<\/script>).)*document\.documentElement\.classList\.add\("tl-css-pending"\)/s')
        ->not->toContain('window.filamentData')
        ->not->toContain('filament-realtime');
});

it('runs the physio host document boot script under the request nonce', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $html = $this->actingAs($user)
        ->get('/physio-dashboard')
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('id="root"', false)
        ->toContain('data-portal="physio"', false)
        ->not->toContain('fi-panel-physio', false)
        ->toMatch('/<script(?=[^>]*nonce="[^"]+")[^>]*>(?:(?!<\/script>).)*window\.__theralinkCsp=/s')
        ->not->toContain('window.filamentData')
        ->not->toContain('filament-realtime');
});

it('does not render a per-navigation therapists scroll inline script on the therapists page', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)
        ->get('/admin-dashboard/therapists')
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->not->toMatch('/<script[^>]*>\s*\/\/ Scroll to top of table after Livewire page change/s')
        ->toContain('id="root"', false);
});

it('uses json payload nodes instead of executable inline scripts on admin templates page', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)
        ->get('/admin-dashboard/templates')
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('id="root"', false)
        ->not->toContain('window.adminTemplatesPayload')
        ->not->toContain('syncTemplatesById()');
});

it('uses json payload nodes instead of executable inline scripts on admin plan details page', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = \App\Domains\Subscriptions\Models\SubscriptionPlan::factory()->create();

    $redirect = $this->actingAs($admin)
        ->get('/admin-dashboard/plan-details?plan_id='.$plan->id)
        ->assertRedirect();
    $location = (string) $redirect->headers->get('Location');
    $target = (string) parse_url($location, PHP_URL_PATH);
    $query = parse_url($location, PHP_URL_QUERY);

    $html = $this->actingAs($admin)
        ->get($target.(is_string($query) && $query !== '' ? '?'.$query : ''))
        ->assertSuccessful()
        ->getContent();

    expect($html)
        ->toContain('id="root"', false)
        ->not->toContain('window.adminPlanSubscriptionsPayload')
        ->not->toContain('syncSubscriptionsById()');
});

it('does not render an executable inline payload script on physio subscription page', function (): void {
    config(['theralink.react_preview' => false]);
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $html = $this->actingAs($user)
        ->get('/physio-dashboard/subscription')
        ->assertSuccessful()
        ->getContent();

    expect($html)->not->toContain('window.physioSubscriptionPlansPayload');
});
