<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Patient\UpdatePatientProfileDetailsAction;
use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;

it('updates patient profile fields in the database', function () {
    $patient = makePatient();
    $originalFileNo = $patient->file_no;

    $data = new UpdatePatientProfileDetailsData(
        firstName: 'Updated',
        middleName: 'M',
        lastName: 'Name',
        fileNo: $originalFileNo,
        dateOfBirth: '1990-05-01',
        gender: 'male',
        phone: '+96170009999',
        email: 'patient@example.com',
        motherName: 'Mother',
        nationality: 'Lebanese',
        address: 'Beirut',
        profession: 'Engineer',
        educationalLevel: 'Bachelor',
        maritalStatus: 'Single',
        nbChildren: 0,
        refferedBy: 'Dr. Smith',
        firstVisitDate: '2026-01-01',
        note: 'Updated note',
        familyTel: '+96170008888',
        fatherName: 'Father',
        diagnosis: 'ACL tear',
        referredDate: '2026-01-02',
    );

    $updated = app(UpdatePatientProfileDetailsAction::class)->execute($patient, $data);

    expect($updated)->toBeInstanceOf(Patient::class)
        ->and($updated->user->first_name)->toBe('Updated')
        ->and($updated->reffered_by)->toBe('Dr. Smith')
        ->and($updated->address)->toBe('Beirut');

    expect(DB::table('patients')->where('id', $patient->id)->value('reffered_by'))->toBe('Dr. Smith');
});

it('syncs linked user name when profile is updated', function () {
    $patient = makePatient();

    $data = new UpdatePatientProfileDetailsData(
        firstName: 'Sync',
        middleName: null,
        lastName: 'User',
        fileNo: $patient->file_no,
        dateOfBirth: '1990-05-01',
        gender: 'male',
        phone: '+96170000000',
        email: null,
        motherName: null,
        nationality: null,
        address: null,
        profession: null,
        educationalLevel: null,
        maritalStatus: null,
        nbChildren: null,
        refferedBy: null,
        firstVisitDate: null,
        note: null,
        familyTel: null,
        fatherName: null,
        diagnosis: null,
        referredDate: null,
    );

    app(UpdatePatientProfileDetailsAction::class)->execute($patient, $data);

    expect($patient->user->fresh()->first_name)->toBe('Sync')
        ->and($patient->user->fresh()->last_name)->toBe('User');
});

it('returns the updated Patient model', function () {
    $patient = makePatient();

    $data = new UpdatePatientProfileDetailsData(
        firstName: $patient->user?->first_name ?? '',
        middleName: null,
        lastName: $patient->user?->last_name ?? '',
        fileNo: $patient->file_no,
        dateOfBirth: '1990-05-01',
        gender: 'male',
        phone: '+96170000000',
        email: null,
        motherName: null,
        nationality: null,
        address: null,
        profession: null,
        educationalLevel: null,
        maritalStatus: null,
        nbChildren: null,
        refferedBy: null,
        firstVisitDate: null,
        note: 'Note only',
        familyTel: null,
        fatherName: null,
        diagnosis: null,
        referredDate: null,
    );

    $result = app(UpdatePatientProfileDetailsAction::class)->execute($patient, $data);

    expect($result)->toBeInstanceOf(Patient::class)
        ->and($result->note)->toBe('Note only');
});
