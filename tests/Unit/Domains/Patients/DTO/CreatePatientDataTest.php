<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Patient\CreatePatientData;

it('holds correct values after construction', function () {
    $data = new CreatePatientData(
        therapistUserId: 5,
        firstName: 'Ahmad',
        middleName: null,
        lastName: 'Khalil',
        dateOfBirth: '1990-05-01',
        gender: 'male',
        phone: '+96170000000',
    );

    expect($data->therapistUserId)->toBe(5)
        ->and($data->firstName)->toBe('Ahmad')
        ->and($data->lastName)->toBe('Khalil')
        ->and($data->middleName)->toBeNull()
        ->and($data->gender)->toBe('male')
        ->and($data->phone)->toBe('+96170000000');
});

it('instantiates with optional middle name', function () {
    $data = new CreatePatientData(
        therapistUserId: 1,
        firstName: 'Sara',
        middleName: 'Jean',
        lastName: 'Haddad',
        dateOfBirth: '1985-01-15',
        gender: 'female',
        phone: '+96171111111',
    );

    expect($data->middleName)->toBe('Jean');
});
