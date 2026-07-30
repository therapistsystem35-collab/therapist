<?php

declare(strict_types=1);

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('fails stuck pending and generating exports past the runtime threshold', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $stuckPending = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now()->subMinutes(40),
    ]);

    $stuckGenerating = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Generating,
        'requested_at' => now()->subMinutes(40),
        'export_started_at' => now()->subMinutes(38),
    ]);

    $this->artisan('theralink:reconcile-stuck-therapist-exports')->assertExitCode(0);

    $stuckPending->refresh();
    $stuckGenerating->refresh();

    expect($stuckPending->status)->toBe(TherapistExportStatus::Failed)
        ->and($stuckPending->failure_reason)->toBe('Reconciled: export exceeded maximum runtime.')
        ->and($stuckGenerating->status)->toBe(TherapistExportStatus::Failed);

    expect(AuditLog::query()
        ->where('action', 'therapist.export_failed')
        ->where('entity_id', $stuckPending->id)
        ->whereJsonContains('new_values->source', 'reconciliation')
        ->exists())->toBeTrue();

    expect(AuditLog::query()
        ->where('action', 'therapist.export_failed')
        ->where('entity_id', $stuckGenerating->id)
        ->whereJsonContains('new_values->source', 'reconciliation')
        ->exists())->toBeTrue();
});

it('leaves recent pending and generating exports untouched', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $freshPending = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now()->subMinutes(5),
    ]);

    $freshGenerating = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Generating,
        'requested_at' => now()->subMinutes(10),
        'export_started_at' => now()->subMinutes(5),
    ]);

    $this->artisan('theralink:reconcile-stuck-therapist-exports')->assertExitCode(0);

    expect($freshPending->fresh()->status)->toBe(TherapistExportStatus::Pending)
        ->and($freshGenerating->fresh()->status)->toBe(TherapistExportStatus::Generating);

    expect(AuditLog::query()->where('action', 'therapist.export_failed')->count())->toBe(0);
});

it('leaves already-resolved exports untouched regardless of age', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $ready = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Ready,
        'requested_at' => now()->subDays(2),
        'generated_at' => now()->subDays(2),
        'expires_at' => now()->addDay(),
        'r2_path' => 'therapist-exports/fixture.zip',
    ]);

    $this->artisan('theralink:reconcile-stuck-therapist-exports')->assertExitCode(0);

    expect($ready->fresh()->status)->toBe(TherapistExportStatus::Ready);
});
