<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

function lockedJobGatingTherapist(): User
{
    Carbon::setTestNow('2026-06-22 10:00:00');

    $user = User::factory()->therapist()->create([
        'is_active' => true,
        'phone' => '+96170123456',
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->subDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS)->subHour(),
    ]);

    return $user->fresh(['therapistProfile']);
}

it('skips appointment reminder arming for locked therapists', function (): void {
    $therapist = lockedJobGatingTherapist();
    assignTherapistBasicAutomationPlan($therapist);
    $patient = \App\Domains\Patients\Models\Patient::factory()->create([
        'therapist_id' => $therapist->id,
    ]);

    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => now()->addDays(3)->toDateString(),
        'time' => '10:00:00',
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    app(\App\Domains\Appointments\Interface\Services\IAppointmentReminderService::class)
        ->arm($appointment, 'test');

    expect($appointment->fresh()->reminder_job_id)->toBeNull();
    expect(AuditLog::query()->where('action', 'reminder.skipped_subscription_lockout')->count())->toBe(1);

    Carbon::setTestNow();
});

it('skips monthly neglected cases report for locked therapists', function (): void {
    $therapist = lockedJobGatingTherapist();
    assignTherapistBasicAutomationPlan($therapist);

    $result = app(\App\Domains\Patients\Interface\Services\IMonthlyNeglectedCasesReportService::class)
        ->send(Carbon::now()->startOfMonth()->toImmutable());

    expect($result->sent)->toBe(0);

    Carbon::setTestNow();
});

it('mounts ai widget only when addon access is granted', function (): void {
    config([
        'ai-assistant.enabled' => true,
        'ai-assistant.require_addon' => true,
    ]);

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $response = $this->actingAs($user)->get('/physio-dashboard');
    $response->assertOk();
    expect($response->getContent())->not->toContain('x-persist="ai-assistant-widget"');

    $catalog = AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        [
            'name' => 'AI Assistant',
            'price' => 15.00,
            'is_active' => true,
        ],
    );

    $addon = TherapistAddon::query()->create([
        'therapist_id' => $user->id,
        'addon_catalog_id' => $catalog->id,
        'status' => AddonStatus::Active,
        'auto_renew' => true,
        'started_at' => now(),
        'current_period_ends_at' => now()->addMonth(),
        'activated_by' => $user->id,
    ]);

    $addon->payments()->create([
        'amount' => 15.00,
        'currency' => 'USD',
        'payment_provider' => 'manual',
        'status' => PaymentStatus::Paid,
        'paid_at' => now(),
    ]);

    $response = $this->actingAs($user)->get('/physio-dashboard');
    $response->assertOk();
    expect($response->getContent())->toContain('x-persist="ai-assistant-widget"');
});
