<?php

declare(strict_types=1);

use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Support\ContactFormProtection;
use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemSettings;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Mail;

const MAINTENANCE_BANNER_TEXT = 'Maintenance mode is on. Only admins can use TheraLink.';

function setMaintenanceForAccessTest(bool $enabled): void
{
    $setting = AdminSetting::query()->find(1) ?? tap(new AdminSetting, function (AdminSetting $row): void {
        $row->id = 1;
        $row->fill(AdminSettingDefaults::defaults());
    });

    $setting->maintenance_mode = $enabled;
    $setting->save();

    app(IMaintenanceModeRepository::class)->forget();
}

function maintenanceAccessTherapist(): User
{
    $user = User::factory()->therapist()->create();

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    return $user;
}

/** The SystemSettings snapshot from the rendered settings page, for a real /livewire/update call. */
function systemSettingsSnapshotFrom(string $html): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $encoded) {
        $snapshot = html_entity_decode($encoded, ENT_QUOTES);

        if (str_contains((string) (json_decode($snapshot, true)['memo']['name'] ?? ''), 'system-settings')) {
            return $snapshot;
        }
    }

    throw new RuntimeException('SystemSettings snapshot not found on the settings page.');
}

describe('maintenance mode on', function (): void {
    beforeEach(fn () => setMaintenanceForAccessTest(true));

    it('lets an admin use an admin page and turn maintenance off through a Livewire request', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $html = $this->get('/admin-dashboard/settings')
            ->assertOk()
            ->assertSee(MAINTENANCE_BANNER_TEXT)
            ->getContent();

        $response = $this->postJson('/livewire/update', [
            '_token' => session()->token(),
            'components' => [[
                'snapshot' => systemSettingsSnapshotFrom($html),
                'updates' => ['formGeneral.maintenance_mode' => false],
                'calls' => [['path' => '', 'method' => 'saveGeneral', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true']);

        // Livewire answers with a navigate effect (the banner is a render hook), not an HTTP redirect.
        $response->assertOk()->assertJsonPath('components.0.effects.redirect', SystemSettings::getUrl());

        expect(AdminSetting::query()->find(1)->maintenance_mode)->toBeFalse()
            ->and(app(MaintenanceModeService::class)->isOn())->toBeFalse();

        $this->get('/admin-dashboard')->assertOk()->assertDontSee(MAINTENANCE_BANNER_TEXT);
    });

    it('shows the maintenance page with Sign out to a logged-in therapist and keeps the session', function (): void {
        $therapist = maintenanceAccessTherapist();
        $this->actingAs($therapist);

        $this->get('/physio-dashboard')
            ->assertStatus(503)
            ->assertSee(MaintenanceModeService::BLOCKED_MESSAGE)
            ->assertSee('Sign out')
            ->assertSee('action="'.route('logout').'"', false);

        $this->assertAuthenticatedAs($therapist);
    });

    it('lets a blocked therapist sign out from the maintenance page', function (): void {
        $this->actingAs(maintenanceAccessTherapist());

        $this->post(route('logout'))->assertRedirect();

        $this->assertGuest();
    });

    it('shows the maintenance page to a logged-in patient', function (): void {
        $patient = User::factory()->patient()->create(['phone' => '+96171000111']);
        $this->actingAs($patient);

        $this->get('/patient-dashboard')
            ->assertStatus(503)
            ->assertSee('Sign out');

        $this->assertAuthenticatedAs($patient);
    });

    it('blocks the physio API for a therapist', function (): void {
        $this->actingAs(maintenanceAccessTherapist());

        $this->getJson(route('physio.api.exercises'))->assertStatus(503);
    });

    it('blocks a therapist on an admin URL', function (): void {
        $this->actingAs(maintenanceAccessTherapist());

        // FilamentRedirectToLogin sends a wrong-panel user to their own home, which is in maintenance.
        $this->get('/admin-dashboard/settings')->assertRedirect('/physio-dashboard');
        $this->get('/physio-dashboard')->assertStatus(503);
    });

    it('answers a therapist Livewire request with 503 and runs nothing', function (): void {
        $this->actingAs(maintenanceAccessTherapist());

        $html = Blade::render(
            '<div>@livewire(\\App\\Filament\\Physio\\Livewire\\PhysioPatientModal::class, key("physio-patient-modal"))</div>'
        );
        preg_match('/wire:snapshot="([^"]+)"/', $html, $match);

        $this->postJson('/livewire/update', [
            '_token' => session()->token(),
            'components' => [[
                'snapshot' => html_entity_decode($match[1], ENT_QUOTES),
                'updates' => [],
                'calls' => [],
            ]],
        ])->assertStatus(503)->assertSee(MaintenanceModeService::BLOCKED_MESSAGE);
    });

    it('answers a guest Livewire request with 503', function (): void {
        $this->postJson('/livewire/update', ['components' => []])->assertStatus(503);
    });

    it('blocks broadcasting auth for a therapist', function (): void {
        $this->actingAs(maintenanceAccessTherapist());

        $this->post('/broadcasting/auth', ['channel_name' => 'private-x', 'socket_id' => '1.1'])->assertStatus(503);
    });

    it('blocks patient portal activation and exercise share links', function (string $path): void {
        $this->get($path)->assertStatus(503)->assertSee('Go to Login');
    })->with([
        'activation link' => '/activate/sometoken123',
        'exercise share link' => '/e/sometoken123',
    ]);

    it('keeps the health check and the Meta webhook answering', function (): void {
        config()->set('services.meta_whatsapp.verify_token', 'maintenance-verify-token');

        $this->get('/up')->assertOk();

        $this->get('/webhooks/meta/whatsapp?hub.mode=subscribe&hub.verify_token=maintenance-verify-token&hub.challenge=abc123')
            ->assertOk()
            ->assertSee('abc123');
    });

    it('keeps the Whish callback and the payer redirect open', function (): void {
        $this->get(route('whish.callback.success', ['externalId' => 'missing']))->assertOk()->assertSee('OK');
        $this->get(route('whish.redirect.success', ['externalId' => 'missing']))->assertRedirect();
    });

    it('keeps the Twilio status callback out of maintenance', function (): void {
        expect($this->post(route('webhooks.twilio.status'))->status())->not->toBe(503);
    });

    it('keeps appointment map and contact links out of maintenance', function (string $routeName): void {
        expect($this->get(route($routeName, ['code' => 'unknown-code']))->status())->not->toBe(503);
    })->with(['appointment-links.map', 'appointment-links.contact']);

    it('keeps the public marketing site open', function (string $path): void {
        expect($this->get($path)->status())->toBeIn([200, 301, 302]);
    })->with([
        '/en/home',
        '/en/about',
        '/en/contact',
        '/en/blog',
        '/sitemap.xml',
        '/llms.txt',
        '/',
    ]);

    it('keeps the waiting list form working', function (): void {
        $this->postJson(route('waiting-list.store'), [
            'full_name' => 'Sara Therapist',
            'phone' => '+961 70 123 456',
            'email' => '',
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        expect(ContactSubmission::query()->count())->toBe(1);
    });

    it('keeps the contact form working', function (): void {
        Mail::fake();

        $html = $this->get(route('contact.show', ['locale' => 'en']))->assertOk()->getContent();
        preg_match('/name="_contact_token" value="([^"]+)"/', $html, $matches);
        $this->travel(ContactFormProtection::MINIMUM_AGE_SECONDS + 1)->seconds();

        $this->post(route('contact.store', ['locale' => 'en']), [
            '_contact_token' => html_entity_decode($matches[1], ENT_QUOTES),
            'website' => '',
            'name' => 'Jane Therapist',
            'email' => 'jane@example.com',
            'phone' => '+961 70 123 456',
            'enquiry_type' => 'plans_and_pricing',
            'subject' => 'Question about clinic onboarding',
            'message' => 'I run a therapy practice and would like to learn more about TheraLink plans.',
        ])->assertStatus(303)->assertSessionHas('contact_success');
    });

    it('has no public signup or checkout route to leave open', function (): void {
        $publicPurchaseRoutes = collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route): string => $route->uri())
            ->filter(fn (string $uri): bool => (bool) preg_match('/^(register|signup|sign-up|checkout|subscribe|\{locale\}\/(pricing|plans|checkout|register|signup))/', $uri))
            ->values()
            ->all();

        expect($publicPurchaseRoutes)->toBe([]);
    });

    it('keeps password recovery reachable', function (): void {
        $this->get(route('password.request'))->assertOk();
    });
});

describe('maintenance mode off', function (): void {
    beforeEach(fn () => setMaintenanceForAccessTest(false));

    it('lets a therapist use the physio dashboard and Livewire as today', function (): void {
        $this->actingAs(maintenanceAccessTherapist());

        expect($this->get('/physio-dashboard')->status())->not->toBe(503);
        expect($this->postJson('/livewire/update', ['components' => []])->status())->not->toBe(503);
    });

    it('lets a patient use the patient dashboard', function (): void {
        $this->actingAs(User::factory()->patient()->create(['phone' => '+96171000222']));

        expect($this->get('/patient-dashboard')->status())->not->toBe(503);
    });

    it('opens activation and exercise share links normally', function (string $path): void {
        expect($this->get($path)->status())->not->toBe(503);
    })->with(['/activate/sometoken123', '/e/sometoken123']);

    it('shows no maintenance banner to an admin', function (): void {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin-dashboard/settings')->assertOk()->assertDontSee(MAINTENANCE_BANNER_TEXT);
    });
});
