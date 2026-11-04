<?php

declare(strict_types=1);

use App\Core\Pdf\PdfRenderer;
use App\Domains\Exports\Actions\GenerateTherapistExportAction;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GenerateTherapistExportJob;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientRecordPrintProps;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

it('increases progress_percent monotonically across patients and only reaches 100 once ready', function (): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    Patient::factory()->count(3)->create(['therapist_id' => $therapist->id]);

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    $progressSnapshots = [];

    // Captures progress_percent as it stood immediately before each patient was
    // processed, then delegates to the real implementation so the export still
    // completes normally.
    $this->mock(ExportPatientRecordAction::class, function ($mock) use (&$progressSnapshots, $request): void {
        $mock->shouldReceive('execute')
            ->andReturnUsing(function (...$args) use (&$progressSnapshots, $request) {
                $progressSnapshots[] = $request->fresh()->progress_percent;

                return (new ExportPatientRecordAction(app(PdfRenderer::class), app(PatientRecordPrintProps::class)))->execute(...$args);
            });
    });

    app(GenerateTherapistExportAction::class)->execute($request);

    $request->refresh();

    // Progress is throttled (first patient + end of chunk / every N). With 3
    // patients in one chunk: save after #1 and after #3 — mid-loop snapshots
    // therefore rise once, then hold until the final Ready=100 write.
    expect($progressSnapshots)->toHaveCount(3)
        ->and($progressSnapshots[0])->toBe(0)
        ->and($progressSnapshots[1])->toBeGreaterThan($progressSnapshots[0])
        ->and($progressSnapshots[2])->toBe($progressSnapshots[1])
        ->and($progressSnapshots[2])->toBeLessThan(100);

    expect($request->status)->toBe(TherapistExportStatus::Ready)
        ->and($request->progress_percent)->toBe(100);
});

it('records total_patients, patients_processed, and export_started_at as the export runs', function (): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    Patient::factory()->count(3)->create(['therapist_id' => $therapist->id]);

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    $processedSnapshots = [];

    $this->mock(ExportPatientRecordAction::class, function ($mock) use (&$processedSnapshots, $request): void {
        $mock->shouldReceive('execute')
            ->andReturnUsing(function (...$args) use (&$processedSnapshots, $request) {
                $processedSnapshots[] = $request->fresh()->patients_processed;

                return (new ExportPatientRecordAction(app(PdfRenderer::class), app(PatientRecordPrintProps::class)))->execute(...$args);
            });
    });

    app(GenerateTherapistExportAction::class)->execute($request);

    $request->refresh();

    // patients_processed persists on the same throttle as progress_percent
    // (after #1 and end of chunk), so the mid-loop read before #3 still sees 1.
    expect($processedSnapshots)->toBe([0, 1, 1])
        ->and($request->total_patients)->toBe(3)
        ->and($request->patients_processed)->toBe(3)
        ->and($request->export_started_at)->not->toBeNull()
        ->and($request->export_started_at->isPast())->toBeTrue();
});

it('retains the last reached progress_percent when the export job fails partway through, rather than resetting', function (): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    Patient::factory()->count(3)->create(['therapist_id' => $therapist->id]);

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    $callCount = 0;

    $this->mock(ExportPatientRecordAction::class, function ($mock) use (&$callCount): void {
        $mock->shouldReceive('execute')
            ->andReturnUsing(function (...$args) use (&$callCount) {
                $callCount++;

                if ($callCount === 2) {
                    throw new RuntimeException('Induced failure for test.');
                }

                return (new ExportPatientRecordAction(app(PdfRenderer::class), app(PatientRecordPrintProps::class)))->execute(...$args);
            });
    });

    app()->call([new GenerateTherapistExportJob($request->id), 'handle']);

    $request->refresh();

    expect($request->status)->toBe(TherapistExportStatus::Failed)
        ->and($request->progress_percent)->not->toBeNull()
        ->and($request->progress_percent)->toBeGreaterThan(0)
        ->and($request->progress_percent)->toBeLessThan(100)
        ->and($request->failure_reason)->not->toBeNull();
});
