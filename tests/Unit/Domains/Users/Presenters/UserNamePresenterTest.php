<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;

it('formats user name with first, middle, and last name', function (): void {
    $user = new User([
        'first_name' => 'John',
        'middle_name' => 'William',
        'last_name' => 'Doe',
    ]);

    expect(UserNamePresenter::format($user))->toBe('John William Doe');
});

it('formats user name without middle name cleanly', function (): void {
    $user = new User([
        'first_name' => 'Jane',
        'middle_name' => null,
        'last_name' => 'Smith',
    ]);

    expect(UserNamePresenter::format($user))->toBe('Jane Smith');
});

it('formats user name with whitespace and trims properly', function (): void {
    $user = new User([
        'first_name' => '  Alice  ',
        'middle_name' => '   ',
        'last_name' => '  Walker  ',
    ]);

    expect(UserNamePresenter::format($user))->toBe('Alice Walker');
});

it('returns empty string for null user or empty names', function (): void {
    expect(UserNamePresenter::format(null))->toBe('')
        ->and(UserNamePresenter::format(new User()))->toBe('');
});

it('generates uppercase initials for user', function (): void {
    $user = new User([
        'first_name' => 'sarah',
        'last_name' => 'connor',
    ]);

    expect(UserNamePresenter::initials($user))->toBe('SC');
});

it('generates single initial if only first name present', function (): void {
    $user = new User([
        'first_name' => 'sarah',
        'last_name' => null,
    ]);

    expect(UserNamePresenter::initials($user))->toBe('S');
});

it('returns empty string for initials of null user', function (): void {
    expect(UserNamePresenter::initials(null))->toBe('');
});

it('formats patient full name and initials via PatientPresenter and UserNamePresenter', function (): void {
    $user = new User([
        'first_name' => 'Michael',
        'middle_name' => 'J.',
        'last_name' => 'Fox',
    ]);
    $patient = new Patient();
    $patient->setRelation('user', $user);

    expect(UserNamePresenter::formatPatient($patient))->toBe('Michael J. Fox')
        ->and(PatientPresenter::fullName($patient))->toBe('Michael J. Fox')
        ->and(UserNamePresenter::patientInitials($patient))->toBe('MF')
        ->and(PatientPresenter::initials($patient))->toBe('MF');
});

it('handles null patient gracefully', function (): void {
    expect(UserNamePresenter::formatPatient(null))->toBe('')
        ->and(PatientPresenter::fullName(null))->toBe('')
        ->and(UserNamePresenter::patientInitials(null))->toBe('')
        ->and(PatientPresenter::initials(null))->toBe('');
});
