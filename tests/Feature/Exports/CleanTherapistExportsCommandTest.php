<?php

declare(strict_types=1);

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

it('deletes the r2 object and expires rows past their expires_at', function (): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    Storage::disk('r2')->put('therapist-exports/1/expired.zip', 'zip-bytes');

    $expired = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Ready,
        'requested_at' => now()->subDays(3),
        'generated_at' => now()->subDays(3),
        'expires_at' => now()->subDay(),
        'r2_path' => 'therapist-exports/1/expired.zip',
    ]);

    $this->artisan('theralink:clean-therapist-exports')->assertExitCode(0);

    $expired->refresh();

    expect($expired->status)->toBe(TherapistExportStatus::Expired)
        ->and($expired->r2_path)->toBeNull();

    Storage::disk('r2')->assertMissing('therapist-exports/1/expired.zip');

    expect(AuditLog::query()->where('action', 'therapist.export_expired')->where('entity_id', $expired->id)->exists())->toBeTrue();
});

it('leaves non-expired ready rows and their r2 objects untouched', function (): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    Storage::disk('r2')->put('therapist-exports/1/still-good.zip', 'zip-bytes');

    $stillGood = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Ready,
        'requested_at' => now()->subHour(),
        'generated_at' => now()->subHour(),
        'expires_at' => now()->addHours(40),
        'r2_path' => 'therapist-exports/1/still-good.zip',
    ]);

    $this->artisan('theralink:clean-therapist-exports')->assertExitCode(0);

    $stillGood->refresh();

    expect($stillGood->status)->toBe(TherapistExportStatus::Ready)
        ->and($stillGood->r2_path)->toBe('therapist-exports/1/still-good.zip');

    Storage::disk('r2')->assertExists('therapist-exports/1/still-good.zip');
});

it('continues cleaning other rows when one row\'s r2 deletion fails', function (): void {
    Storage::fake('r2');

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    // No object actually put on the fake disk for this path — Storage::delete()
    // on a fake disk for a missing file does not throw, so instead simulate a
    // hard failure by pointing r2_path at something Storage::exists() will choke
    // on: a non-string-safe value isn't possible via Eloquent, so we simulate
    // the failure path by swapping in a disk that throws on exists().
    $brokenPath = 'therapist-exports/1/broken.zip';
    $broken = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Ready,
        'requested_at' => now()->subDays(3),
        'generated_at' => now()->subDays(3),
        'expires_at' => now()->subDay(),
        'r2_path' => $brokenPath,
    ]);

    $healthyPath = 'therapist-exports/1/healthy.zip';
    Storage::disk('r2')->put($healthyPath, 'zip-bytes');
    $healthy = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Ready,
        'requested_at' => now()->subDays(3),
        'generated_at' => now()->subDays(3),
        'expires_at' => now()->subDay(),
        'r2_path' => $healthyPath,
    ]);

    // Fake disk that throws on exists() for the broken row's path only,
    // proxying everything else to the real fake disk.
    Storage::set('r2', new class(Storage::disk('r2'), $brokenPath) extends \Illuminate\Filesystem\FilesystemAdapter {
        public function __construct(private \Illuminate\Filesystem\FilesystemAdapter $inner, private string $failingPath)
        {
            parent::__construct($inner->getDriver(), $inner->getAdapter(), $inner->getConfig());
        }

        public function exists($path): bool
        {
            if ($path === $this->failingPath) {
                throw new \RuntimeException('Simulated R2 outage.');
            }

            return $this->inner->exists($path);
        }

        public function delete($paths): bool
        {
            return $this->inner->delete($paths);
        }
    });

    $this->artisan('theralink:clean-therapist-exports')->assertExitCode(0);

    $broken->refresh();
    $healthy->refresh();

    expect($broken->status)->toBe(TherapistExportStatus::Expired)
        ->and($broken->r2_path)->toBeNull()
        ->and($healthy->status)->toBe(TherapistExportStatus::Expired)
        ->and($healthy->r2_path)->toBeNull();

    expect(AuditLog::query()->where('action', 'therapist.export_expire_failed')->where('entity_id', $broken->id)->exists())->toBeTrue();
});
