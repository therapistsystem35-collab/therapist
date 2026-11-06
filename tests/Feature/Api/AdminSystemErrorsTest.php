<?php

declare(strict_types=1);

use App\Core\Audit\Models\SystemError;
use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;

it('lists system errors for an admin without a numeric id', function (): void {
    $admin = User::factory()->admin()->create([
        'first_name' => 'Ada',
        'last_name' => 'Admin',
    ]);
    $error = SystemError::query()->create([
        'message_stack_trace' => "[exception.uncaught]\nRuntimeException: boom for test",
        'url' => 'https://example.test/admin-dashboard',
        'user_id' => $admin->id,
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/system-errors')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'datetime_full', 'url', 'url_preview', 'user', 'message_stack_trace', 'preview']],
            'meta' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
        ])
        ->assertJsonPath('meta.per_page', 20)
        ->assertJsonPath('meta.total', 1);

    $row = $response->json('data.0');

    expect($row['id'])->toBeString()
        ->and(EncryptedId::decode($row['id']))->toBe((int) $error->id)
        ->and($row['user'])->toContain('Ada')
        ->and($row['preview'])->toContain('boom for test')
        ->and($row['url'])->toBe('https://example.test/admin-dashboard')
        ->and($row['message_stack_trace'])->toContain('boom for test');

    $this->actingAs($admin)
        ->getJson('/api/admin/system-errors?search=missing-this-trace')
        ->assertOk()
        ->assertJsonPath('meta.total', 0)
        ->assertJsonCount(0, 'data');
});

it('lets an admin delete one system error and clear the rest', function (): void {
    $admin = User::factory()->admin()->create();
    $first = SystemError::query()->create([
        'message_stack_trace' => '[test] delete me',
        'url' => 'https://example.test/x',
        'user_id' => null,
    ]);
    SystemError::query()->create([
        'message_stack_trace' => '[test] keep until clear',
        'url' => null,
        'user_id' => null,
    ]);

    $this->actingAs($admin)
        ->deleteJson('/api/admin/system-errors/'.rawurlencode(EncryptedId::encode((int) $first->id)))
        ->assertOk()
        ->assertExactJson(['data' => ['deleted' => true]]);

    expect(SystemError::query()->find($first->id))->toBeNull()
        ->and(SystemError::query()->count())->toBe(1);

    $this->actingAs($admin)
        ->postJson('/api/admin/system-errors/clear')
        ->assertOk()
        ->assertExactJson(['data' => ['deleted' => 1]]);

    expect(SystemError::query()->count())->toBe(0);

    $this->actingAs($admin)
        ->postJson('/api/admin/system-errors/clear')
        ->assertOk()
        ->assertJsonPath('data.deleted', 0);
});

it('rejects a bad system errors page with the field name', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/admin/system-errors?page=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['page']);
});

it('refuses system errors to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();
    $error = SystemError::query()->create([
        'message_stack_trace' => '[test] hidden',
        'url' => null,
        'user_id' => null,
    ]);

    $this->actingAs($therapist)->getJson('/api/admin/system-errors')->assertForbidden();
    $this->actingAs($therapist)
        ->deleteJson('/api/admin/system-errors/'.rawurlencode(EncryptedId::encode((int) $error->id)))
        ->assertForbidden();
    $this->actingAs($therapist)->postJson('/api/admin/system-errors/clear')->assertForbidden();
});

it('redirects the system errors page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/system-errors')
        ->assertOk()->assertSee('id="root"', false);
});
