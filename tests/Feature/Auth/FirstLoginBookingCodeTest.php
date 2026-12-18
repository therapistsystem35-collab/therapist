<?php

declare(strict_types=1);

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

// Patients set up by an admin with a password get their booking code at first login (claimPortalAccountOnFirstLogin).

function firstLoginAdminCreatedPatient(string $email, string $password): User
{
    $therapist = User::factory()->therapist()->create(['phone' => fake()->unique()->e164PhoneNumber()]);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return app(AdminCreatePatientAction::class)->execute(new AdminCreatePatientData(
        phone: fake()->unique()->e164PhoneNumber(),
        firstName: 'Test',
        lastName: 'Patient',
        middleName: null,
        dateOfBirth: '1990-01-01',
        gender: 'male',
        email: $email,
        therapistProfileId: (int) $profile->id,
        existingUserId: null,
        password: $password,
    ));
}

function firstLoginAs(string $email, string $password): void
{
    test()->post('/login', withTurnstile(['email' => $email, 'password' => $password]));
    auth()->logout();
}

it('creates exactly one code at first login of an admin-created patient with a password', function (): void {
    $user = firstLoginAdminCreatedPatient('first-login-a@test.theralink', 'AdminPass1!');
    $user->forceFill(['booking_code_hash' => null, 'booking_code_encrypted' => null, 'account_claimed_at' => null])->save();

    firstLoginAs('first-login-a@test.theralink', 'AdminPass1!');

    $user->refresh();
    expect($user->account_claimed_at)->not->toBeNull()
        ->and($user->booking_code_hash)->not->toBeNull()
        ->and(app(AccountBookingCodeService::class)->verify($user, (string) $user->booking_code_encrypted))->toBeTrue();

    $first = (string) $user->booking_code_encrypted;
    firstLoginAs('first-login-a@test.theralink', 'AdminPass1!');

    expect((string) $user->refresh()->booking_code_encrypted)->toBe($first);
});

it('creates one code at first login after an admin password reset', function (): void {
    $user = User::factory()->patient()->create([
        'email' => 'first-login-b@test.theralink',
        'account_claimed_at' => null,
        'portal_enabled_at' => null,
        'booking_code_hash' => null,
        'booking_code_encrypted' => null,
    ]);

    app(AdminResetUserPasswordAction::class)->execute($user, 'ResetPass1!');
    expect($user->refresh()->booking_code_hash)->toBeNull();

    firstLoginAs('first-login-b@test.theralink', 'ResetPass1!');

    expect($user->refresh()->booking_code_hash)->not->toBeNull();
});

it('keeps the code of an account that already has one', function (): void {
    $user = User::factory()->patient()->create([
        'email' => 'first-login-c@test.theralink',
        'password' => bcrypt('KnownPass1!'),
        'account_claimed_at' => null,
        'booking_code_hash' => null,
        'booking_code_encrypted' => null,
    ]);
    $code = (string) app(AccountBookingCodeService::class)->assignIfMissing($user);

    firstLoginAs('first-login-c@test.theralink', 'KnownPass1!');

    expect($user->refresh()->account_claimed_at)->not->toBeNull()
        ->and((string) $user->booking_code_encrypted)->toBe($code);
});

it('gives no code to a therapist at first login', function (): void {
    $user = User::factory()->therapist()->create(['email' => 'first-login-d@test.theralink', 'password' => bcrypt('KnownPass1!'), 'account_claimed_at' => null]);

    firstLoginAs('first-login-d@test.theralink', 'KnownPass1!');

    expect($user->refresh()->booking_code_hash)->toBeNull();
});

it('produces one code when two logins race on the same row', function (): void {
    $service = app(AccountBookingCodeService::class);
    $user = User::factory()->patient()->create(['booking_code_hash' => null, 'booking_code_encrypted' => null]);

    // Both requests loaded the row before either assigned. A real parallel run is not possible in one PHP
    // process, so this proves the lock + re-read path: the second, stale instance must not overwrite.
    $loginA = User::query()->findOrFail($user->id);
    $loginB = User::query()->findOrFail($user->id);

    $first = $service->assignIfMissing($loginA);
    $hashAfterFirst = (string) DB::table('users')->where('id', $user->id)->value('booking_code_hash');
    $second = $service->assignIfMissing($loginB);

    expect($first)->not->toBeNull()
        ->and($second)->toBeNull()
        ->and((string) DB::table('users')->where('id', $user->id)->value('booking_code_hash'))->toBe($hashAfterFirst)
        ->and((string) $user->refresh()->booking_code_encrypted)->toBe($first)
        ->and((string) $loginB->booking_code_encrypted)->toBe($first);
});
