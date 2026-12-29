<?php

declare(strict_types=1);

use App\Domains\Storage\Repositories\StorageRepository;
use App\Domains\Users\Enums\UserRole;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Independent pgsql sessions to the same test DB.
 * RefreshDatabase wraps the default connection; row locks / committed setup
 * for concurrency proofs must use separate named connections.
 */
function registerStorageQuotaProbeConnection(string $name): void
{
    config([
        "database.connections.{$name}" => config('database.connections.pgsql'),
    ]);

    DB::purge($name);
}

/**
 * Mirrors StorageRepository::tryReserveBytes SQL (kept in sync for multi-connection proofs).
 */
function storageQuotaTryReserveOnConnection(
    ConnectionInterface $connection,
    int $therapistProfileId,
    int $bytes,
): int {
    return $connection->update(
        'UPDATE therapist_profiles
         SET storage_used_bytes = storage_used_bytes + ?
         WHERE id = ?
           AND (
               max_storage = -1
               OR storage_used_bytes + ? <= (COALESCE(max_storage, ?)::bigint * 1024 * 1024)
           )',
        [$bytes, $therapistProfileId, $bytes, 5120],
    );
}

it('allows only one of two concurrent reservations that together would exceed quota', function (): void {
    registerStorageQuotaProbeConnection('pgsql_quota_setup');
    registerStorageQuotaProbeConnection('pgsql_quota_a');
    registerStorageQuotaProbeConnection('pgsql_quota_b');

    $setup = DB::connection('pgsql_quota_setup');
    $connA = DB::connection('pgsql_quota_a');
    $connB = DB::connection('pgsql_quota_b');

    $now = now()->toDateTimeString();
    $userId = (int) $setup->table('users')->insertGetId([
        'first_name' => 'Quota',
        'last_name' => 'Race',
        'email' => 'quota-race-'.Str::lower(Str::random(8)).'@theralink.test',
        'password' => bcrypt('secret'),
        'role' => UserRole::Therapist->value,
        'is_active' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $profileId = (int) $setup->table('therapist_profiles')->insertGetId([
        'user_id' => $userId,
        'type' => 'Physical Therapist',
        'license_nb' => 'LIC-RACE',
        'clinic_address' => null,
        'storage_used_bytes' => 0,
        'max_storage' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $chunk = 600 * 1024;

    try {
        $connA->beginTransaction();
        $affectedA = storageQuotaTryReserveOnConnection($connA, $profileId, $chunk);
        expect($affectedA)->toBe(1);

        $connB->statement("SET lock_timeout = '500ms'");
        $connB->beginTransaction();

        $blocked = false;
        try {
            storageQuotaTryReserveOnConnection($connB, $profileId, $chunk);
        } catch (Throwable $e) {
            $blocked = str_contains(strtolower($e->getMessage()), 'lock');
            $connB->rollBack();
            $connB->beginTransaction();
        }

        expect($blocked)->toBeTrue();

        $connA->commit();

        $affectedB = storageQuotaTryReserveOnConnection($connB, $profileId, $chunk);
        expect($affectedB)->toBe(0);
        $connB->commit();

        $used = (int) $setup->table('therapist_profiles')->where('id', $profileId)->value('storage_used_bytes');
        expect($used)->toBe($chunk);

        // Repository path agrees with the SQL used above.
        expect(app(StorageRepository::class)->tryReserveBytes($profileId, $chunk))->toBeFalse();
    } finally {
        $setup->table('therapist_profiles')->where('id', $profileId)->delete();
        $setup->table('users')->where('id', $userId)->delete();

        DB::purge('pgsql_quota_setup');
        DB::purge('pgsql_quota_a');
        DB::purge('pgsql_quota_b');
    }
});
