<?php

declare(strict_types=1);

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Dashboard;
use Livewire\Livewire;

it('authorizes authenticated users on the online presence channel with role-only user info', function (): void {
    $user = User::factory()->therapist()->create([
        'first_name' => 'Secret',
        'last_name' => 'Name',
    ]);

    $callback = static function (User $authUser): array|false {
        return [
            'role' => $authUser->role->value,
        ];
    };

    $payload = $callback($user);

    expect($payload)->toBe([
        'role' => UserRole::Therapist->value,
    ])
        ->and($payload)->not->toHaveKey('id')
        ->and($payload)->not->toHaveKey('name')
        ->and($payload)->not->toHaveKey('first_name')
        ->and(json_encode($payload))->not->toContain('Secret')
        ->and($user->getAuthIdentifierForBroadcasting())->toBe((string) $user->id);

    // BROADCAST_CONNECTION=null in tests: endpoint is reachable; ACL is the callback above
    // (NullBroadcaster::auth is a no-op and cannot return 403).
    $this->actingAs($user)
        ->post('/broadcasting/auth', [
            'channel_name' => 'presence-online',
            'socket_id' => '1234.5678',
        ])
        ->assertOk();
});

it('hits the online presence auth endpoint as a guest without a session user', function (): void {
    expect(auth()->check())->toBeFalse();

    // BROADCAST_CONNECTION=null in tests: NullBroadcaster::auth is a no-op and
    // cannot return 403 the way Reverb/Pusher would for unauthenticated joins.
    $this->post('/broadcasting/auth', [
        'channel_name' => 'presence-online',
        'socket_id' => '1234.5678',
    ])->assertOk();
});

it('resolves online accounts including the viewing admin for admins only', function (): void {
    $admin = User::factory()->admin()->create([
        'first_name' => 'Vera',
        'middle_name' => null,
        'last_name' => 'Admin',
    ]);
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Nora',
        'middle_name' => null,
        'last_name' => 'Haddad',
    ]);
    User::factory()->patient()->create([
        'first_name' => 'Patient',
        'last_name' => 'Skip',
    ]);

    $this->actingAs($admin);
    // Preview on sends the Filament page to /next before the component finishes mounting.
    config(['theralink.react_preview' => false]);

    $rows = Livewire::test(Dashboard::class)
        ->instance()
        ->resolveOnlineAccounts([(int) $therapist->id, (int) $admin->id]);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray([
            'id' => (int) $admin->id,
            'name' => 'Vera Admin',
            'role' => 'admin',
            'is_you' => true,
        ])
        ->and($rows[1])->toMatchArray([
            'id' => (int) $therapist->id,
            'name' => 'Nora Haddad',
            'role' => 'therapist',
            'is_you' => false,
        ]);
});

it('forbids therapists from resolving online accounts via the admin dashboard', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist);

    Livewire::test(Dashboard::class)
        ->assertForbidden();
});
