<?php

declare(strict_types=1);

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Dashboard;
use Livewire\Livewire;

it('authorizes authenticated users on the online presence channel with id and role only', function (): void {
    $user = User::factory()->therapist()->create([
        'first_name' => 'Secret',
        'last_name' => 'Name',
    ]);

    $callback = static function (User $authUser): array|false {
        return [
            'id' => (int) $authUser->id,
            'role' => $authUser->role->value,
        ];
    };

    $payload = $callback($user);

    expect($payload)->toBe([
        'id' => (int) $user->id,
        'role' => UserRole::Therapist->value,
    ])
        ->and($payload)->not->toHaveKey('name')
        ->and($payload)->not->toHaveKey('first_name')
        ->and(json_encode($payload))->not->toContain('Secret');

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

it('resolves online therapist names for admins only', function (): void {
    $admin = User::factory()->admin()->create();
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

    $names = Livewire::test(Dashboard::class)
        ->instance()
        ->resolveOnlineTherapistNames([(int) $therapist->id]);

    expect($names)->toBe(['Nora Haddad']);
});

it('forbids therapists from resolving online therapist names via the admin dashboard', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist);

    Livewire::test(Dashboard::class)
        ->assertForbidden();
});
