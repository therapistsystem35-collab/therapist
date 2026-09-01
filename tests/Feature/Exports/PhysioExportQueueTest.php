<?php

declare(strict_types=1);

use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

function physioExportTherapistWithBasicPlan(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    return $therapist;
}

it('queues a physio analytics pdf export on POST', function (): void {
    Queue::fake();

    $therapist = physioExportTherapistWithBasicPlan();

    $response = $this->actingAs($therapist)
        ->post('/physio-dashboard/exports/analytics/pdf', [
            'period' => 'monthly',
        ]);

    $response->assertRedirect();

    Queue::assertPushed(GeneratePhysioExportJob::class);

    expect(PhysioExportRequest::query()->count())->toBe(1);
    expect(AuditLog::query()->where('action', 'physio.export_requested')->exists())->toBeTrue();
});

it('rejects a second concurrent physio export for the same therapist', function (): void {
    Queue::fake();

    $therapist = physioExportTherapistWithBasicPlan();

    PhysioExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $therapist->id,
        'export_type' => PhysioExportType::AnalyticsPdf,
        'payload' => ['period' => 'monthly'],
        'status' => TherapistExportStatus::Generating,
        'requested_at' => now(),
    ]);

    $this->actingAs($therapist)
        ->post('/physio-dashboard/exports/analytics/pdf', ['period' => 'monthly'])
        ->assertRedirect();

    Queue::assertPushed(GeneratePhysioExportJob::class, 0);
});

it('rejects GET requests to physio export routes', function (): void {
    $therapist = physioExportTherapistWithBasicPlan();

    $this->actingAs($therapist)
        ->get('/physio-dashboard/exports/analytics/pdf?period=monthly')
        ->assertMethodNotAllowed();
});
