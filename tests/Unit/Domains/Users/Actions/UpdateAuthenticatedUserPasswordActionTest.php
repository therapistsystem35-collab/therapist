<?php

declare(strict_types=1);

use App\Domains\Users\Actions\UpdateAuthenticatedUserPasswordAction;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

it('updates the authenticated user password hash', function () {
    $user = User::factory()->admin()->create([
        'password' => Hash::make('old-password'),
    ]);

    $dto = new UpdateAuthenticatedUserPasswordDTO(
        password: 'new-secure-password',
        passwordConfirmation: 'new-secure-password',
    );

    app(UpdateAuthenticatedUserPasswordAction::class)->execute($user, $dto);

    $user->refresh();

    expect(Hash::check('new-secure-password', $user->password))->toBeTrue()
        ->and(Hash::check('old-password', $user->password))->toBeFalse();
});

it('returns the updated user model', function () {
    $user = User::factory()->admin()->create();

    $dto = new UpdateAuthenticatedUserPasswordDTO(
        password: 'another-secure-password',
        passwordConfirmation: 'another-secure-password',
    );

    $result = app(UpdateAuthenticatedUserPasswordAction::class)->execute($user, $dto);

    expect($result)->toBeInstanceOf(User::class)
        ->and($result->id)->toBe($user->id);
});
