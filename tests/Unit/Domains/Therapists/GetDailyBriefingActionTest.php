<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Actions\GetDailyBriefingAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

it('returns a calm zeroed briefing for a therapist with no activity', function (): void {
    Carbon::setTestNow('2026-09-12 09:15:00');

    $user = User::factory()->therapist()->create([
        'first_name' => 'Sara',
        'last_name' => 'Haddad',
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'currency' => 'USD',
        'lbp_rate' => 90000,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    // The weekly insight is plan-gated; Basic grants it.
    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => SubscriptionPlan::factory()->create([
            'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
        ])->id,
    ]);

    $user = $user->fresh(['therapistProfile']);

    $briefing = app(GetDailyBriefingAction::class)->execute($user);

    expect($briefing->greeting)->toBe('Welcome back, Dr. Haddad.')
        ->and($briefing->dateLabel)->toContain('Sep')
        ->and($briefing->dateLabel)->toContain('12')
        ->and($briefing->todayAppointmentCount)->toBe(0)
        ->and($briefing->todayAppointments)->toBe([])
        ->and($briefing->followUps)->toBe([])
        ->and($briefing->followUpTotal)->toBe(0)
        ->and($briefing->openCaseCount)->toBe(0)
        ->and($briefing->unreadNotificationCount)->toBe(0)
        ->and($briefing->upcomingWeekCount)->toBe(0)
        ->and($briefing->missedWeekCount)->toBe(0)
        ->and($briefing->insightMessage)->not->toBe('')
        ->and($briefing->monthRevenue)->toBe(0.0)
        ->and($briefing->monthExpenses)->toBe(0.0)
        ->and($briefing->monthNet)->toBe(0.0)
        ->and($briefing->monthRevenueFormatted)->toContain('$');

    Carbon::setTestNow();
});

it('rejects non-therapist users', function (): void {
    $admin = User::factory()->admin()->create();

    app(GetDailyBriefingAction::class)->execute($admin);
})->throws(\InvalidArgumentException::class);
