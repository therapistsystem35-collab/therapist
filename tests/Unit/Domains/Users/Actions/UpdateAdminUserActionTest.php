<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Actions\UpdateAdminUserAction;
use App\Domains\Users\DTO\UpdateAdminUserData;
use App\Domains\Users\Exceptions\AdminUserNotFoundException;
use App\Domains\Users\Exceptions\InvalidAdminUserDataException;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

function updateAdminUserPayload(User $target, User $actor, array $overrides = []): UpdateAdminUserData
{
    return UpdateAdminUserData::fromArray(array_merge([
        'user_id' => (int) $target->id,
        'first_name' => $target->first_name,
        'middle_name' => $target->middle_name,
        'last_name' => $target->last_name,
        'email' => $target->email,
        'phone' => $target->phone,
        'password' => '',
        'actor_id' => (int) $actor->id,
    ], $overrides));
}

it('updates an admin profile without changing the password when it is omitted', function (): void {
    $actor = User::factory()->admin()->create();
    $target = User::factory()->admin()->create([
        'first_name' => 'Old',
        'last_name' => 'Name',
        'email' => 'old.admin@theralink.test',
        'phone' => '+96171110011',
        'password' => 'original-password',
    ]);

    $result = app(UpdateAdminUserAction::class)->execute(updateAdminUserPayload($target, $actor, [
        'first_name' => 'Updated',
        'last_name' => 'Admin',
        'email' => 'updated.admin@theralink.test',
        'phone' => '+96171110012',
    ]));

    expect($result->first_name)->toBe('Updated')
        ->and($result->last_name)->toBe('Admin')
        ->and($result->email)->toBe('updated.admin@theralink.test')
        ->and($result->phone)->toBe('+96171110012')
        ->and(Hash::check('original-password', $result->password))->toBeTrue();

    $audit = AuditLog::query()->where('action', 'admin.user_updated')->sole();

    expect($audit->user_id)->toBe($actor->id)
        ->and($audit->new_values)->toMatchArray([
            'first_name' => 'Updated',
            'email' => 'updated.admin@theralink.test',
        ])
        ->and($audit->new_values)->not->toHaveKey('password');
});

it('updates the password when a new one is provided', function (): void {
    $actor = User::factory()->admin()->create();
    $target = User::factory()->admin()->create([
        'password' => 'original-password',
    ]);

    $result = app(UpdateAdminUserAction::class)->execute(updateAdminUserPayload($target, $actor, [
        'password' => 'new-password',
    ]));

    expect(Hash::check('new-password', $result->password))->toBeTrue()
        ->and(Hash::check('original-password', $result->password))->toBeFalse();

    $audit = AuditLog::query()->where('action', 'admin.user_updated')->sole();

    expect($audit->new_values)->toMatchArray(['password' => 'updated'])
        ->and($audit->new_values['password'] ?? null)->not->toBe('new-password');
});

it('rejects updating a therapist id', function (): void {
    $actor = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();

    expect(fn () => app(UpdateAdminUserAction::class)->execute(updateAdminUserPayload($therapist, $actor)))
        ->toThrow(AdminUserNotFoundException::class);
});

it('rejects a duplicate email belonging to another user', function (): void {
    $actor = User::factory()->admin()->create();
    $target = User::factory()->admin()->create([
        'email' => 'editable.admin@theralink.test',
        'phone' => '+96171110013',
    ]);
    User::factory()->admin()->create([
        'email' => 'other.admin@theralink.test',
        'phone' => '+96171110014',
    ]);

    expect(fn () => app(UpdateAdminUserAction::class)->execute(updateAdminUserPayload($target, $actor, [
        'email' => 'other.admin@theralink.test',
    ])))->toThrow(InvalidAdminUserDataException::class, 'This email is already registered.');
});
