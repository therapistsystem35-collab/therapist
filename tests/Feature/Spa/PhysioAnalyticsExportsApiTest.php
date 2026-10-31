<?php

declare(strict_types=1);

use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

function physioAnalyticsFixture(): User
{
    $therapist = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => now()->addDays(30),
        'currency' => 'USD',
    ]);

    return $therapist;
}

it('requires authentication for analytics and income endpoints', function (): void {
    $this->getJson('/api/physio/analytics/summary')->assertUnauthorized();
    $this->getJson('/api/physio/income-statement')->assertUnauthorized();
});

it('returns physio analytics summary and charts for an authenticated therapist', function (): void {
    $therapist = physioAnalyticsFixture();

    $this->actingAs($therapist)
        ->getJson('/api/physio/analytics/summary?period=monthly')
        ->assertOk()
        ->assertJsonPath('data.period', 'monthly')
        ->assertJsonStructure([
            'data' => [
                'metric_access',
                'exports_enabled',
                'stat_cards',
            ],
        ]);

    $this->actingAs($therapist)
        ->getJson('/api/physio/analytics/charts?period=monthly')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'appointments_by_status',
                'locked',
            ],
        ]);
});

it('returns income statement data and queues income pdf export', function (): void {
    Queue::fake();
    $therapist = physioAnalyticsFixture();

    $this->actingAs($therapist)
        ->getJson('/api/physio/income-statement?period=monthly&currency=USD')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'total_revenue',
                'total_expenses',
                'net_profit',
                'series',
            ],
        ]);

    $this->actingAs($therapist)
        ->postJson('/api/physio/exports/income_statement_pdf', [
            'period' => 'monthly',
            'currency' => 'USD',
        ])
        ->assertAccepted()
        ->assertJsonPath('status', 'queued');

    expect(PhysioExportRequest::query()->where('therapist_id', $therapist->id)->exists())->toBeTrue();
});

it('queues appointment pdf exports for the calendar', function (): void {
    Queue::fake();
    $therapist = physioAnalyticsFixture();

    $this->actingAs($therapist)
        ->postJson('/api/physio/exports/appointments_day_pdf', [
            'year' => (int) now()->year,
            'month' => (int) now()->month,
            'day' => (int) now()->day,
        ])
        ->assertAccepted()
        ->assertJsonPath('status', 'queued');
});

it('hides analytics from non-therapist roles', function (): void {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/physio/analytics/summary')
        ->assertForbidden();

    expect(class_exists(Transaction::class))->toBeTrue();
});
