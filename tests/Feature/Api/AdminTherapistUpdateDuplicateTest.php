<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

// Regression: the update path called a removed $this->duplicate() helper, so a unique
// violation the validator could not catch (a race, or another casing of the email)
// answered 500 instead of a field error.
it('answers a duplicate phone or email on edit with a field error, not a 500', function (string $index, string $field): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    $this->mock(UpdateTherapistAction::class)
        ->shouldReceive('execute')
        ->andThrow(new UniqueConstraintViolationException('pgsql', 'update users', [], new RuntimeException("duplicate key value violates unique constraint \"{$index}\"")));

    $this->actingAs($admin)
        ->putJson('/api/admin/therapists/'.EncryptedId::encode((int) $profile->id), [
            'first_name' => 'Rana',
            'last_name' => 'Haddad',
            'email' => $user->email,
            'phone' => $user->phone,
            'type' => $profile->type->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'phone' => ['users_phone_unique', 'phone'],
    'email' => ['users_email_lower_unique', 'email'],
]);
