<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Templates;
use Livewire\Livewire;

it('renders the admin templates page with header', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Templates::class)
        ->assertSuccessful()
        ->assertSee('Templates')
        ->assertSee('Manage system-wide assessment and intake form templates');
});

it('returns templates page over HTTP at admin-dashboard/templates', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/templates');

    $response->assertOk();
    $response->assertSee('templates-page__header', false);
    $response->assertSee('Manage system-wide assessment and intake form templates', false);
});

it('forbids non-admin users from the templates page', function () {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(Templates::class)->assertForbidden();
});
