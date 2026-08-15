<?php

declare(strict_types=1);

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Admins;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('renders the admins page with a create button and lists only admin users', function (): void {
    $admin = User::factory()->admin()->create([
        'first_name' => 'Listed',
        'last_name' => 'Admin',
        'email' => 'listed.admin@theralink.test',
    ]);
    $therapist = User::factory()->therapist()->create([
        'first_name' => 'Hidden',
        'last_name' => 'Therapist',
        'email' => 'hidden.therapist@theralink.test',
    ]);
    $this->actingAs($admin);

    Livewire::test(Admins::class)
        ->assertSuccessful()
        ->assertSee('Create admin')
        ->assertSee('listed.admin@theralink.test')
        ->assertDontSee('hidden.therapist@theralink.test')
        ->assertSee('Delete is not available yet', false)
        ->assertSee('aria-disabled="true"', false);

    expect(method_exists(Admins::class, 'confirmDeleteAdmin'))->toBeFalse()
        ->and(method_exists(Admins::class, 'deleteAdmin'))->toBeFalse();
});

it('returns the admins page over HTTP at admin-dashboard/admins', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/admins');

    $response->assertOk();
    $response->assertSee('Create admin', false);
});

it('forbids non-admin users from the admins page', function (): void {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(Admins::class)->assertForbidden();
});

it('creates an admin from the page form', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor);

    Livewire::test(Admins::class)
        ->set('createData.first_name', 'Created')
        ->set('createData.middle_name', '')
        ->set('createData.last_name', 'Admin')
        ->set('createData.email', 'created.admin@theralink.test')
        ->set('createData.phone', '+96171112221')
        ->set('createData.password', 'password12')
        ->set('createData.password_confirmation', 'password12')
        ->call('createAdmin')
        ->assertHasNoErrors()
        ->assertDispatched('close-create-admin-modal');

    $created = User::query()->where('email', 'created.admin@theralink.test')->first();

    expect($created)->not->toBeNull()
        ->and($created?->role)->toBe(UserRole::Admin)
        ->and($created?->first_name)->toBe('Created')
        ->and(Hash::check('password12', (string) $created?->password))->toBeTrue();
});

it('keeps the create modal open when the email is already registered', function (): void {
    $actor = User::factory()->admin()->create();
    User::factory()->admin()->create([
        'email' => 'duplicate.admin@theralink.test',
        'phone' => '+96171112222',
    ]);
    $this->actingAs($actor);

    Livewire::test(Admins::class)
        ->set('createData.first_name', 'Dup')
        ->set('createData.last_name', 'Admin')
        ->set('createData.email', 'duplicate.admin@theralink.test')
        ->set('createData.phone', '+96171112223')
        ->set('createData.password', 'password12')
        ->set('createData.password_confirmation', 'password12')
        ->call('createAdmin')
        ->assertHasErrors(['createData.email'])
        ->assertNotDispatched('close-create-admin-modal');
});

it('updates an admin from the alpine draft submit path', function (): void {
    $actor = User::factory()->admin()->create();
    $target = User::factory()->admin()->create([
        'first_name' => 'Before',
        'last_name' => 'Edit',
        'email' => 'before.edit@theralink.test',
        'phone' => '+96171112224',
        'password' => 'keep-this-password',
    ]);
    $this->actingAs($actor);

    Livewire::test(Admins::class)
        ->call('submitEditAdminFromClient', (int) $target->id, [
            'first_name' => 'After',
            'middle_name' => '',
            'last_name' => 'Edit',
            'email' => 'after.edit@theralink.test',
            'phone' => '+96171112225',
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-admin-modal');

    $target->refresh();

    expect($target->first_name)->toBe('After')
        ->and($target->email)->toBe('after.edit@theralink.test')
        ->and($target->phone)->toBe('+96171112225')
        ->and(Hash::check('keep-this-password', $target->password))->toBeTrue();
});

it('rejects editing a therapist through the admins page', function (): void {
    $actor = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create([
        'email' => 'not.an.admin@theralink.test',
    ]);
    $this->actingAs($actor);

    Livewire::test(Admins::class)
        ->call('submitEditAdminFromClient', (int) $therapist->id, [
            'first_name' => 'Nope',
            'middle_name' => '',
            'last_name' => 'Therapist',
            'email' => 'changed.therapist@theralink.test',
            'phone' => '+96171112226',
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertNotified();

    expect($therapist->fresh()?->email)->toBe('not.an.admin@theralink.test')
        ->and($therapist->fresh()?->first_name)->not->toBe('Nope');
});
