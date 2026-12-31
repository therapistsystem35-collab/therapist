<?php

declare(strict_types=1);

use App\Domains\Patients\Support\PatientSearchCriteria;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use Illuminate\Support\Carbon;

function searchCriteria(array $input): PatientSearchCriteria
{
    return PatientSearchCriteria::fromInput($input, app(PhoneE164Normalizer::class));
}

function searchCandidate(array $attributes): User
{
    return (new User)->forceFill($attributes);
}

it('normalizes the typed fields', function (): void {
    $search = searchCriteria([
        'phone' => '+961 71 123 456',
        'firstName' => '  Rania ',
        'lastName' => 'HADDAD',
        'dob' => ' 1990-04-02 ',
        'email' => ' Rania@Example.COM ',
    ]);

    expect($search->phone)->toBe('71123456')
        ->and($search->firstName)->toBe('rania')
        ->and($search->lastName)->toBe('haddad')
        ->and($search->dob)->toBe('1990-04-02')
        ->and($search->email)->toBe('rania@example.com')
        ->and($search->hasPhone)->toBeTrue()
        ->and($search->hasName)->toBeTrue()
        ->and($search->isPhoneOnly())->toBeFalse();
});

it('needs four phone digits and both names to search on them', function (): void {
    $short = searchCriteria(['phone' => '712', 'firstName' => 'Rania']);

    expect($short->hasPhone)->toBeFalse()
        ->and($short->hasName)->toBeFalse()
        ->and($short->isPhoneOnly())->toBeFalse();
});

it('is a phone-only search when only a phone is given', function (): void {
    expect(searchCriteria(['phone' => '71123456'])->isPhoneOnly())->toBeTrue()
        ->and(searchCriteria(['phone' => '71123456', 'dob' => '1990-04-02'])->isPhoneOnly())->toBeFalse();
});

it('scores an exact match on every field at 9', function (): void {
    $search = searchCriteria([
        'phone' => '71123456',
        'firstName' => 'Rania',
        'lastName' => 'Haddad',
        'dob' => '1990-04-02',
        'email' => 'rania@example.com',
    ]);

    $user = searchCandidate([
        'first_name' => 'Rania',
        'last_name' => 'Haddad',
        'phone_normalized' => '71123456',
        'date_of_birth' => Carbon::parse('1990-04-02'),
        'email' => 'Rania@example.com',
    ]);

    // phone 3 + both names 2 + date of birth 2 + email 2
    expect($search->score($user))->toBe(9);
});

it('scores partial matches lower', function (): void {
    $search = searchCriteria([
        'phone' => '71123456',
        'firstName' => 'Rania',
        'lastName' => 'Haddad',
        'email' => 'rania@',
    ]);

    $user = searchCandidate([
        'first_name' => 'Rania',
        'last_name' => 'Khoury',
        'phone_normalized' => '0071123456',
        'email' => 'rania@example.com',
    ]);

    // phone partial 2 + one name 1 + email partial 1
    expect($search->score($user))->toBe(4);
});

it('falls back to the raw phone when phone_normalized is empty', function (): void {
    $search = searchCriteria(['phone' => '71123456']);

    expect($search->score(searchCandidate(['phone' => '+961 71 123 456', 'phone_normalized' => null])))->toBe(3)
        ->and($search->score(searchCandidate(['phone' => null, 'phone_normalized' => null])))->toBe(0);
});
