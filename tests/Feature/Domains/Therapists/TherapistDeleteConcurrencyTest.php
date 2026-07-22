<?php

declare(strict_types=1);

use App\Domains\Therapists\Actions\DeleteTherapistAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\Therapists;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * Independent pgsql sessions for delete-lock concurrency proofs.
 */
function registerTherapistDeleteProbeConnection(string $name): void
{
    config([
        "database.connections.{$name}" => config('database.connections.pgsql'),
    ]);

    DB::purge($name);
}

describe('therapist delete concurrency', function (): void {
    it('blocks concurrent patient inserts while the therapist user row is locked', function (): void {
        registerTherapistDeleteProbeConnection('pgsql_delete_lock_a');
        registerTherapistDeleteProbeConnection('pgsql_delete_lock_b');

        $profile = TherapistProfile::factory()->create();
        $patientUser = User::factory()->patient()->create();
        $therapistUserId = (int) $profile->user_id;
        $now = now()->toDateTimeString();

        $lockConn = DB::connection('pgsql_delete_lock_a');
        $raceConn = DB::connection('pgsql_delete_lock_b');

        try {
            $lockConn->beginTransaction();
            $lockConn->table('users')
                ->where('id', $therapistUserId)
                ->lockForUpdate()
                ->first();

            $raceConn->statement("SET lock_timeout = '500ms'");
            $raceConn->beginTransaction();

            $blockedOnLock = false;
            try {
                $raceConn->table('patients')->insert([
                    'user_id' => $patientUser->id,
                    'therapist_id' => $therapistUserId,
                    'file_no' => 'P-LOCK-1',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (Throwable $e) {
                $blockedOnLock = str_contains(strtolower($e->getMessage()), 'lock');
            } finally {
                if ($raceConn->transactionLevel() > 0) {
                    $raceConn->rollBack();
                }
            }

            expect($blockedOnLock)->toBeTrue();

            $lockConn->rollBack();
        } finally {
            if ($lockConn->transactionLevel() > 0) {
                $lockConn->rollBack();
            }

            DB::purge('pgsql_delete_lock_a');
            DB::purge('pgsql_delete_lock_b');
        }

        app(DeleteTherapistAction::class)->execute((int) $profile->id);

        expect(User::query()->find($therapistUserId))->toBeNull()
            ->and(
                \App\Domains\Patients\Models\Patient::query()
                    ->where('therapist_id', $therapistUserId)
                    ->exists()
            )->toBeFalse();
    });

    it('returns a clean error on a concurrent second delete attempt', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create();
        $profileId = (int) $profile->id;

        $this->actingAs($admin);

        app(DeleteTherapistAction::class)->execute($profileId);

        expect(User::query()->find($profile->user_id))->toBeNull();

        expect(fn () => app(DeleteTherapistAction::class)->execute($profileId))
            ->toThrow(DomainException::class, 'This therapist could not be found or has already been deleted.');

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', $profileId)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Cannot delete therapist')
                    ->body('This therapist could not be found or has already been deleted.')
                    ->danger(),
            );
    });
});
