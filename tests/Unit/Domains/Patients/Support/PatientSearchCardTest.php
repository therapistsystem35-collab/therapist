<?php

declare(strict_types=1);

use App\Domains\Patients\Support\PatientSearchCard;
use App\Domains\Users\Models\User;

it('builds the card name, initials and email', function (): void {
    $user = (new User)->forceFill([
        'first_name' => 'rania',
        'middle_name' => 'M',
        'last_name' => 'haddad',
        'email' => 'rania@example.com',
    ]);

    expect(PatientSearchCard::identity($user))->toBe([
        'full_name' => 'rania M haddad',
        'first_name' => 'rania',
        'last_name' => 'haddad',
        'initials' => 'RH',
        'email' => 'rania@example.com',
    ]);
});

it('hides placeholder emails and falls back to PT initials', function (): void {
    $user = (new User)->forceFill([
        'first_name' => null,
        'middle_name' => null,
        'last_name' => null,
        'email' => 'p123@patients.internal',
    ]);

    expect(PatientSearchCard::identity($user))->toBe([
        'full_name' => '',
        'first_name' => '',
        'last_name' => '',
        'initials' => 'PT',
        'email' => null,
    ]);
});
