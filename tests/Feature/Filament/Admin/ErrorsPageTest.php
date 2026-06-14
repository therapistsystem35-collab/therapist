<?php

declare(strict_types=1);

use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemErrors;
use Livewire\Livewire;

it('renders the Errors page for admins with insights and table', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemErrors::class)
        ->assertSuccessful()
        ->assertSee('Errors')
        ->assertSee('Total recorded')
        ->assertSee('Errors today')
        ->assertSee('No system errors recorded yet.');
});

it('lists persisted system errors in the table', function () {
    $admin = User::factory()->admin()->create();

    SystemError::query()->create([
        'message_stack_trace' => "Something failed in billing\n#0 /fake/stack",
        'url' => 'http://localhost/admin-dashboard/billing',
        'user_id' => $admin->getKey(),
    ]);

    $this->actingAs($admin);

    Livewire::test(SystemErrors::class)
        ->assertSuccessful()
        ->assertSee('Something failed in billing')
        ->assertSee((string) $admin->email)
        ->assertSee('billing')
        ->assertSee('View error details', false)
        ->assertSee('Error details', false)
        ->assertSee('#0 /fake/stack', false);
});

it('returns Errors content over HTTP at admin-dashboard/errors', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/errors');

    $response->assertOk();
    $response->assertSee('errors-page__insights', false);
    $response->assertSee('errors-page__table', false);
});

it('forbids non-admin users from opening the Errors page', function () {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(SystemErrors::class)->assertForbidden();
});

it('deletes a system error log when an admin invokes deleteSystemError', function () {
    $admin = User::factory()->admin()->create();

    $row = SystemError::query()->create([
        'message_stack_trace' => "Remove me\n#0 stack",
        'url' => 'http://localhost/errors-test',
        'user_id' => null,
    ]);

    Livewire::actingAs($admin)
        ->test(SystemErrors::class)
        ->call('deleteSystemError', $row->getKey());

    expect(SystemError::query()->find($row->getKey()))->toBeNull();
});

it('bulk-deletes selected system error logs and keeps the others', function () {
    $admin = User::factory()->admin()->create();

    $rows = collect([1, 2, 3])->map(fn (int $i) => SystemError::query()->create([
        'message_stack_trace' => "boom #{$i}\n#0 stack",
        'url' => "http://localhost/errors-test/{$i}",
        'user_id' => null,
    ]));

    $survivor = SystemError::query()->create([
        'message_stack_trace' => "keep me\n#0 stack",
        'url' => 'http://localhost/keep',
        'user_id' => null,
    ]);

    Livewire::actingAs($admin)
        ->test(SystemErrors::class)
        ->call('deleteSystemErrors', $rows->pluck('id')->all());

    expect(SystemError::query()->whereIn('id', $rows->pluck('id')->all())->count())->toBe(0);
    expect(SystemError::query()->find($survivor->getKey()))->not->toBeNull();
});

it('rejects bulk delete with no selected ids', function () {
    $admin = User::factory()->admin()->create();

    $row = SystemError::query()->create([
        'message_stack_trace' => "still here\n#0 stack",
        'url' => 'http://localhost/keep',
        'user_id' => null,
    ]);

    Livewire::actingAs($admin)
        ->test(SystemErrors::class)
        ->call('deleteSystemErrors', []);

    expect(SystemError::query()->find($row->getKey()))->not->toBeNull();
});

it('forbids non-admin users from invoking bulk delete', function () {
    $therapist = User::factory()->therapist()->create();

    $row = SystemError::query()->create([
        'message_stack_trace' => "still here\n#0 stack",
        'url' => 'http://localhost/keep',
        'user_id' => null,
    ]);

    Livewire::actingAs($therapist)
        ->test(SystemErrors::class)
        ->assertForbidden();

    expect(SystemError::query()->find($row->getKey()))->not->toBeNull();
});
