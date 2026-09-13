<?php

declare(strict_types=1);

use App\Domains\Patients\Repositories\PatientFileNoRepository;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Independent pgsql session to the same test DB.
 * RefreshDatabase wraps the default connection; advisory xact locks on that
 * session stay held until the outer test rollback, so lock proof uses
 * separate named connections.
 */
function registerFileNoLockProbeConnection(string $name): void
{
    config([
        "database.connections.{$name}" => config('database.connections.pgsql'),
    ]);

    DB::purge($name);
}

it('holds the file_no advisory lock so a second session cannot acquire it', function () {
    expect(PatientFileNoRepository::FILE_NO_GENERATION_LOCK_KEY)->toBe('patients_file_no_generation');

    registerFileNoLockProbeConnection('pgsql_lock_holder');
    registerFileNoLockProbeConnection('pgsql_lock_probe');

    $holder = DB::connection('pgsql_lock_holder');
    $probe = DB::connection('pgsql_lock_probe');

    $tryLockSql = "SELECT pg_try_advisory_xact_lock(hashtext('patients_file_no_generation')) AS acquired";

    $holder->beginTransaction();
    // Same statement PatientFileNoRepository::acquireFileNoGenerationLock() runs on pgsql.
    $holder->statement("SELECT pg_advisory_xact_lock(hashtext('patients_file_no_generation'))");

    $probe->beginTransaction();
    $blocked = $probe->selectOne($tryLockSql);
    expect(filter_var($blocked->acquired, FILTER_VALIDATE_BOOLEAN))->toBeFalse();
    $probe->rollBack();

    $holder->commit();

    $probe->beginTransaction();
    $available = $probe->selectOne($tryLockSql);
    expect(filter_var($available->acquired, FILTER_VALIDATE_BOOLEAN))->toBeTrue();
    $probe->commit();

    DB::purge('pgsql_lock_holder');
    DB::purge('pgsql_lock_probe');
});

it('generates monotonically increasing zero-padded P-XXXX file numbers', function () {
    $fileNoRepo = app(PatientFileNoRepository::class);
    $patientRepo = app(PatientRepository::class);
    $therapistUserId = (int) makeTherapistProfile()->user_id;

    expect(DB::table('patients')->where('file_no', 'like', 'P-%')->count())->toBe(0);
    expect($fileNoRepo->generateFileNo())->toBe('P-0001');

    $first = $fileNoRepo->generateFileNo();
    $patientRepo->createPatientRecord([
        'user_id' => User::factory()->patient()->create()->id,
        'therapist_id' => $therapistUserId,
        'file_no' => $first,
        'mother_name' => null,
        'profession' => null,
        'educational_level' => null,
        'marital_status' => null,
        'nb_children' => null,
        'reffered_by' => null,
        'first_visit_date' => null,
        'note' => null,
    ]);

    $second = $fileNoRepo->generateFileNo();
    expect($first)->toBe('P-0001')
        ->and($second)->toBe('P-0002')
        ->and($second)->not->toBe($first);

    $patientRepo->createPatientRecord([
        'user_id' => User::factory()->patient()->create()->id,
        'therapist_id' => $therapistUserId,
        'file_no' => $second,
        'mother_name' => null,
        'profession' => null,
        'educational_level' => null,
        'marital_status' => null,
        'nb_children' => null,
        'reffered_by' => null,
        'first_visit_date' => null,
        'note' => null,
    ]);

    expect($fileNoRepo->generateFileNo())->toBe('P-0003');
});
