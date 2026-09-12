<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemErrors;
use Livewire\Livewire;

it('allows admins to view system errors and embeds alpine rows payload', function (): void {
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
