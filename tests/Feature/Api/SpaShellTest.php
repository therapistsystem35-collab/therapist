<?php

declare(strict_types=1);

/**
 * React migration Phase 1.6: shell endpoints (sidebar/header data, badges, theme, brief meter,
 * Physio global popups, daily briefing, export auto-download).
 */

use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\DailyBriefingSeenStore;
use App\Domains\Users\Models\User;

function shellPhysio(array $profile = []): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create($profile);

    return $user;
}

function shellPatient(): User
{
    $user = User::factory()->patient()->create();
    Patient::factory()->for($user)->create();

    return $user;
}

/**
 * @param  array<string, mixed>  $navigation
 * @return list<string>
 */
function shellNavLabels(array $navigation): array
{
    return collect($navigation)->flatMap(fn (array $group): array => array_column($group['items'], 'label'))->values()->all();
}

// —— /api/{panel}/shell ———————————————————————————————————————————————

it('returns 401 for guests and 403 for the wrong role on the shell endpoints', function (): void {
    $this->getJson('/api/physio/shell')->assertUnauthorized();

    $this->actingAs(shellPatient())->getJson('/api/physio/shell')->assertForbidden();
    $this->actingAs(shellPhysio())->getJson('/api/admin/shell')->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->getJson('/api/patient/shell')->assertForbidden();
});

it('describes the physio shell like shell-open.blade.php does', function (): void {
    $physio = shellPhysio();

    $response = $this->actingAs($physio)->getJson('/api/physio/shell')->assertOk();

    $response->assertJsonPath('data.panel', 'physio')
        ->assertJsonPath('data.panel_label', 'Physio')
        ->assertJsonPath('data.user.email', $physio->email)
        ->assertJsonPath('data.urls.dashboard', '/physio-dashboard')
        ->assertJsonPath('data.urls.logout', '/physio-dashboard/logout')
        ->assertJsonPath('data.urls.settings', '/physio-dashboard/settings?section=account')
        ->assertJsonPath('data.badges.notifications', 0)
        ->assertJsonPath('data.badges.contact_submissions', null)
        ->assertJsonStructure(['data' => [
            'brand' => ['logo', 'logo_light', 'icon', 'icon_light'],
            'navigation' => [['label', 'collapsible', 'collapsed', 'persist_key', 'items']],
            'search' => [['label', 'url', 'group', 'icon']],
            'user' => ['name', 'email', 'avatar_url'],
        ]])
        ->assertJsonMissingPath('data.user.hello');

    $navigation = $response->json('data.navigation');

    expect(array_column($navigation, 'label'))->toBe(['Clinical', 'Business', 'Account'])
        ->and(shellNavLabels($navigation))->toContain('Dashboard', 'Patients', 'Appointments', 'Notifications', 'Settings');

    $items = collect($navigation)->flatMap(fn (array $group): array => $group['items'])->keyBy('label');

    // Patients stays active on every patients/* sub-page.
    expect($items['Patients']['active_paths'])->toContain('/physio-dashboard/patients', '/physio-dashboard/patients/*')
        ->and($items['Notifications']['badge'])->toBe('notifications')
        ->and($items['Dashboard']['icon'])->toBe('heroicon-o-home')
        ->and($items['Dashboard'])->not->toHaveKey('icon_svg')
        ->and($items['Dashboard']['url'])->toBe('/physio-dashboard');
});

it('marks WhatsApp reminders as plan-locked when the therapist plan lacks automation', function (): void {
    $locked = shellPhysio();
    assignTherapistStarterPlan($locked);
    $unlocked = shellPhysio();
    assignTherapistBasicAutomationPlan($unlocked);

    $lockedItem = collect($this->actingAs($locked)->getJson('/api/physio/shell')->assertOk()->json('data.navigation'))
        ->flatMap(fn (array $group): array => $group['items'])
        ->firstWhere('label', 'WhatsApp reminders');
    $unlockedItem = collect($this->actingAs($unlocked)->getJson('/api/physio/shell')->assertOk()->json('data.navigation'))
        ->flatMap(fn (array $group): array => $group['items'])
        ->firstWhere('label', 'WhatsApp reminders');

    expect($lockedItem['plan_lock'])->toMatchArray(['upgrade_url' => '/physio-dashboard/subscription'])
        ->and($lockedItem['plan_lock']['title'])->toBeString()->not->toBeEmpty()
        ->and($lockedItem['plan_lock']['body'])->toBeString()->not->toBeEmpty()
        ->and($lockedItem['plan_lock']['chip'])->toBeString()->not->toBeEmpty()
        ->and($unlockedItem['plan_lock'])->toBeNull();
});

it('keeps Care active on patient records and Visits active on booking pages', function (): void {
    config()->set('booking.enabled', true);
    $response = $this->actingAs(shellPatient())->getJson('/api/patient/shell')->assertOk();

    $items = collect($response->json('data.navigation'))
        ->flatMap(fn (array $group): array => $group['items'])->keyBy('url');

    expect($items['/patient-dashboard']['label'])->toBe('Home')
        ->and($items['/patient-dashboard/care']['active_paths'])->toContain('/patient-dashboard/therapist/*', '/patient-dashboard/case/*')
        ->and($items['/patient-dashboard/visits']['active_paths'])->toContain('/patient-dashboard/online-booking', '/patient-dashboard/book-appointment');

    $response->assertJsonPath('data.urls.settings', '/patient-dashboard/profile')
        ->assertJsonPath('data.brand.logo_light', fn (string $url): bool => str_starts_with($url, '/Images/Logo-dashboards.webp'));
});

it('marks admin groups collapsible with the laralcn persist key', function (): void {
    $response = $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/shell')->assertOk();

    $people = collect($response->json('data.navigation'))->firstWhere('label', 'People');

    expect($people['collapsible'])->toBeTrue()
        ->and($people['collapsed'])->toBeTrue()
        ->and($people['persist_key'])->toBe('laralcn.navGroup.admin.'.md5('People'));

    $response->assertJsonPath('data.urls.settings', '/admin-dashboard/settings')
        ->assertJsonPath('data.badges.contact_submissions', 0)
        ->assertJsonPath('data.brand.logo', fn (string $url): bool => str_starts_with($url, '/Images/white-logo-dashbaord.png'))
        ->assertJsonPath('data.brand.logo_light', fn (string $url): bool => str_starts_with($url, '/Images/Logo-dashboards.webp'));
});

it('flags maintenance mode on the admin shell only', function (): void {
    $admin = User::factory()->admin()->create();
    $physio = shellPhysio();
    $maintenance = app(App\Domains\Settings\Interface\IMaintenanceModeRepository::class);
    $settings = app(App\Domains\Settings\Services\AdminSettingService::class);

    $settings->setMaintenanceMode(false, App\Domains\Settings\Services\AdminSettingService::MAINTENANCE_SOURCE_SETTINGS);
    $maintenance->forget();
    $this->actingAs($admin)->getJson('/api/admin/shell')->assertOk()->assertJsonPath('data.maintenance_mode', false);
    $this->actingAs($physio)->getJson('/api/physio/shell')->assertOk()->assertJsonPath('data.maintenance_mode', null);

    $settings->setMaintenanceMode(true, App\Domains\Settings\Services\AdminSettingService::MAINTENANCE_SOURCE_SETTINGS);
    $maintenance->forget();
    $this->actingAs($admin)->getJson('/api/admin/shell')->assertOk()->assertJsonPath('data.maintenance_mode', true);
    // Physio (and every non-admin) is blocked from the API while maintenance is on.
    $this->actingAs($physio)->getJson('/api/physio/shell')->assertServiceUnavailable();

    $settings->setMaintenanceMode(false, App\Domains\Settings\Services\AdminSettingService::MAINTENANCE_SOURCE_SETTINGS);
    $maintenance->forget();
});

it('serves the shell (but not the briefing or badge refresh) to a locked-out physio', function (): void {
    $physio = shellPhysio(['subscription_ends_at' => now()->subDays(30)]);

    $this->actingAs($physio)->getJson('/api/physio/shell')->assertOk();
    $this->actingAs($physio)->getJson('/api/physio/brief-usage')->assertOk();
    $this->actingAs($physio)->getJson('/api/physio/popups')->assertOk();

    $this->actingAs($physio)->postJson('/api/physio/daily-briefing')->assertForbidden();
    $this->actingAs($physio)->putJson('/api/physio/panel-theme', ['theme' => 'dark'])->assertForbidden();
});

// —— Badges / export auto-download ——————————————————————————————————————

it('counts unviewed contact submissions for admins only', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/admin/contact-submissions/unviewed-count')
        ->assertOk()
        ->assertJsonStructure(['data' => ['unviewed_count']]);

    $this->actingAs(shellPhysio())->getJson('/api/admin/contact-submissions/unviewed-count')->assertForbidden();
});

it('resolves export downloads only inside the signed-in user inbox', function (): void {
    $physio = shellPhysio();
    $other = Notification::factory()->create();

    $this->actingAs($physio)
        ->postJson("/api/physio/notifications/{$other->id}/export-download")
        ->assertOk()
        ->assertJsonPath('data.url', null);

    $this->actingAs($physio)->postJson('/api/physio/notifications/0/export-download')
        ->assertOk()
        ->assertJsonPath('data.url', null);
});

// —— Physio header / sidebar widgets ——————————————————————————————————

it('saves the physio panel theme and rejects unknown themes', function (): void {
    $physio = shellPhysio(['panel_theme' => 'colored']);

    $this->actingAs($physio)->putJson('/api/physio/panel-theme', ['theme' => 'dark'])
        ->assertOk()
        ->assertJsonPath('data.theme', 'dark');

    expect($physio->therapistProfile()->first()?->panel_theme)->toBe('dark');

    $this->actingAs($physio)->putJson('/api/physio/panel-theme', ['theme' => 'neon'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['theme']);
});

it('returns the case brief usage snapshot', function (): void {
    $this->actingAs(shellPhysio())->getJson('/api/physio/brief-usage')
        ->assertOk()
        ->assertJsonStructure(['data' => ['enabled', 'used', 'limit', 'percent']]);
});

// —— Physio global popups ——————————————————————————————————————————

it('describes the pending physio popups and accepts their dismissals', function (): void {
    $physio = shellPhysio();

    $this->actingAs($physio)->getJson('/api/physio/popups')
        ->assertOk()
        ->assertJsonStructure(['data' => ['referral_gift', 'expiry_notice', 'daily_briefing_seen_today']])
        ->assertJsonPath('data.daily_briefing_seen_today', false);

    $this->actingAs($physio)->postJson('/api/physio/popups/referral-gift/dismiss')
        ->assertOk()
        ->assertJsonPath('data.updated', true);
    $this->actingAs($physio)->postJson('/api/physio/popups/expiry-notice/dismiss')
        ->assertOk()
        ->assertJsonPath('data.updated', true);
});

it('opens the daily briefing and marks it seen for today', function (): void {
    $physio = shellPhysio();

    $this->actingAs($physio)->postJson('/api/physio/daily-briefing')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'greeting', 'date_label', 'today_appointment_count', 'today_appointments', 'follow_ups',
            'follow_up_total', 'open_case_count', 'unread_notification_count', 'upcoming_week_count',
            'missed_week_count', 'insight_message', 'month_revenue_formatted', 'month_expenses_formatted',
            'month_net_formatted', 'urls' => ['appointments', 'patients', 'notifications', 'analysis', 'income_statement'],
        ]])
        ->assertJsonPath('data.urls.patients', '/physio-dashboard/patients');

    expect(app(DailyBriefingSeenStore::class)->hasSeenToday((int) $physio->id))->toBeTrue();

    $this->actingAs($physio)->getJson('/api/physio/popups')->assertJsonPath('data.daily_briefing_seen_today', true);
});

it('keeps the physio-only endpoints away from other roles', function (): void {
    $patient = shellPatient();

    $this->actingAs($patient)->putJson('/api/physio/panel-theme', ['theme' => 'dark'])->assertForbidden();
    $this->actingAs($patient)->postJson('/api/physio/daily-briefing')->assertForbidden();
    $this->actingAs($patient)->getJson('/api/physio/popups')->assertForbidden();
    $this->actingAs($patient)->postJson('/api/physio/popups/referral-gift/dismiss')->assertForbidden();
    $this->actingAs($patient)->getJson('/api/physio/brief-usage')->assertForbidden();
    $this->actingAs($patient)->postJson('/api/physio/notifications/1/export-download')->assertForbidden();
});
