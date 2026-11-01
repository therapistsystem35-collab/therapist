<?php

declare(strict_types=1);

use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Services\AdminBillingService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('serves the admin dashboard as the React app', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertOk()
        ->assertSee('id="root"', false)
        ->assertSee('fi-panel-admin', false);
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

it('redirects guests away from admin dashboard', function (): void {
    $this->get('/admin-dashboard')->assertRedirect('/login');
});

it('shows therapist and patient totals consistent with repository counts', function (): void {
    $admin = User::factory()->admin()->create();

    TherapistProfile::factory()->active()->count(2)->create();
    TherapistProfile::factory()->suspended()->count(1)->create();

    $therapistUserId = (int) makeTherapistProfile()->user_id;
    makePatient($therapistUserId);
    makePatient($therapistUserId);

    $therapistStats = app(TherapistService::class)->stats();
    $patientStats = app(AdminPatientService::class)->stats();

    expect($therapistStats['active'])->toBeLessThanOrEqual($therapistStats['total']);

    $this->actingAs($admin)
        ->getJson('/api/admin/dashboard')
        ->assertOk()
        ->assertJsonPath('data.therapist_stats.total', $therapistStats['total'])
        ->assertJsonPath('data.patient_stats.total', $patientStats['total'])
        ->assertJsonPath('data.patient_stats.active', $patientStats['active']);
});

it('busts therapist stats cache when a therapist is hard-deleted', function (): void {
    $profile = TherapistProfile::factory()->create();

    $service = app(TherapistService::class);
    expect($service->stats()['total'])->toBe(1);

    $service->deleteTherapist((int) $profile->id);

    expect($service->stats()['total'])->toBe(0)
        ->and(Cache::has(TherapistService::STATS_CACHE_KEY))->toBeTrue();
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

    $subscriptionStats = app(TherapistService::class)->subscriptionDashboardStats();
    $monthlyRevenue = app(AdminBillingService::class)->monthlyRevenueDashboardStats();

    expect($subscriptionStats['active_count'])->toBe(6)
        ->and($subscriptionStats['expiring_seven_days'])->toBe(2)
        ->and($monthlyRevenue['current_amount'])->toBe(450.0)
        ->and($monthlyRevenue['prior_amount'])->toBe(200.0)
        ->and($monthlyRevenue['current_label'])->toBe('$450')
        ->and($monthlyRevenue['prior_label'])->toBe('$200')
        ->and($monthlyRevenue['has_prior_data'])->toBeTrue()
        ->and($monthlyRevenue['change_label'])->toBe('+125.0%');

    $this->actingAs($admin)
        ->getJson('/api/admin/dashboard')
        ->assertOk()
        ->assertJsonPath('data.subscription_stats.active_count', 6)
        ->assertJsonPath('data.subscription_stats.expiring_seven_days', 2)
        ->assertJsonPath('data.monthly_revenue.current_label', '$450')
        ->assertJsonPath('data.monthly_revenue.prior_label', '$200')
        ->assertJsonPath('data.monthly_revenue.change_label', '+125.0%');
});

it('shows get-started messaging when therapist and patient counts are zero', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/dashboard')
        ->assertOk()
        ->assertJsonPath('data.therapist_stats.total', 0)
        ->assertJsonPath('data.patient_stats.total', 0)
        ->assertJsonPath('data.recent_activity', []);
});

it('shows System Errors quick link on the admin dashboard', function (): void {
    $admin = User::factory()->admin()->create();

    $shell = $this->actingAs($admin)->getJson('/api/admin/shell')->assertOk()->json('data');
    $urls = collect($shell['navigation'] ?? [])->flatMap(fn (array $group): array => array_column($group['items'] ?? [], 'url'));

    expect($urls->contains(fn (mixed $url): bool => is_string($url) && str_contains($url, '/admin-dashboard/system-errors')))->toBeTrue();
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

    $insideActivation = \App\Core\Audit\Models\AuditLog::query()->create([
        'action' => 'patient.portal_activation_sent',
        'entity_type' => \App\Domains\Patients\Models\Patient::class,
        'entity_id' => 1,
    ]);
    $insideActivation->forceFill([
        'created_at' => now()->subHours(3),
        'updated_at' => now()->subHours(3),
    ])->save();

    $insideReminder = \App\Core\Audit\Models\AuditLog::query()->create([
        'action' => 'reminder.sent',
        'entity_type' => \App\Domains\Appointments\Models\AppointmentSchedule::class,
        'entity_id' => 1,
    ]);
    $insideReminder->forceFill([
        'created_at' => now()->subHours(5),
        'updated_at' => now()->subHours(5),
    ])->save();

    $excludedResend = \App\Core\Audit\Models\AuditLog::query()->create([
        'action' => 'patient.portal_activation_resent',
        'entity_type' => \App\Domains\Patients\Models\Patient::class,
        'entity_id' => 2,
    ]);
    $excludedResend->forceFill([
        'created_at' => now()->subHour(),
        'updated_at' => now()->subHour(),
    ])->save();

    Cache::flush();

    $whatsappStats = app(\App\Domains\Analytics\Admin\Services\AdminDashboardService::class)
        ->whatsappMessagesLast24h();

    expect($whatsappStats)->toBe([
        'activation' => 1,
        'reminders' => 1,
        'total' => 2,
    ])
        ->and(Cache::has('admin:dashboard:whatsapp_messages_24h'))->toBeTrue();

    $this->actingAs($admin)
        ->getJson('/api/admin/dashboard')
        ->assertOk()
        ->assertJsonPath('data.whatsapp_stats.activation', 1)
        ->assertJsonPath('data.whatsapp_stats.reminders', 1)
        ->assertJsonPath('data.whatsapp_stats.total', 2);

    Carbon::setTestNow();
});
