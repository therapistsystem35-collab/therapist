<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Actions\CreateAdminUserAction;
use App\Domains\Users\DTO\CreateAdminUserData;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Exceptions\InvalidAdminUserDataException;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

function createAdminUserPayload(User $actor, array $overrides = []): CreateAdminUserData
{
    return CreateAdminUserData::fromArray(array_merge([
        'first_name' => 'New',
        'middle_name' => '',
        'last_name' => 'Admin',
        'email' => 'new-admin-'.uniqid().'@theralink.test',
        'phone' => '+9617'.random_int(1000000, 9999999),
        'password' => 'password12',
        'actor_id' => (int) $actor->id,
    ], $overrides));
}

it('creates an admin user with the admin role and a hashed password', function (): void {
    $actor = User::factory()->admin()->create();

    $dto = createAdminUserPayload($actor, [
        'first_name' => 'Maya',
        'middle_name' => 'A',
        'last_name' => 'Ops',
        'email' => 'maya.ops@theralink.test',
        'phone' => '+96171110001',
        'password' => 'secretpass',
    ]);

    $admin = app(CreateAdminUserAction::class)->execute($dto);

    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->first_name)->toBe('Maya')
        ->and($admin->middle_name)->toBe('A')
        ->and($admin->last_name)->toBe('Ops')
        ->and($admin->email)->toBe('maya.ops@theralink.test')
        ->and($admin->phone)->toBe('+96171110001')
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->portal_enabled_at)->not->toBeNull()
        ->and(Hash::check('secretpass', $admin->password))->toBeTrue();

    $audit = AuditLog::query()->where('action', 'admin.user_created')->sole();

    expect($audit->user_id)->toBe($actor->id)
        ->and($audit->entity_id)->toBe($admin->id)
        ->and($audit->new_values)->toMatchArray([
            'first_name' => 'Maya',
            'email' => 'maya.ops@theralink.test',
            'phone' => '+96171110001',
        ])
        ->and($audit->new_values)->not->toHaveKey('password');
});

it('rejects a duplicate email including case variants', function (): void {
    $actor = User::factory()->admin()->create();
    User::factory()->admin()->create([
        'email' => 'taken.admin@theralink.test',
        'phone' => '+96171110002',
    ]);

    $dto = createAdminUserPayload($actor, [
        'email' => 'Taken.Admin@theralink.test',
        'phone' => '+96171110003',
    ]);

    expect(fn () => app(CreateAdminUserAction::class)->execute($dto))
        ->toThrow(InvalidAdminUserDataException::class, 'This email is already registered.');
});

it('rejects a duplicate phone used by any role', function (): void {
    $actor = User::factory()->admin()->create();
    User::factory()->therapist()->create([
        'email' => 'therapist-phone@theralink.test',
        'phone' => '+96171110004',
    ]);

    $dto = createAdminUserPayload($actor, [
        'phone' => '+96171110004',
    ]);

    expect(fn () => app(CreateAdminUserAction::class)->execute($dto))
        ->toThrow(InvalidAdminUserDataException::class, 'This phone number is already registered.');
});

it('does not assign a smuggled role from mass assignment', function (): void {
    $actor = User::factory()->admin()->create();

    $admin = app(CreateAdminUserAction::class)->execute(createAdminUserPayload($actor));

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
});
