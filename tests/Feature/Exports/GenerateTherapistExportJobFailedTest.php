<?php

declare(strict_types=1);

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GenerateTherapistExportJob;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Notifications\Models\Notification;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('marks a stuck generating export as failed when the job-level failed() callback fires', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Generating,
        'requested_at' => now()->subMinutes(35),
        'export_started_at' => now()->subMinutes(35),
    ]);

    (new GenerateTherapistExportJob($request->id))->failed(new RuntimeException('Simulated queue-worker timeout kill.'));

    $request->refresh();
    expect($request->status)->toBe(TherapistExportStatus::Failed)
        ->and($request->failure_reason)->toContain('Simulated queue-worker timeout kill.');

    expect(AuditLog::query()->where('action', 'therapist.export_failed')->where('entity_id', $request->id)->count())->toBe(1);

    $notification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'export_failed')
        ->sole();

    expect($notification)->not->toBeNull();
});

it('does not clobber an export that already resolved before failed() is reached', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Ready,
        'requested_at' => now()->subMinutes(35),
        'generated_at' => now(),
        'expires_at' => now()->addDays(2),
        'r2_path' => 'therapist-exports/fixture.zip',
    ]);

    (new GenerateTherapistExportJob($request->id))->failed(new RuntimeException('Should be ignored.'));

    $request->refresh();
    expect($request->status)->toBe(TherapistExportStatus::Ready);
    expect(AuditLog::query()->where('action', 'therapist.export_failed')->where('entity_id', $request->id)->count())->toBe(0);
});
