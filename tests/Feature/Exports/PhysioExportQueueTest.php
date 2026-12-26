<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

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

/**
 * @return array{path: string, payload: array<string, mixed>}
 */
function physioExportPostRequestFor(User $therapist, PhysioExportType $type): array
{
    return match ($type) {
        PhysioExportType::AnalyticsPdf => [
            'path' => '/physio-dashboard/exports/analytics/pdf',
            'payload' => ['period' => 'monthly'],
        ],
        PhysioExportType::AnalyticsXlsx => [
            'path' => '/physio-dashboard/exports/analytics/xlsx',
            'payload' => ['period' => 'monthly'],
        ],
        PhysioExportType::UnbookedPatientsXlsx => [
            'path' => '/physio-dashboard/exports/unbooked-patients',
            'payload' => [],
        ],
        PhysioExportType::IncomeStatementPdf => [
            'path' => '/physio-dashboard/exports/income-statement',
            'payload' => ['period' => 'monthly', 'currency' => 'USD'],
        ],
        PhysioExportType::PatientRecordPdf,
        PhysioExportType::CaseReportPdf => physioExportPatientRequestFor($therapist, $type),
    };
}

/**
 * @return array{path: string, payload: array<string, mixed>}
 */
function physioExportPatientRequestFor(User $therapist, PhysioExportType $type): array
{
    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->id,
    ]);

    if ($type === PhysioExportType::PatientRecordPdf) {
        return [
            'path' => '/physio-dashboard/exports/patient-record',
            'payload' => [
                'patient_id' => EncryptedId::encode((int) $patient->id),
                'sections' => ['personal_info'],
            ],
        ];
    }

    $case = Injury::factory()->forPatient($patient)->create();

    return [
        'path' => '/physio-dashboard/exports/case-report',
        'payload' => [
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
            'sections' => ['cases'],
        ],
    ];
}

/**
 * @return array{title: ?string, body: ?string}
 */
function physioExportNotificationPayload(): array
{
    $status = (string) session('status', '');

    if ($status === '' || ! str_contains($status, ': ')) {
        return ['title' => null, 'body' => null];
    }

    [$title, $body] = explode(': ', $status, 2);

    return ['title' => $title, 'body' => $body];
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

it('uses type-aware queued toast copy for physio exports', function (PhysioExportType $type): void {
    Queue::fake();

    $therapist = physioExportTherapistWithBasicPlan();
    ['path' => $path, 'payload' => $payload] = physioExportPostRequestFor($therapist, $type);

    $this->actingAs($therapist)
        ->post($path, $payload)
        ->assertRedirect();

    $notification = physioExportNotificationPayload();

    expect($notification['title'] ?? null)->toBe($type->label().' queued')
        ->and($notification['body'] ?? null)->toBe("We'll add a Download notification to your bell menu when it's ready.")
        ->and(PhysioExportRequest::query()->where('export_type', $type->value)->exists())->toBeTrue();
})->with([
    'analytics pdf' => [PhysioExportType::AnalyticsPdf],
    'analytics excel' => [PhysioExportType::AnalyticsXlsx],
    'mid-treatment patients excel' => [PhysioExportType::UnbookedPatientsXlsx],
    'patient record pdf' => [PhysioExportType::PatientRecordPdf],
    'case report pdf' => [PhysioExportType::CaseReportPdf],
    'income statement pdf' => [PhysioExportType::IncomeStatementPdf],
]);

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

it('returns json when a physio export is queued over xhr', function (): void {
    Queue::fake();

    $therapist = physioExportTherapistWithBasicPlan();

    $this->actingAs($therapist)
        ->postJson('/physio-dashboard/exports/analytics/pdf', ['period' => 'monthly'])
        ->assertOk()
        ->assertJson([
            'status' => 'queued',
            'title' => 'Analytics PDF queued',
            'body' => "We'll add a Download notification to your bell menu when it's ready.",
        ]);

    Queue::assertPushed(GeneratePhysioExportJob::class);
});

it('returns json already_in_progress without queueing a second xhr export', function (): void {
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
        ->postJson('/physio-dashboard/exports/analytics/pdf', ['period' => 'monthly'])
        ->assertOk()
        ->assertJsonPath('status', 'already_in_progress')
        ->assertJsonPath('title', 'Export already in progress');

    Queue::assertPushed(GeneratePhysioExportJob::class, 0);
});

/**
 * One patient user linked to two therapists: the acting therapist's file, and a case
 * the other therapist opened for the same person.
 *
 * @return array{patient: Patient, foreignCase: Injury, foreignSession: WorkoutSession}
 */
function physioExportSharedPatientWithForeignCase(User $therapist): array
{
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);
    $otherTherapist = User::factory()->therapist()->create();
    $otherFile = Patient::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $otherTherapist->id,
    ]);
    $foreignCase = Injury::factory()->forPatient($otherFile)->create();
    $foreignSession = WorkoutSession::factory()->create([
        'injury_id' => $foreignCase->id,
        'therapist_id' => $otherTherapist->id,
    ]);

    return compact('patient', 'foreignCase', 'foreignSession');
}

it('refuses to queue a case export for another therapist\'s case of a shared patient', function (string $path): void {
    Queue::fake();

    $therapist = physioExportTherapistWithBasicPlan();
    ['patient' => $patient, 'foreignCase' => $case, 'foreignSession' => $session] = physioExportSharedPatientWithForeignCase($therapist);

    $this->actingAs($therapist)
        ->postJson($path, [
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
            'session_id' => EncryptedId::encode((int) $session->id),
            'sections' => ['cases'],
        ])
        ->assertForbidden();

    Queue::assertPushed(GeneratePhysioExportJob::class, 0);
    expect(PhysioExportRequest::query()->count())->toBe(0);
})->with([
    'case report' => ['/physio-dashboard/exports/case-report'],
    'exercise program' => ['/physio-dashboard/exports/exercise-program'],
]);

it('fails a queued case report whose case was opened by another therapist', function (): void {
    Storage::fake('r2');

    $therapist = physioExportTherapistWithBasicPlan();
    ['patient' => $patient, 'foreignCase' => $case] = physioExportSharedPatientWithForeignCase($therapist);

    $request = PhysioExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $therapist->id,
        'export_type' => PhysioExportType::CaseReportPdf,
        'payload' => [
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'case_id' => EncryptedId::encode((int) $case->id),
            'sections' => ['cases'],
        ],
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app()->call([new GeneratePhysioExportJob($request->id), 'handle']);

    expect($request->refresh()->status)->toBe(TherapistExportStatus::Failed)
        ->and($request->r2_path)->toBeNull()
        ->and(Storage::disk('r2')->allFiles())->toBe([]);
});

it('rejects GET requests to physio export routes', function (): void {
    $therapist = physioExportTherapistWithBasicPlan();

    $this->actingAs($therapist)
        ->get('/physio-dashboard/exports/analytics/pdf?period=monthly')
        ->assertMethodNotAllowed();
});
