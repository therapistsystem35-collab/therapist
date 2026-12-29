<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\MonthlyNeglectedCasesReportService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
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
    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->id,
    ]);

    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => now()->addDays(3)->toDateString(),
        'time' => '10:00:00',
        'status' => AppointmentStatus::Scheduled->value,
    ]);

    app(AppointmentReminderService::class)
        ->arm($appointment, 'test');

    expect($appointment->fresh()->reminder_job_id)->toBeNull();
    expect(AuditLog::query()->where('action', 'reminder.skipped_subscription_lockout')->count())->toBe(1);

    Carbon::setTestNow();
});

it('skips monthly neglected cases report for locked therapists', function (): void {
    $therapist = lockedJobGatingTherapist();
    assignTherapistBasicAutomationPlan($therapist);

    $result = app(MonthlyNeglectedCasesReportService::class)
        ->send(Carbon::now()->startOfMonth()->toImmutable());

    expect($result->dispatched)->toBe(0);

    Carbon::setTestNow();
});
