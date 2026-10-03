<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('keeps currencies separate excludes cancelled appointments and computes send success', function (): void {
    $plan = SubscriptionPlan::factory()->create(['is_free_trial' => false]);
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create(['subscription_ends_at' => now()->addMonth()]);
    $subscription = Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);
    Payment::factory()->paid()->create(['subscription_id' => $subscription->id, 'payment_provider' => 'whish', 'currency' => 'USD', 'amount' => 40]);
    Payment::factory()->paid()->create(['subscription_id' => $subscription->id, 'payment_provider' => 'whish', 'currency' => 'LBP', 'amount' => 900000]);
    Payment::factory()->refunded()->create(['subscription_id' => $subscription->id, 'payment_provider' => 'whish', 'currency' => 'USD', 'amount' => 5]);
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $kept = AppointmentSchedule::factory()->scheduled()->create(['therapist_id' => $therapist->id, 'patient_id' => $patient->id, 'date' => now()->toDateString()]);
    AppointmentSchedule::factory()->create(['therapist_id' => $therapist->id, 'patient_id' => $patient->id, 'date' => now()->toDateString(), 'status' => 'cancelled']);
    AuditLog::query()->create(['action' => 'reminder.sent', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $kept->id, 'new_values' => ['channel' => 'whatsapp']]);
    AuditLog::query()->create(['action' => 'reminder.failed_final', 'entity_type' => AppointmentSchedule::class, 'entity_id' => $kept->id, 'new_values' => ['failure_reason' => 'provider_rejected']]);

    $filter = app(AdminAnalyticsService::class)->buildFilter('30_days', therapistId: $therapist->id);
    $raw = app(IAdminAnalyticsRepository::class)->overview($filter);

    expect($raw['current_state']['paying_subscriptions'])->toBe(1)
        ->and($raw['current']['appointments'])->toBe(1)
        ->and($raw['current']['reminders_sent'])->toBe(1)
        ->and($raw['current']['send_success_rate'])->toBe(50.0)
        ->and(collect($raw['current']['revenue'])->pluck('currency')->all())->toEqualCanonicalizing(['USD', 'LBP'])
        ->and(collect($raw['current']['average_revenue'])->pluck('amount', 'currency')->all())->toBe([
            'LBP' => 900000.0,
            'USD' => 40.0,
        ])
        ->and($raw['current']['refunds'])->toBe([
            ['currency' => 'USD', 'amount' => 5.0],
        ]);
});

it('excludes soft-deleted patient rows and patient users', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    Patient::factory()->create(['therapist_id' => $therapist->id]);
    $deletedRow = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $deletedRow->delete();
    $deletedUserRow = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $deletedUserRow->user->delete();

    $filter = app(AdminAnalyticsService::class)->buildFilter('30_days', therapistId: $therapist->id);
    $raw = app(IAdminAnalyticsRepository::class)->overview($filter);

    expect($raw['current']['patients'])->toBe(1)
        ->and($raw['current']['new_patients'])->toBe(1);
});

it('uses a constant overview query count as rows grow', function (): void {
    $repository = app(IAdminAnalyticsRepository::class);
    $filter = app(AdminAnalyticsService::class)->buildFilter('30_days');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $repository->overview($filter);
    $emptyCount = count(DB::getQueryLog());

    Patient::factory()->count(12)->create();

    DB::flushQueryLog();
    $repository->overview($filter);
    $grownCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($grownCount)->toBe($emptyCount);
});
