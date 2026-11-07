<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;

it('lists system activity for an admin and encrypts row and actor ids', function (): void {
    cache()->forget('audit_logs:actors');

    $admin = User::factory()->admin()->create([
        'first_name' => 'Maya',
        'middle_name' => null,
        'last_name' => 'Admin',
        'email' => 'maya.activity@example.test',
    ]);
    $patient = User::factory()->patient()->create([
        'first_name' => 'Omar',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);

    $adminLog = AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'admin.analytics_exported',
        'entity_type' => 'admin_analytics',
        'entity_id' => 42,
        'new_values' => ['format' => 'csv'],
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    AuditLog::query()->create([
        'user_id' => $patient->id,
        'action' => 'patient.case_report_viewed',
        'entity_type' => 'patient',
        'entity_id' => 7,
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    $old = AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'admin.old_export',
        'entity_type' => 'admin_analytics',
    ]);
    $old->forceFill([
        'created_at' => now()->subYear(),
        'updated_at' => now()->subYear(),
    ])->save();

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/system-activity')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'timestamp', 'time_ago', 'time_exact', 'time_iso', 'actor', 'actor_role', 'action', 'action_label', 'description', 'about', 'entity_type', 'entity_id', 'details', 'changes']],
            'meta' => ['per_page', 'next_cursor', 'prev_cursor', 'has_more'],
            'fell_back',
            'timezone',
            'options' => ['panels', 'actions', 'actors', 'entities'],
        ]);

    $rows = collect($response->json('data'));
    $match = $rows->firstWhere('action', 'admin.analytics_exported');

    expect($match)->not->toBeNull()
        ->and($match)->not->toHaveKey('created_at')
        ->and($match['id'])->toBeString()
        ->and(EncryptedId::decode($match['id']))->toBe((int) $adminLog->id)
        ->and($match['actor'])->toContain('Maya')
        ->and($match['time_exact'])->not->toBeNull()
        ->and($response->json('meta.per_page'))->toBe(100)
        ->and($response->json('options.panels.0.value'))->toBe('all');

    $actor = collect($response->json('options.actors'))->first(fn (array $option): bool => str_contains($option['label'], 'Maya'));
    expect($actor)->not->toBeNull()
        ->and($actor['value'])->not->toBe((string) $admin->id)
        ->and(EncryptedId::decode($actor['value']))->toBe((int) $admin->id);

    $adminOnly = $this->actingAs($admin)
        ->getJson('/api/admin/system-activity?panel=admin')
        ->assertOk()
        ->json('data');

    expect(collect($adminOnly)->pluck('action')->all())
        ->toContain('admin.analytics_exported')
        ->not->toContain('patient.case_report_viewed');

    $scoped = $this->actingAs($admin)
        ->getJson('/api/admin/system-activity?'.http_build_query([
            'panel' => 'admin',
            'actor' => $actor['value'],
            'date_preset' => '24h',
        ]))
        ->assertOk()
        ->json('data');

    expect(collect($scoped)->pluck('action')->all())
        ->toContain('admin.analytics_exported')
        ->not->toContain('patient.case_report_viewed')
        ->not->toContain('admin.old_export');

    $this->actingAs($admin)
        ->getJson('/api/admin/system-activity?cursor=not-a-cursor')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cursor']);
});

it('rejects a malformed system activity date with the field name', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/admin/system-activity?date_preset=custom&date_from=01/10/2026')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['date_from']);
});

it('refuses system activity to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/system-activity')
        ->assertForbidden();
});

it('redirects the system activity page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/system-activity')
        ->assertOk()->assertSee('id="root"', false);
});
