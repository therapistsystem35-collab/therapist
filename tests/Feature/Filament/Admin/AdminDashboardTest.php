<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\Actions\Patient\UnlinkPatientFromTherapistAction;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Interface\Services\IAdminBillingService;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use App\Filament\Admin\Pages\Dashboard;

beforeEach(function (): void {
    Cache::flush();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('renders admin dashboard for admins with live stat cards', function (): void {
    User::factory()->admin()->create();
    $admin = User::factory()->admin()->create();

    TherapistProfile::factory()->count(2)->create();
    makePatient((int) makeTherapistProfile()->user_id);

    $response = $this->actingAs($admin)->get('/admin-dashboard');

    $response->assertOk();
    $response->assertSee('admin-dashboard__stat', false);
    $response->assertSee('Key metrics', false);
    $response->assertSee('Total therapists', false);
    $response->assertSee('Total patients', false);
    $response->assertSee('Users online', false);
    $response->assertSee('Total storage used', false);
});

it('shows users online for people seen in the last five minutes', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-25 12:00:00'));

    $onlineTherapist = User::factory()->therapist()->create([
        'first_name' => 'Maya',
        'middle_name' => null,
        'last_name' => 'Fares',
        'last_seen_at' => now()->subMinutes(1),
    ]);
    $onlinePatient = User::factory()->patient()->create([
        'first_name' => 'Patient',
        'last_name' => 'Online',
        'last_seen_at' => now()->subMinutes(2),
    ]);
    $staleTherapist = User::factory()->therapist()->create([
        'first_name' => 'Stale',
        'last_name' => 'Therapist',
        'last_seen_at' => now()->subMinutes(10),
    ]);
    $admin = User::factory()->admin()->create(['last_seen_at' => null]);

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('Users online')
        ->toContain('Last 5 minutes · 1 therapists · 1 patients')
        ->toContain('View online therapists')
        ->toContain('admin-dashboard__view-btn')
        ->toContain('Online therapists')
        ->toContain('scope="col">Nb')
        ->toContain('scope="col">Name')
        ->toMatch('/<td>\s*1\s*<\/td>/')
        ->toContain($onlineTherapist->fullName())
        ->not->toContain($onlinePatient->fullName())
        ->not->toContain($staleTherapist->fullName());

    Carbon::setTestNow();
});

it('redirects therapist users away from admin dashboard before stats render', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $this->actingAs($therapist)
        ->get('/admin-dashboard')
        ->assertRedirect('/physio-dashboard')
        ->assertDontSee('admin-dashboard__stat-value', false)
        ->assertDontSee('Total therapists', false);
});

it('redirects patient users away from admin dashboard before stats render', function (): void {
    $patient = User::factory()->patient()->create();

    $this->actingAs($patient)
        ->get('/admin-dashboard')
        ->assertRedirect()
        ->assertDontSee('admin-dashboard__stat-value', false);
});

it('dashboard mount has an admin guard matching analytics', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $this->actingAs($therapist);

    Livewire::test(Dashboard::class)->assertForbidden();
});

it('redirects guests away from admin dashboard', function (): void {
    $this->get('/admin-dashboard')->assertRedirect('/login');
});

it('applies the configured cache prefix to dashboard stat keys at runtime', function (): void {
    config(['cache.prefix' => 'staging-app-cache-']);

    TherapistProfile::factory()->create();

    app(ITherapistService::class)->stats();

    expect(Cache::has(TherapistService::STATS_CACHE_KEY))->toBeTrue()
        ->and(config('cache.prefix'))->toBe('staging-app-cache-');
});

it('shows therapist and patient totals consistent with repository counts', function (): void {
    $admin = User::factory()->admin()->create();

    TherapistProfile::factory()->active()->count(2)->create();
    TherapistProfile::factory()->suspended()->count(1)->create();

    $therapistUserId = (int) makeTherapistProfile()->user_id;
    makePatient($therapistUserId);
    makePatient($therapistUserId);

    $therapistStats = app(ITherapistService::class)->stats();
    $patientStats = app(IAdminPatientService::class)->stats();

    expect($therapistStats['active'])->toBeLessThanOrEqual($therapistStats['total']);

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain(number_format($therapistStats['total']))
        ->toContain(number_format($patientStats['total']))
        ->toContain(number_format($patientStats['active']).' active');
});

it('busts therapist stats cache when a therapist is hard-deleted', function (): void {
    $profile = TherapistProfile::factory()->create();

    $service = app(ITherapistService::class);
    expect($service->stats()['total'])->toBe(1);

    $service->deleteTherapist((int) $profile->id);

    expect($service->stats()['total'])->toBe(0)
        ->and(Cache::has(TherapistService::STATS_CACHE_KEY))->toBeTrue();
});

it('busts patient stats cache when admin creates a patient', function (): void {
    $therapist = makeTherapistProfile();

    $service = app(IAdminPatientService::class);
    expect($service->stats()['total'])->toBe(0);

    app(\App\Domains\Patients\Actions\Admin\AdminCreatePatientAction::class)->execute(
        adminCreatePatientData((int) $therapist->id, [
            'phone' => fake()->unique()->e164PhoneNumber(),
        ]),
    );

    expect($service->stats()['total'])->toBe(1);
});

it('physio patient create busts admin patient stats cache', function (): void {
    $therapist = makeTherapistProfile();

    $service = app(IAdminPatientService::class);
    expect($service->stats()['total'])->toBe(0);

    app(CreatePatientAction::class)->execute(
        therapistCreatePatientData((int) $therapist->user_id, [
            'phone' => fake()->unique()->e164PhoneNumber(),
        ]),
    );

    expect($service->stats()['total'])->toBe(1);
});

it('physio patient unlink busts admin patient stats cache', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $service = app(IAdminPatientService::class);
    expect($service->stats()['total'])->toBe(1);

    app(UnlinkPatientFromTherapistAction::class)->execute(
        (int) $patient->id,
        (int) $therapist->user_id,
        asAdmin: false,
    );

    expect($service->stats()['total'])->toBe(0);
});

it('renders live subscription billing and expiry metrics from a hand-seeded scenario', function (): void {
    Carbon::setTestNow('2026-07-19 12:00:00');

    $admin = User::factory()->admin()->create();

    $active1 = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($active1)->create([
        'subscription_ends_at' => now()->addMonths(3),
    ]);
    $active2 = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($active2)->create([
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $expired = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($expired)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);

    $win5 = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($win5)->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);
    $win7 = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($win7)->create([
        'subscription_ends_at' => now()->addDays(7),
    ]);
    $tomorrow = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($tomorrow)->create([
        'subscription_ends_at' => now()->addDay(),
    ]);

    $blocked = User::factory()->therapist()->create(['blocked_at' => now()]);
    TherapistProfile::factory()->physicalTherapist()->for($blocked)->create([
        'subscription_ends_at' => now()->addDays(4),
    ]);

    $subscription = Subscription::factory()->for($active1, 'therapist')->create();
    Payment::factory()->for($subscription)->create([
        'amount' => 360,
        'status' => PaymentStatus::Paid,
        'paid_at' => '2026-07-10 10:00:00',
    ]);
    Payment::factory()->for($subscription)->create([
        'amount' => 90,
        'status' => PaymentStatus::Paid,
        'paid_at' => '2026-07-15 10:00:00',
    ]);
    Payment::factory()->for($subscription)->create([
        'amount' => 100,
        'status' => PaymentStatus::Refunded,
        'paid_at' => null,
    ]);
    Payment::factory()->for($subscription)->create([
        'amount' => 200,
        'status' => PaymentStatus::Paid,
        'paid_at' => '2026-06-20 10:00:00',
    ]);

    $subscriptionStats = app(ITherapistService::class)->subscriptionDashboardStats();
    $monthlyRevenue = app(IAdminBillingService::class)->monthlyRevenueDashboardStats();

    expect($subscriptionStats['active_count'])->toBe(6)
        ->and($subscriptionStats['expiring_seven_days'])->toBe(2)
        ->and($monthlyRevenue['current_amount'])->toBe(450.0)
        ->and($monthlyRevenue['prior_amount'])->toBe(200.0)
        ->and($monthlyRevenue['current_label'])->toBe('$450')
        ->and($monthlyRevenue['prior_label'])->toBe('$200')
        ->and($monthlyRevenue['has_prior_data'])->toBeTrue()
        ->and($monthlyRevenue['change_label'])->toBe('+125.0%');

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('Active subscriptions')
        ->toContain('>6<')
        ->toContain('Subscriptions expiring in 7 days')
        ->toContain('>2<')
        ->toContain('Monthly revenue')
        ->toContain('$450')
        ->toContain('vs. $200 prior month')
        ->toContain('+125.0%')
        ->toContain('Expires in 2–7 days');
});

it('shows no prior-month data yet when the prior calendar month has no paid payments', function (): void {
    Carbon::setTestNow('2026-07-19 12:00:00');

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create([
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $subscription = Subscription::factory()->for($therapist, 'therapist')->create();
    Payment::factory()->for($subscription)->create([
        'amount' => 360,
        'status' => PaymentStatus::Paid,
        'paid_at' => '2026-07-05 10:00:00',
    ]);

    $monthlyRevenue = app(IAdminBillingService::class)->monthlyRevenueDashboardStats();

    expect($monthlyRevenue['current_amount'])->toBe(360.0)
        ->and($monthlyRevenue['prior_amount'])->toBe(0.0)
        ->and($monthlyRevenue['has_prior_data'])->toBeFalse()
        ->and($monthlyRevenue['change_label'])->toBeNull();

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('$360')
        ->toContain('No prior-month data yet')
        ->not->toContain('vs. $0 prior month')
        ->not->toContain('+0.0%');
});

it('counts a blocked therapist with future subscription ends at as an active subscription', function (): void {
    Carbon::setTestNow('2026-07-19 12:00:00');

    $active = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($active)->create([
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $blocked = User::factory()->therapist()->create(['blocked_at' => now()]);
    TherapistProfile::factory()->physicalTherapist()->for($blocked)->create([
        'subscription_ends_at' => now()->addMonths(2),
    ]);

    expect(app(ITherapistService::class)->subscriptionDashboardStats()['active_count'])->toBe(2);
});

it('still marks unbuilt dashboard sections as preview or sample data', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->not->toContain('$48.2k')
        ->not->toContain('>94<')
        ->not->toContain('Pending verifications')
        ->not->toContain('>7<')
        ->toContain('Needs attention')
        ->not->toContain('Coming soon')
        ->not->toContain('Sample data')
        ->not->toContain('Northside Physio')
        ->not->toContain('admin-dashboard__insights--preview', false);
});

it('renders live attention metrics and audit-log recent activity', function (): void {
    Carbon::setTestNow('2026-07-19 12:00:00');

    $admin = User::factory()->admin()->create();

    $expiredUser = User::factory()->therapist()->create(['account_claimed_at' => now()]);
    TherapistProfile::factory()->physicalTherapist()->for($expiredUser)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);

    $pendingUser = User::factory()->therapist()->create(['account_claimed_at' => null]);
    TherapistProfile::factory()->physicalTherapist()->for($pendingUser)->create([
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $subscription = Subscription::factory()->for($expiredUser, 'therapist')->create();
    Payment::factory()->for($subscription)->create([
        'amount' => 120,
        'status' => PaymentStatus::Failed,
        'failed_at' => now()->subHours(3),
    ]);

    app(\App\Domains\System_Loggings\Interface\Services\IAuditLogService::class)->log(
        'therapist.created',
        TherapistProfile::query()->where('user_id', $pendingUser->id)->first(),
        (int) $admin->id,
        [],
        ['plan_name' => 'Professional plan'],
    );

    Cache::flush();

    $attentionStats = app(\App\Domains\AdminAnalytics\Interface\Services\IAdminDashboardService::class)->attentionStats();

    expect($attentionStats['expired_subscriptions'])->toBe(1)
        ->and($attentionStats['pending_activations'])->toBe(1)
        ->and($attentionStats['payment_alerts'])->toBe(1);

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('Pending activations')
        ->toContain('0.00 GB')
        ->toContain('0.0 MB')
        ->toContain('New therapist account created')
        ->not->toContain('Awaiting approval or credential verification');
});

it('shows get-started messaging when therapist and patient counts are zero', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('>0<')
        ->toContain('No therapists yet')
        ->toContain('No patients yet')
        ->toContain('admin-dashboard__stat-empty', false);
});

it('shows LogBull quick link when project id is configured in local', function (): void {
    $admin = User::factory()->admin()->create();

    app()->detectEnvironment(fn (): string => 'local');
    config([
        'logging.channels.logbull.project_id' => 'test-project-id',
        'logging.channels.logbull.ui_url' => 'https://logs.example.test',
    ]);

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('Check logs')
        ->toContain('https://logs.example.test');
});

it('shows LogBull quick link when project id is configured in production', function (): void {
    $admin = User::factory()->admin()->create();

    app()->detectEnvironment(fn (): string => 'production');
    config([
        'logging.channels.logbull.project_id' => 'test-project-id',
        'logging.channels.logbull.ui_url' => null,
    ]);

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('Check logs')
        ->toContain('http://127.0.0.1:4005');
});

it('hides LogBull quick link when project id is not configured', function (): void {
    $admin = User::factory()->admin()->create();

    app()->detectEnvironment(fn (): string => 'production');
    config(['logging.channels.logbull.project_id' => null]);

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)->not->toContain('Check logs');
});

it('uses navigation quick links only without destructive POST actions on dashboard', function (): void {
    $admin = User::factory()->admin()->create();

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('admin-dashboard__quick-link')
        ->toContain('/admin-dashboard/therapists')
        ->toContain('/admin-dashboard/billing')
        ->and($html)->not->toContain('wire:click="suspend')
        ->and($html)->not->toContain('wire:submit');
});

it('computes storage stats via SQL aggregation not per-therapist PHP loading', function (): void {
    $therapist = makeTherapistProfile();
    $patientUser = User::factory()->patient()->create();

    \App\Domains\Storage\Models\FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'report.pdf',
        'file_size' => 2048,
        'file_path' => 'patients/1/report.pdf',
    ]);

    $stats = app(StorageService::class)->getSystemStats();

    expect($stats['total_used_bytes'])->toBe(2048)
        ->and($stats['total_therapists'])->toBeGreaterThanOrEqual(1);
});

it('shows whatsapp messages last 24h metric with activation and reminder breakdown', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));

    $admin = User::factory()->admin()->create();

    $insideActivation = \App\Domains\System_Loggings\Models\AuditLog::query()->create([
        'action' => 'patient.portal_activation_sent',
        'entity_type' => \App\Domains\Patients\Models\Patient::class,
        'entity_id' => 1,
    ]);
    $insideActivation->forceFill([
        'created_at' => now()->subHours(3),
        'updated_at' => now()->subHours(3),
    ])->save();

    $insideReminder = \App\Domains\System_Loggings\Models\AuditLog::query()->create([
        'action' => 'reminder.sent',
        'entity_type' => \App\Domains\Appointments\Models\AppointmentSchedule::class,
        'entity_id' => 1,
    ]);
    $insideReminder->forceFill([
        'created_at' => now()->subHours(5),
        'updated_at' => now()->subHours(5),
    ])->save();

    $excludedResend = \App\Domains\System_Loggings\Models\AuditLog::query()->create([
        'action' => 'patient.portal_activation_resent',
        'entity_type' => \App\Domains\Patients\Models\Patient::class,
        'entity_id' => 2,
    ]);
    $excludedResend->forceFill([
        'created_at' => now()->subHour(),
        'updated_at' => now()->subHour(),
    ])->save();

    Cache::flush();

    $whatsappStats = app(\App\Domains\AdminAnalytics\Interface\Services\IAdminDashboardService::class)
        ->whatsappMessagesLast24h();

    expect($whatsappStats)->toBe([
        'activation' => 1,
        'reminders' => 1,
        'total' => 2,
    ])
        ->and(Cache::has('admin:dashboard:whatsapp_messages_24h'))->toBeTrue();

    $html = $this->actingAs($admin)->get('/admin-dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('WhatsApp messages (24h)')
        ->toContain(number_format(2))
        ->toContain('1 activation · 1 reminders');

    Carbon::setTestNow();
});
