<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

function physioJobTherapistWithBasicPlan(): User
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

it('sends an export_ready notification with a working physio download link', function (): void {
    Storage::fake('r2');

    $therapist = physioJobTherapistWithBasicPlan();

    $request = PhysioExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $therapist->id,
        'export_type' => PhysioExportType::UnbookedPatientsXlsx,
        'payload' => [],
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app()->call([new GeneratePhysioExportJob($request->id), 'handle']);

    $request->refresh();
    expect($request->status)->toBe(TherapistExportStatus::Ready);
    expect($request->r2_path)->not->toBeNull();

    $notification = Notification::query()
        ->where('to_user_id', $therapist->id)
        ->where('type', 'export_ready')
        ->sole();

    $expectedUrl = route('filament.physio.exports.download', $request);
    expect($notification->metadata['action_url'] ?? null)->toBe($expectedUrl);

    Storage::disk('r2')->put((string) $request->r2_path, 'xlsx-bytes');

    $response = $this->actingAs($therapist)->get($expectedUrl);
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain((string) $request->r2_path);
});

it('sends an export_failed notification when generation fails', function (): void {
    Storage::fake('r2');

    $therapist = physioJobTherapistWithBasicPlan();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    $this->mock(ExportPatientRecordAction::class, function ($mock): void {
        $mock->shouldReceive('execute')->andThrow(new RuntimeException('Induced failure for test.'));
    });

    $request = PhysioExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $therapist->id,
        'export_type' => PhysioExportType::PatientRecordPdf,
        'payload' => [
            'patient_id' => EncryptedId::encode($patient->id),
            'sections' => ['personal_info'],
        ],
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app()->call([new GeneratePhysioExportJob($request->id), 'handle']);

    $request->refresh();
    expect($request->status)->toBe(TherapistExportStatus::Failed);

    $notification = Notification::query()
        ->where('to_user_id', $therapist->id)
        ->where('type', 'export_failed')
        ->sole();

    expect($notification->message)->toContain('Patient record PDF');
});
