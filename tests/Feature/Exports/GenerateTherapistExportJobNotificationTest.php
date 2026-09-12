<?php

declare(strict_types=1);

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GenerateTherapistExportJob;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

it('sends an export_ready notification carrying a working download link, sent from an admin not the therapist', function (): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app()->call([new GenerateTherapistExportJob($request->id), 'handle']);

    $request->refresh();
    expect($request->status)->toBe(TherapistExportStatus::Ready);

    $notification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'export_ready')
        ->sole();

    $expectedUrl = route('filament.admin.therapist-exports.download', $request);
    expect($notification->metadata['action_url'] ?? null)->toBe($expectedUrl);

    // The link must actually resolve to the real download route, not a dead end.
    $response = $this->actingAs($admin)->get($expectedUrl);
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain($request->r2_path);

    expect($notification->fromUser)->not->toBeNull();
    expect($notification->fromUser->id)->not->toBe($therapist->id);
    expect(\App\Domains\Users\Presenters\UserNamePresenter::format($notification->fromUser))->not->toBe(\App\Domains\Users\Presenters\UserNamePresenter::format($therapist));
    expect($notification->fromUser->isAdmin())->toBeTrue();
});

it('sends an export_failed notification sent from an admin not the therapist', function (): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    Patient::factory()->create(['therapist_id' => $therapist->id]);

    $this->mock(ExportPatientRecordAction::class, function ($mock): void {
        $mock->shouldReceive('execute')->andThrow(new RuntimeException('Induced failure for test.'));
    });

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app()->call([new GenerateTherapistExportJob($request->id), 'handle']);

    $request->refresh();
    expect($request->status)->toBe(TherapistExportStatus::Failed);

    $notification = Notification::query()
        ->where('to_user_id', $admin->id)
        ->where('type', 'export_failed')
        ->sole();

    expect($notification->fromUser)->not->toBeNull();
    expect($notification->fromUser->id)->not->toBe($therapist->id);
    expect(\App\Domains\Users\Presenters\UserNamePresenter::format($notification->fromUser))->not->toBe(\App\Domains\Users\Presenters\UserNamePresenter::format($therapist));
    expect($notification->fromUser->isAdmin())->toBeTrue();
});
