<?php

declare(strict_types=1);

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GenerateTherapistExportJob;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('shows no export status when none exists and enables the button', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('exportStatus', null);
});

it('requests an export, creates a pending row, and dispatches the job onto the exports queue', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('confirmExportTherapist')
        ->assertSet('exportStatus', TherapistExportStatus::Pending->value);

    $request = TherapistExportRequest::query()->where('therapist_id', $profile->user_id)->sole();

    expect($request->status)->toBe(TherapistExportStatus::Pending)
        ->and($request->requested_by)->toBe($admin->id);

    Queue::assertPushed(GenerateTherapistExportJob::class, function (GenerateTherapistExportJob $job) use ($request): bool {
        return $job->therapistExportRequestId === $request->id
            && $job->connection === 'exports'
            && $job->queue === 'exports';
    });

    expect(AuditLog::query()->where('action', 'therapist.export_requested')->exists())->toBeTrue();
});

it('disables duplicate requests while one is already pending or generating', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    TherapistExportRequest::create([
        'therapist_id' => $profile->user_id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Generating,
        'requested_at' => now(),
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('exportStatus', TherapistExportStatus::Generating->value)
        ->call('confirmExportTherapist')
        ->assertSet('exportStatus', TherapistExportStatus::Generating->value);

    // Still exactly one row — the duplicate attempt did not create a second request.
    expect(TherapistExportRequest::query()->where('therapist_id', $profile->user_id)->count())->toBe(1);

    Queue::assertNotPushed(GenerateTherapistExportJob::class);
});

it('allows a new export once the previous one is ready, failed, or expired', function (string $priorStatus): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    TherapistExportRequest::create([
        'therapist_id' => $profile->user_id,
        'requested_by' => $admin->id,
        'status' => $priorStatus,
        'requested_at' => now()->subDay(),
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->call('confirmExportTherapist')
        ->assertSet('exportStatus', TherapistExportStatus::Pending->value);

    expect(TherapistExportRequest::query()->where('therapist_id', $profile->user_id)->count())->toBe(2);

    Queue::assertPushed(GenerateTherapistExportJob::class, 1);
})->with([
    'ready' => [TherapistExportStatus::Ready->value],
    'failed' => [TherapistExportStatus::Failed->value],
    'expired' => [TherapistExportStatus::Expired->value],
]);

it('renders the live progress element with patients-done count and eta while the export is generating', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    TherapistExportRequest::create([
        'therapist_id' => $profile->user_id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Generating,
        'requested_at' => now(),
        'progress_percent' => 42,
        'current_step' => 'Processing patient 4 of 18',
        'patients_processed' => 4,
        'total_patients' => 18,
        'export_started_at' => now()->subMinutes(2),
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('exportProgressPercent', 42)
        ->assertSet('exportCurrentStep', 'Processing patient 4 of 18')
        ->assertSet('exportPatientsProcessed', 4)
        ->assertSet('exportTotalPatients', 18)
        ->assertSeeHtml('wire:poll.3s.keep-alive="refreshExportStatus"')
        ->assertSee('42%')
        ->assertSee('Processing patient 4 of 18')
        ->assertSee('4 of 18 patients done')
        ->assertSee('min remaining');
});

it('shows a queued message (not the percent detail) and still polls while a request is only pending', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    TherapistExportRequest::create([
        'therapist_id' => $profile->user_id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSeeHtml('wire:poll.3s.keep-alive="refreshExportStatus"')
        ->assertSee('Queued')
        ->assertDontSee('Processing patient');
});

it('shows no eta before the first patient has finished processing', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    TherapistExportRequest::create([
        'therapist_id' => $profile->user_id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Generating,
        'requested_at' => now(),
        'progress_percent' => 0,
        'current_step' => 'Starting export...',
        'patients_processed' => 0,
        'total_patients' => 10,
        'export_started_at' => now(),
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertSet('exportEtaSeconds', null)
        ->assertSee('Estimating…');
});

it('hides the percent detail and stops updating once the export is ready', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    TherapistExportRequest::create([
        'therapist_id' => $profile->user_id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Ready,
        'requested_at' => now()->subHour(),
        'generated_at' => now(),
        'expires_at' => now()->addHours(48),
        'progress_percent' => 100,
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertDontSee('Processing patient');
});

it('hides the percent detail once the export has failed', function (): void {
    $admin = User::factory()->admin()->create();
    $profile = TherapistProfile::factory()->create();

    TherapistExportRequest::create([
        'therapist_id' => $profile->user_id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Failed,
        'requested_at' => now()->subHour(),
        'progress_percent' => 33,
        'failure_reason' => 'Induced failure for test.',
    ]);

    $this->actingAs($admin);

    Livewire::withQueryParams(['therapist_id' => encrypt($profile->id)])
        ->test(TherapistDetails::class)
        ->assertDontSee('Processing patient');
});
