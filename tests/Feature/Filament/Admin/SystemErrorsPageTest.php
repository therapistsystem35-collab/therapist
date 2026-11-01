<?php

declare(strict_types=1);

use App\Core\Audit\Models\SystemError;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemErrors;
use Livewire\Livewire;

it('allows admins to view system errors and embeds alpine rows payload', function (): void {
    config(['theralink.react_preview' => false]);

    $admin = User::factory()->admin()->create([
        'first_name' => 'Ada',
        'last_name' => 'Admin',
    ]);

    $error = SystemError::query()->create([
        'message_stack_trace' => "[exception.uncaught]\nRuntimeException: boom for test",
        'url' => 'https://example.test/admin-dashboard',
        'user_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(SystemErrors::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('System Errors')
        ->assertSee('View')
        ->assertSee('system-errors-rows-payload', false)
        ->assertSee('boom for test', false)
        ->assertSee('openViewById('.$error->id.')', false);

    Livewire::test(SystemErrors::class)
        ->assertSuccessful()
        ->assertSee('boom for test')
        ->assertSee('system-errors-rows-payload', false);
});

it('forbids non-admin users from the system errors page', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist);

    Livewire::test(SystemErrors::class)->assertForbidden();
});

it('lets admins delete a single system error', function (): void {
    $admin = User::factory()->admin()->create();
    $error = SystemError::query()->create([
        'message_stack_trace' => '[test] delete me',
        'url' => 'https://example.test/x',
        'user_id' => null,
    ]);

    $this->actingAs($admin);

    Livewire::test(SystemErrors::class)
        ->call('deleteError', $error->id)
        ->assertSuccessful()
        ->assertNotified();

    expect(SystemError::query()->find($error->id))->toBeNull();
});

it('lets admins clear all system errors', function (): void {
    $admin = User::factory()->admin()->create();
    SystemError::query()->create([
        'message_stack_trace' => '[test] one',
        'url' => null,
        'user_id' => null,
    ]);
    SystemError::query()->create([
        'message_stack_trace' => '[test] two',
        'url' => null,
        'user_id' => null,
    ]);

    $this->actingAs($admin);

    Livewire::test(SystemErrors::class)
        ->call('clearAllErrors')
        ->assertSuccessful()
        ->assertNotified();

    expect(SystemError::query()->count())->toBe(0);
});

it('filters system errors by search', function (): void {
    $admin = User::factory()->admin()->create();
    SystemError::query()->create([
        'message_stack_trace' => '[unique-alpha] needle in haystack',
        'url' => 'https://example.test/a',
        'user_id' => null,
    ]);
    SystemError::query()->create([
        'message_stack_trace' => '[other] nothing relevant',
        'url' => 'https://example.test/b',
        'user_id' => null,
    ]);

    $this->actingAs($admin);

    Livewire::test(SystemErrors::class)
        ->set('search', 'unique-alpha')
        ->assertSee('needle in haystack')
        ->assertDontSee('nothing relevant');
});
