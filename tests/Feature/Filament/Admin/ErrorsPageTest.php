<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemErrors;
use Livewire\Livewire;

it('renders the Errors page for admins', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemErrors::class)
        ->assertSuccessful()
        ->assertSee('Errors')
        ->assertSee('System error records will appear here.');
});

it('returns Errors content over HTTP at admin-dashboard/errors', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/errors');

    $response->assertOk();
    $response->assertSee('errors-page__header', false);
});
