<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Presenters\PhysioAnalysisPresenter;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => Cache::flush());

/** @param  array<string, mixed>  $features */
function dayPeakTherapist(array $features): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $plan = SubscriptionPlan::factory()->create(['features' => $features]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    return $user;
}

function dayPeakAppointment(User $therapist, string $date, string $time, int $duration, string $status = 'completed'): void
{
    AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'date' => $date,
        'time' => $time,
        'duration' => $duration,
        'status' => $status,
    ]);
}

function dayPeakJune(User $user): AnalyticsFilterData
{
    return new AnalyticsFilterData((int) $user->id, Carbon::parse('2026-06-01')->startOfDay(), Carbon::parse('2026-06-30')->endOfDay());
}

it('spreads each session over the half hours it runs through and averages over the period', function (): void {
    $user = dayPeakTherapist(SubscriptionPlanFeatureCatalog::basicFeatures());
    dayPeakAppointment($user, '2026-06-02', '10:00:00', 60);              // slots 20, 21
    dayPeakAppointment($user, '2026-06-03', '10:15:00', 30);              // 15 min in 20 and 21
    dayPeakAppointment($user, '2026-06-03', '10:00:00', 60, 'cancelled'); // excluded
    dayPeakAppointment($user, '2026-06-04', '23:45:00', 60, 'missed');    // cut at midnight: 15 min in 47
    dayPeakAppointment($user, '2026-06-05', '07:00:00', 30, 'scheduled'); // slot 14
    dayPeakAppointment($user, '2026-07-01', '12:00:00', 60);              // outside the period

    $peak = app(AnalyticsService::class)->getDayPeakHours(dayPeakJune($user));
    $slots = collect($peak['slots'])->keyBy('slot');

    expect($peak['has_data'])->toBeTrue()
        ->and($peak['days'])->toBe(30)
        ->and($peak['slots'])->toHaveCount(48)
        ->and($slots[20]['minutes'])->toBe(45)
        ->and($slots[21]['minutes'])->toBe(45)
        ->and($slots[24]['minutes'])->toBe(0)
        ->and($slots[47]['minutes'])->toBe(15)
        ->and($slots[14]['minutes'])->toBe(30)
        ->and($slots[20]['average'])->toBe(round(45 / 30 / 30, 2))
        ->and($slots[20]['level'])->toBe(5)
        ->and($peak['peak']['start'])->toBe('10:00')
        ->and($peak['first']['start'])->toBe('07:00')
        ->and($peak['last']['end'])->toBe('24:00')
        ->and($peak['busiest']['from_slot'])->toBeLessThanOrEqual(20)
        ->and($peak['busiest']['to_slot'])->toBeGreaterThanOrEqual(21)
        ->and($peak['busiest']['share'])->toBe((int) round(90 / 135 * 100));
});

it('reports no data for a period without sessions', function (): void {
    $user = dayPeakTherapist(SubscriptionPlanFeatureCatalog::basicFeatures());

    $peak = app(AnalyticsService::class)->getDayPeakHours(dayPeakJune($user));

    expect($peak['has_data'])->toBeFalse()
        ->and($peak['peak'])->toBeNull()
        ->and($peak['busiest'])->toBeNull();
});

it('shows the day chart only on plans that grant peak hours', function (): void {
    $basic = dayPeakTherapist(SubscriptionPlanFeatureCatalog::basicFeatures());
    $starter = dayPeakTherapist(SubscriptionPlanFeatureCatalog::starterFeatures());
    dayPeakAppointment($basic, '2026-06-02', '10:00:00', 60);
    dayPeakAppointment($starter, '2026-06-02', '10:00:00', 60);
    $presenter = app(PhysioAnalysisPresenter::class);

    $granted = $presenter->show((int) $basic->id, 'custom', '2026-06-01', '2026-06-30')['charts'];
    $locked = $presenter->show((int) $starter->id, 'custom', '2026-06-01', '2026-06-30')['charts'];

    expect($granted['locked']['dayPeakHours'])->toBeFalse()
        ->and($granted['dayPeakHours']['has_data'])->toBeTrue()
        ->and($locked['locked']['dayPeakHours'])->toBeTrue()
        ->and($locked['dayPeakHours'])->toBe(['has_data' => false]);
});
