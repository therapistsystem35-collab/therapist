<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Actions\UpdateAuthenticatedUserProfileAction;
use App\Domains\Users\DTO\UpdateAuthenticatedUserProfileDTO;
use App\Domains\Users\Models\User;

it('updates the authenticated user profile fields in the database', function () {
    $user = User::factory()->therapist()->create([
        'first_name' => 'Old',
        'last_name' => 'Name',
        'gender' => 'male',
    ]);

    $dto = new UpdateAuthenticatedUserProfileDTO(
        firstName: 'Jane',
        middleName: 'Marie',
        lastName: 'Doe',
        email: 'jane.doe@theralink.test',
        phone: '+96171111111',
        gender: 'female',
    );

    $result = app(UpdateAuthenticatedUserProfileAction::class)->execute($user, $dto);

    expect($result->first_name)->toBe('Jane')
        ->and($result->middle_name)->toBe('Marie')
        ->and($result->last_name)->toBe('Doe')
        ->and($result->email)->toBe('jane.doe@theralink.test')
        ->and($result->phone)->toBe('+96171111111')
        ->and($result->gender)->toBe('female');
});

it('stores null middle name when profile middle name is empty', function () {
    $user = User::factory()->therapist()->create(['middle_name' => 'Initial']);

    $dto = UpdateAuthenticatedUserProfileDTO::fromArray([
        'first_name' => $user->first_name,
        'middle_name' => '',
        'last_name' => $user->last_name,
        'email' => $user->email,
        'phone' => $user->phone,
        'gender' => 'male',
    ]);

    app(UpdateAuthenticatedUserProfileAction::class)->execute($user, $dto);

    expect($user->refresh()->middle_name)->toBeNull();
});
