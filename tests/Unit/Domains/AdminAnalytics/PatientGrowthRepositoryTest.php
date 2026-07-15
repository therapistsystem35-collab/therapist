<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\AdminAnalytics\Interface\Repositories\IPatientGrowthRepository;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

it('counts new patient accounts in a date range using created_at only', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-07-15 12:00:00'));

    $therapist = User::factory()->therapist()->create();
    $patientUser = User::factory()->patient()->create();

    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'created_at' => now()->subDays(3),
    ]);

    $oldPatientUser = User::factory()->patient()->create();
    Patient::factory()->create([
        'user_id' => $oldPatientUser->id,
        'therapist_id' => $therapist->id,
        'created_at' => now()->subMonths(3),
    ]);

    $repo = app(IPatientGrowthRepository::class);
    $count = $repo->countNewInRange(now()->startOfMonth(), now()->endOfMonth());

    expect($count)->toBe(1);

    Carbon::setTestNow();
});
