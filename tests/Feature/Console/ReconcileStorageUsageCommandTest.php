<?php

declare(strict_types=1);

use App\Console\Commands\ReconcileStorageUsage;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Support\UploadGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('corrects storage_used_bytes when it drifts from the file_usage ledger', function (): void {
    $therapist = makeTherapistProfile();
    $patientUser = \App\Domains\Users\Models\User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 2500,
        'file_path' => 'patients/1/a.pdf',
    ]);

    DB::table('therapist_profiles')->where('id', $therapist->id)->update([
        'storage_used_bytes' => 999999,
    ]);

    $therapistCacheKey = "therapist:{$therapist->id}:storage_used_bytes";
    Cache::put($therapistCacheKey, 999999, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 1], 60);

    $this->artisan(ReconcileStorageUsage::class)
        ->expectsOutputToContain('Reconciled 1 therapist(s).')
        ->assertSuccessful();

    expect((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(2500)
        ->and(Cache::has($therapistCacheKey))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse();
});

it('does not clear admin storage stats cache when counters already match', function (): void {
    $therapist = makeTherapistProfile();
    $patientUser = \App\Domains\Users\Models\User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 1800,
        'file_path' => 'patients/1/a.pdf',
    ]);

    DB::table('therapist_profiles')->where('id', $therapist->id)->update([
        'storage_used_bytes' => 1800,
    ]);

    $therapistCacheKey = "therapist:{$therapist->id}:storage_used_bytes";
    Cache::put($therapistCacheKey, 1800, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 1800], 60);

    $this->artisan(ReconcileStorageUsage::class)
        ->expectsOutputToContain('Reconciled 0 therapist(s).')
        ->assertSuccessful();

    expect((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(1800)
        ->and(Cache::get($therapistCacheKey))->toBe(1800)
        ->and(Cache::get('admin:storage:stats'))->toBe(['total_used_bytes' => 1800]);
});

it('skips therapists with a pending reservation marker and still reconciles others', function (): void {
    $pending = makeTherapistProfile();
    $reconcileable = makeTherapistProfile();
    $patientUserA = \App\Domains\Users\Models\User::factory()->patient()->create();
    $patientUserB = \App\Domains\Users\Models\User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUserA->id,
        'uploaded_by' => $pending->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 1000,
        'file_path' => 'patients/1/a.pdf',
    ]);
    FileUsage::query()->create([
        'user_id' => $patientUserB->id,
        'uploaded_by' => $reconcileable->user_id,
        'source_type' => 'patient_document',
        'source_id' => 2,
        'file_name' => 'b.pdf',
        'file_size' => 2000,
        'file_path' => 'patients/2/b.pdf',
    ]);

    // Pending therapist: reserved ahead of ledger (drift that must not be stomped).
    DB::table('therapist_profiles')->where('id', $pending->id)->update([
        'storage_used_bytes' => 1000 + 5000,
    ]);
    Cache::put(
        UploadGuard::reservationPendingKey((int) $pending->id),
        1,
        now()->addSeconds(UploadGuard::RESERVATION_PENDING_TTL_SECONDS),
    );

    DB::table('therapist_profiles')->where('id', $reconcileable->id)->update([
        'storage_used_bytes' => 999999,
    ]);

    $this->artisan(ReconcileStorageUsage::class)
        ->expectsOutputToContain("Therapist {$pending->id}: skipped (pending reservation)")
        ->expectsOutputToContain('Skipped 1 therapist(s) with pending reservation.')
        ->expectsOutputToContain('Reconciled 1 therapist(s).')
        ->assertSuccessful();

    expect((int) DB::table('therapist_profiles')->where('id', $pending->id)->value('storage_used_bytes'))
        ->toBe(6000)
        ->and((int) DB::table('therapist_profiles')->where('id', $reconcileable->id)->value('storage_used_bytes'))
        ->toBe(2000);
});

it('reconciles a previously skipped therapist once the pending marker is cleared', function (): void {
    $therapist = makeTherapistProfile();
    $patientUser = \App\Domains\Users\Models\User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 1500,
        'file_path' => 'patients/1/a.pdf',
    ]);

    DB::table('therapist_profiles')->where('id', $therapist->id)->update([
        'storage_used_bytes' => 999999,
    ]);
    Cache::put(
        UploadGuard::reservationPendingKey((int) $therapist->id),
        1,
        now()->addSeconds(UploadGuard::RESERVATION_PENDING_TTL_SECONDS),
    );

    $this->artisan(ReconcileStorageUsage::class)
        ->expectsOutputToContain('Skipped 1 therapist(s) with pending reservation.')
        ->expectsOutputToContain('Reconciled 0 therapist(s).')
        ->assertSuccessful();

    expect((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(999999);

    UploadGuard::clearReservationPending((int) $therapist->id);

    $this->artisan(ReconcileStorageUsage::class)
        ->expectsOutputToContain('Reconciled 1 therapist(s).')
        ->assertSuccessful();

    expect((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(1500)
        ->and(UploadGuard::hasReservationPending((int) $therapist->id))->toBeFalse();
});
