<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use Illuminate\Support\Facades\DB;

it('creates a patient with correct fields', function () {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Ahmad',
        middleName: null,
        lastName: 'Khalil',
        dateOfBirth: '1990-05-01',
        gender: 'male',
        phone: '+96170000000',
    );

    $patient = app(CreatePatientAction::class)->execute($data);

    expect($patient)->toBeInstanceOf(Patient::class)
        ->and($patient->user->first_name)->toBe('Ahmad')
        ->and($patient->user->last_name)->toBe('Khalil')
        ->and($patient->phone)->toBe('+96170000000');
});

it('rejects a non-lebanese phone before persistence', function (): void {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Invalid',
        middleName: null,
        lastName: 'Phone',
        dateOfBirth: '1990-05-01',
        gender: 'male',
        phone: '+22507000808',
    );

    expect(fn () => app(CreatePatientAction::class)->execute($data))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('persists the patient record in the database', function () {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Layla',
        middleName: null,
        lastName: 'Mansour',
        dateOfBirth: '1992-03-10',
        gender: 'female',
        phone: '+96171234567',
    );

    $patient = app(CreatePatientAction::class)->execute($data);

    expect(DB::table('patients')->where('id', $patient->id)->exists())->toBeTrue();
});

it('links the patient to the therapist via patients.therapist_id', function () {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Omar',
        middleName: null,
        lastName: 'Saleh',
        dateOfBirth: '1988-07-20',
        gender: 'male',
        phone: '+96179876543',
    );

    $patient = app(CreatePatientAction::class)->execute($data);

    expect((int) $patient->therapist_id)->toBe((int) $therapist->user_id);
});

it('returns a Patient model instance', function () {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Nour',
        middleName: null,
        lastName: 'Fares',
        dateOfBirth: '1995-11-05',
        gender: 'female',
        phone: '+96170111222',
    );

    $result = app(CreatePatientAction::class)->execute($data);

    expect($result)->toBeInstanceOf(Patient::class);
});

it('rolls back patient creation when patient record insert fails', function () {
    $therapist = makeTherapistProfile();

    $data = new CreatePatientData(
        therapistUserId: (int) $therapist->user_id,
        firstName: 'Rollback',
        middleName: null,
        lastName: 'Test',
        dateOfBirth: '1990-01-01',
        gender: 'male',
        phone: '+96170000001',
    );

    $repository = Mockery::mock(app(PatientRepository::class))->makePartial();
    $repository->shouldReceive('createPatientRecord')
        ->once()
        ->andThrow(new RuntimeException('patient insert failed'));

    app()->instance(IPatientRepository::class, $repository);

    expect(fn () => app(CreatePatientAction::class)->execute($data))
        ->toThrow(RuntimeException::class);

    expect(DB::table('patients')->count())->toBe(0)
        ->and(DB::table('users')->where('role', 'patient')->count())->toBe(0);
});

afterEach(fn () => Mockery::close());
