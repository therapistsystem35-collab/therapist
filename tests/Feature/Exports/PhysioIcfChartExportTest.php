<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Support\EncryptedId;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** @return array{therapist: User, patient: Patient, case: Injury, chart: IcfChart} */
function icfExportSetup(): array
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $plan = SubscriptionPlan::factory()->create(['features' => SubscriptionPlanFeatureCatalog::basicFeatures()]);
    Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);

    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $case = Injury::factory()->forPatient($patient)->create();
    $chart = IcfChart::query()->create([
        'injury_id' => $case->id,
        'chart_date' => '2026-12-01',
        'items' => [['id' => 'a', 'box' => 'activities', 'text' => 'Climbing stairs', 'qualifier' => 3, 'polarity' => null, 'code' => null, 'source' => null]],
    ]);

    return compact('therapist', 'patient', 'case', 'chart');
}

/** @return array<string, string> */
function icfExportPayload(Patient $patient, Injury $case, IcfChart $chart): array
{
    return [
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
        'chart_id' => EncryptedId::encode((int) $chart->id),
    ];
}

it('queues an ICF chart PDF of the therapist\'s own chart', function (): void {
    Queue::fake();
    ['therapist' => $therapist, 'patient' => $patient, 'case' => $case, 'chart' => $chart] = icfExportSetup();
    $payload = icfExportPayload($patient, $case, $chart);

    $this->actingAs($therapist)
        ->postJson('/physio-dashboard/exports/icf-chart', $payload)
        ->assertOk()
        ->assertJson(['status' => 'queued', 'title' => 'ICF chart PDF queued']);

    $request = PhysioExportRequest::query()->sole();
    expect($request->export_type)->toBe(PhysioExportType::IcfChartPdf)
        ->and($request->payload)->toBe($payload);
    Queue::assertPushed(GeneratePhysioExportJob::class, 1);
});

it('refuses a chart of another case and a case of another therapist', function (): void {
    Queue::fake();
    ['therapist' => $therapist, 'patient' => $patient, 'case' => $case, 'chart' => $chart] = icfExportSetup();
    $otherCase = Injury::factory()->forPatient($patient)->create();

    $this->actingAs($therapist)
        ->postJson('/physio-dashboard/exports/icf-chart', icfExportPayload($patient, $otherCase, $chart))
        ->assertNotFound();

    ['therapist' => $stranger] = icfExportSetup();
    $this->actingAs($stranger)
        ->postJson('/physio-dashboard/exports/icf-chart', icfExportPayload($patient, $case, $chart))
        ->assertForbidden();

    expect(PhysioExportRequest::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('renders the chart and stores the PDF', function (): void {
    Storage::fake('r2');
    ['therapist' => $therapist, 'patient' => $patient, 'case' => $case, 'chart' => $chart] = icfExportSetup();

    $request = PhysioExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $therapist->id,
        'export_type' => PhysioExportType::IcfChartPdf,
        'payload' => icfExportPayload($patient, $case, $chart),
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app()->call([new GeneratePhysioExportJob($request->id), 'handle']);

    $request->refresh();
    expect($request->status)->toBe(TherapistExportStatus::Ready)
        ->and($request->file_name)->toBe('icf-chart-'.$case->id.'-2026-12-01.pdf')
        ->and(Storage::disk('r2')->allFiles())->toHaveCount(1);
    $calls = array_values(array_filter(app(IRenderer::class)->rendered(), static fn (array $call): bool => $call['kind'] === 'pdf'));
    $call = end($calls);
    expect($call['template'])->toBe('icf-chart')
        ->and($call['props']['chart']['items'][0]['text'])->toBe('Climbing stairs')
        ->and($call['props']['comparedWith'])->toBeNull();
});
