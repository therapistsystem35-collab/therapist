<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->withoutVite();
});

it('lists administrator accounts for an admin', function (): void {
    $admin = User::factory()->admin()->create([
        'first_name' => 'Vera',
        'middle_name' => null,
        'last_name' => 'Admin',
        'email' => 'vera.admin@theralink.test',
        'phone' => '+96171110001',
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/admins')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'first_name', 'middle_name', 'last_name', 'name', 'initials', 'email', 'phone', 'phone_display', 'created_at']],
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
            'phone_countries',
        ])
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('data.0.email', 'vera.admin@theralink.test')
        ->assertJsonPath('data.0.name', 'Vera Admin')
        ->assertJsonPath('data.0.initials', 'VA');

    $id = $response->json('data.0.id');

    expect($id)->toBeString()
        ->and($id)->not->toBe((string) $admin->id)
        ->and(EncryptedId::decode($id))->toBe((int) $admin->id)
        ->and($response->json('phone_countries'))->not->toBeEmpty();
});

it('refuses the admins list to a therapist', function (): void {
    $this->actingAs(User::factory()->therapist()->create())
        ->getJson('/api/admin/admins')
        ->assertForbidden();
});

it('creates an admin account', function (): void {
    $actor = User::factory()->admin()->create();

    $this->actingAs($actor)
        ->postJson('/api/admin/admins', [
            'first_name' => 'Created',
            'middle_name' => '',
            'last_name' => 'Admin',
            'email' => 'created.admin@theralink.test',
            'phone' => '+96171112221',
            'password' => 'password12',
            'password_confirmation' => 'password12',
        ])
        ->assertCreated()
        ->assertJsonPath('data.email', 'created.admin@theralink.test')
        ->assertJsonPath('data.first_name', 'Created');

    $created = User::query()->where('email', 'created.admin@theralink.test')->first();

    expect($created)->not->toBeNull()
        ->and($created?->role)->toBe(UserRole::Admin)
        ->and(Hash::check('password12', (string) $created?->password))->toBeTrue();
});

it('keeps a duplicate email on the email field', function (): void {
    $actor = User::factory()->admin()->create();
    User::factory()->admin()->create([
        'email' => 'duplicate.admin@theralink.test',
        'phone' => '+96171112222',
    ]);

    $this->actingAs($actor)
        ->postJson('/api/admin/admins', [
            'first_name' => 'Dup',
            'last_name' => 'Admin',
            'email' => 'duplicate.admin@theralink.test',
            'phone' => '+96171112223',
            'password' => 'password12',
            'password_confirmation' => 'password12',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    expect(User::query()->where('phone', '+96171112223')->exists())->toBeFalse();
});

it('updates an admin and leaves the password when a new one is blank', function (): void {
    $actor = User::factory()->admin()->create();
    $target = User::factory()->admin()->create([
        'first_name' => 'Before',
        'last_name' => 'Edit',
        'email' => 'before.edit@theralink.test',
        'phone' => '+96171112224',
        'password' => 'keep-this-password',
    ]);

    $this->actingAs($actor)
        ->putJson('/api/admin/admins/'.rawurlencode(EncryptedId::encode((int) $target->id)), [
            'first_name' => 'After',
            'middle_name' => '',
            'last_name' => 'Edit',
            'email' => 'after.edit@theralink.test',
            'phone' => '+96171112225',
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertOk()
        ->assertJsonPath('data.first_name', 'After')
        ->assertJsonPath('data.email', 'after.edit@theralink.test');

    $target->refresh();

    expect($target->phone)->toBe('+96171112225')
        ->and(Hash::check('keep-this-password', $target->password))->toBeTrue();
});

it('does not edit a therapist through the admins endpoint', function (): void {
    $actor = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create([
        'email' => 'not.an.admin@theralink.test',
        'first_name' => 'Nora',
    ]);

    $this->actingAs($actor)
        ->putJson('/api/admin/admins/'.rawurlencode(EncryptedId::encode((int) $therapist->id)), [
            'first_name' => 'Nope',
            'middle_name' => '',
            'last_name' => 'Therapist',
            'email' => 'changed.therapist@theralink.test',
            'phone' => '+96171112226',
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertNotFound();

    expect($therapist->fresh()?->email)->toBe('not.an.admin@theralink.test')
        ->and($therapist->fresh()?->first_name)->toBe('Nora');
});

it('rejects a page number below 1', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/admin/admins?page=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['page']);
});
