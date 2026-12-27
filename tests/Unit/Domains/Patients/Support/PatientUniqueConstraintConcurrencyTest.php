<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\AdminPatientRepository;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Patients\Services\PatientContactUniquenessService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Support\PatientUniqueConstraint;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Independent pgsql sessions for concurrency proofs against unique indexes.
 */
function registerPatientDedupProbeConnection(string $name): void
{
    config([
        "database.connections.{$name}" => config('database.connections.pgsql'),
    ]);

    DB::purge($name);
}

it('returns the existing link when concurrent patient creates hit patients_user_therapist_unique', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create([
        'phone' => '+96181'.random_int(100000, 999999),
    ]);

    $repo = app(PatientRepository::class);

    $first = $repo->createPatientRecord([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
        'file_no' => 'P-9101',
    ]);

    expect($first->wasRecentlyCreated)->toBeTrue();

    // Simulate the loser of a race: INSERT would violate the unique index.
    // Repository must return the winner's row instead of bubbling 23505.
    $second = $repo->createPatientRecord([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
        'file_no' => 'P-9102',
    ]);

    expect($second->id)->toBe($first->id)
        ->and($second->wasRecentlyCreated)->toBeFalse();

    expect(
        Patient::withTrashed()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $therapist->user_id)
            ->count()
    )->toBe(1);
});

it('keeps a single patients row when two createForTherapist calls race the same link', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create([
        'phone' => '+96182'.random_int(100000, 999999),
    ]);

    $dto = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Race',
        middleName: null,
        lastName: 'Link',
        dateOfBirth: '1990-01-01',
        gender: 'male',
        phone: $patientUser->phone,
        email: null,
    );

    $service = app(PatientService::class);

    $a = $service->createForTherapist($dto, (int) $therapist->user_id, (int) $patientUser->id);
    $b = $service->createForTherapist($dto, (int) $therapist->user_id, (int) $patientUser->id);

    expect($a->id)->toBe($b->id);

    expect(
        Patient::query()
            ->where('user_id', $patientUser->id)
            ->where('therapist_id', $therapist->user_id)
            ->count()
    )->toBe(1);
});

it('maps a users_phone_unique race on identity edit to the existing field error', function (): void {
    $holder = User::factory()->patient()->create([
        'phone' => '+96183'.random_int(100000, 999999),
    ]);
    $editor = User::factory()->patient()->create([
        'phone' => '+96184'.random_int(100000, 999999),
    ]);

    $takenPhone = (string) $holder->phone;

    // Bypass the PHP pre-check (the race window): the shared write guard must
    // translate 23505 into the field error PatientDetail maps.
    $repo = app(AdminPatientRepository::class);

    expect(fn () => app(PatientContactUniquenessService::class)->guardWrite(
        fn () => $repo->updateUserIdentity((int) $editor->id, ['phone' => $takenPhone]),
    ))->toThrow(ValidationException::class, PatientUniqueConstraint::phoneInUseByAnotherAccountMessage());

    // Service path still surfaces the same message via the PHP guard (non-race).
    expect(fn () => app(AdminPatientService::class)->updateIdentity(
        (int) $editor->id,
        new AdminUpdatePatientIdentityData(
            firstName: (string) $editor->first_name,
            lastName: (string) $editor->last_name,
            middleName: null,
            dateOfBirth: $editor->date_of_birth?->format('Y-m-d') ?? '1990-01-01',
            gender: (string) ($editor->gender ?? 'male'),
            email: $editor->email,
            phone: $takenPhone,
            nationality: null,
            bloodType: null,
            address: null,
        ),
    ))->toThrow(ValidationException::class, PatientUniqueConstraint::phoneInUseByAnotherAccountMessage());
});

it('allows only one of two concurrent inserts for the same patient-therapist link', function (): void {
    registerPatientDedupProbeConnection('pgsql_patient_dedup_setup');
    registerPatientDedupProbeConnection('pgsql_patient_dedup_a');
    registerPatientDedupProbeConnection('pgsql_patient_dedup_b');

    $setup = DB::connection('pgsql_patient_dedup_setup');
    $connA = DB::connection('pgsql_patient_dedup_a');
    $connB = DB::connection('pgsql_patient_dedup_b');

    $now = now()->toDateTimeString();
    $suffix = Str::lower(Str::random(6));

    $therapistUserId = (int) $setup->table('users')->insertGetId([
        'first_name' => 'Dedup',
        'last_name' => 'Therapist',
        'email' => "dedup-th-{$suffix}@theralink.test",
        'password' => bcrypt('secret'),
        'role' => UserRole::Therapist->value,
        'is_active' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $setup->table('therapist_profiles')->insert([
        'user_id' => $therapistUserId,
        'type' => 'Physical Therapist',
        'license_nb' => 'LIC-DEDUP',
        'clinic_address' => null,
        'storage_used_bytes' => 0,
        'max_storage' => 5120,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $patientUserId = (int) $setup->table('users')->insertGetId([
        'first_name' => 'Dedup',
        'last_name' => 'Patient',
        'email' => "dedup-pt-{$suffix}@theralink.test",
        'phone' => '+96185'.random_int(100000, 999999),
        'password' => bcrypt('secret'),
        'role' => UserRole::Patient->value,
        'is_active' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    try {
        $connA->beginTransaction();
        $connA->table('patients')->insert([
            'user_id' => $patientUserId,
            'therapist_id' => $therapistUserId,
            'file_no' => 'P-9201',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $connB->statement("SET lock_timeout = '500ms'");
        $connB->beginTransaction();

        $blockedOrUnique = false;
        try {
            $connB->table('patients')->insert([
                'user_id' => $patientUserId,
                'therapist_id' => $therapistUserId,
                'file_no' => 'P-9202',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable $e) {
            $blockedOrUnique = str_contains(strtolower($e->getMessage()), 'lock')
                || str_contains($e->getMessage(), 'patients_user_therapist_unique')
                || ($e instanceof UniqueConstraintViolationException);
            $connB->rollBack();
            $connB->beginTransaction();
        }

        expect($blockedOrUnique)->toBeTrue();

        $connA->commit();

        $threwUnique = false;
        try {
            $connB->table('patients')->insert([
                'user_id' => $patientUserId,
                'therapist_id' => $therapistUserId,
                'file_no' => 'P-9202',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            $threwUnique = true;
            $connB->rollBack();
            $connB->beginTransaction();
        }

        expect($threwUnique)->toBeTrue();

        // Repository boundary must translate the same violation into the existing row.
        $resolved = app(PatientRepository::class)->createPatientRecord([
            'user_id' => $patientUserId,
            'therapist_id' => $therapistUserId,
            'file_no' => 'P-9203',
        ]);

        expect($resolved->wasRecentlyCreated)->toBeFalse()
            ->and(
                Patient::query()
                    ->where('user_id', $patientUserId)
                    ->where('therapist_id', $therapistUserId)
                    ->count()
            )->toBe(1);

        $connB->commit();
    } finally {
        if ($connA->transactionLevel() > 0) {
            $connA->rollBack();
        }
        if ($connB->transactionLevel() > 0) {
            $connB->rollBack();
        }

        // Rows committed on probe connections sit outside RefreshDatabase —
        // delete them so generateFileNo / uniqueness aren't polluted.
        $setup->table('patients')->where('therapist_id', $therapistUserId)->delete();
        $setup->table('therapist_profiles')->where('user_id', $therapistUserId)->delete();
        $setup->table('users')->whereIn('id', [$therapistUserId, $patientUserId])->delete();

        DB::purge('pgsql_patient_dedup_a');
        DB::purge('pgsql_patient_dedup_b');
        DB::purge('pgsql_patient_dedup_setup');
    }
});
